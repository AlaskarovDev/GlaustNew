<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\Company;
use App\Models\CompanyLoan;
use App\Services\Cbar\RateUnavailable;
use App\Services\CompanyLoanService;
use App\Support\Tenancy\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Şirkətlərarası borc əməliyyatları: from company A to company B, over the companies the user works in. The right is
 * needed in both companies — the entry is a movement of an account in each.
 */
class CompanyLoanController extends Controller
{
    public function __construct(private CompanyLoanService $loans, private Tenant $tenant) {}

    public function index(Request $request, ?CompanyLoan $editing = null): View
    {
        $this->authorize('bank.view');
        $mine = $this->companies('bank.view');
        $loans = $this->tenant->withoutTenant(fn () => CompanyLoan::ofCompanies($mine->pluck('id')->all())->with('from', 'to')->orderByDesc('loan_date')->orderByDesc('id')->get());
        $ability = $editing ? 'bank.update' : 'bank.create';
        $writable = $this->companies($ability);
        // each pair of companies once: who owes whom now
        $pairs = $loans->groupBy(fn ($l) => min($l->from_company_id, $l->to_company_id).'-'.max($l->from_company_id, $l->to_company_id))
            ->flatMap(fn ($g) => CompanyLoan::positions($g, (int) $g->first()->to_company_id)->map(function ($p) use ($g) {
                $me = $g->first()->to;

                return ['debtor' => $p['amount'] > 0 ? $me : $p['company'], 'creditor' => $p['amount'] > 0 ? $p['company'] : $me, 'amount' => abs($p['amount']), 'currency' => $p['currency']];
            }))->values();

        return view('company-loans.index', [
            'loans' => $loans, 'pairs' => $pairs, 'writable' => $writable, 'mayUpdate' => $this->companies('bank.update')->pluck('id')->all(), 'mayDelete' => $this->companies('bank.delete')->pluck('id')->all(),
            'accounts' => $writable->flatMap(fn (Company $c) => $this->tenant->runAs($c, fn () => BankAccount::where('is_active', true)->orderBy('bank_name')->orderBy('name')->get()->pipe(BankAccount::turanFirst(...))
                ->map(fn ($a) => ['id' => $a->id, 'company' => $c->id, 'cur' => $a->currency, 'turan' => $a->isTuran(), 'bal' => $a->currentBalance(), 'name' => $a->bank_name.' · '.$a->name.' ('.$a->currency.')'])->all()))->values(),
            'loan' => $editing ?? new CompanyLoan(['loan_date' => today(), 'kind' => 'loan', 'from_company_id' => tenant()->id]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('bank.create');
        $loan = $this->save(new CompanyLoan, $request, 'bank.create');

        return redirect()->route('company-loans.index')->with('success', __('Yazıldı: ').$loan->from->name.' → '.$loan->to->name.' · '.money($loan->amount, $loan->currency).'. '.__('Hər iki şirkətin hesabında hərəkət yaradıldı.'));
    }

    public function edit(Request $request, int $loan): View|RedirectResponse
    {
        $loan = $this->find($loan, 'bank.update');
        if ($loan->linked) {
            return redirect()->route('company-loans.index')->with('info', __('Bu borc əvvəldən yazılmış bank hərəkətlərindən götürülüb: məbləği və tarixi bank əməliyyatlarında düzəldin.'));
        }

        return $this->index($request, $loan);
    }

    public function update(Request $request, int $loan): RedirectResponse
    {
        $loan = $this->find($loan, 'bank.update');
        abort_if($loan->linked, 403);
        $this->save($loan, $request, 'bank.update');

        return redirect()->route('company-loans.index')->with('success', __('Yazı yeniləndi.'));
    }

    public function destroy(int $loan): RedirectResponse
    {
        $loan = $this->find($loan, 'bank.delete');
        $this->loans->delete($loan);

        return redirect()->route('company-loans.index')->with('success', $loan->linked ? __('Borc yazısı silindi; bank hərəkətləri yerində qaldı.') : __('Borc yazısı silindi; hər iki şirkətin hesabındakı hərəkət də ləğv edildi.'));
    }

    /** @return Collection<int, Company> the user's companies where they may do it, the current one among them */
    private function companies(string $ability): Collection
    {
        $user = auth()->user();

        return $user->companies()->get()->push(tenant())->unique('id')->filter(fn (Company $c) => $c->isUsable() && $user->canIn($c, $ability))->sortBy('name')->values();
    }

    /** One the user may change: the right in both of its companies. */
    private function find(int $id, string $ability): CompanyLoan
    {
        $this->authorize($ability);
        $ids = $this->companies($ability)->pluck('id')->all();

        return $this->tenant->withoutTenant(fn () => CompanyLoan::with('from', 'to')->whereIn('from_company_id', $ids)->whereIn('to_company_id', $ids)->findOrFail($id));
    }

    private function save(CompanyLoan $loan, Request $request, string $ability): CompanyLoan
    {
        $mine = $this->companies($ability)->keyBy('id');
        $request->merge(['amount' => parse_number($request->input('amount'))]);
        $account = fn (string $side) => Rule::exists('bank_accounts', 'id')->where('company_id', (int) $request->input($side.'_company_id'))->whereNull('deleted_at');
        $d = $request->validate([
            'kind' => ['required', Rule::in(array_keys(CompanyLoan::KINDS))],
            'loan_date' => ['required', 'date', 'before_or_equal:today'],
            'from_company_id' => ['required', 'integer', Rule::in($mine->keys()->all())],
            'to_company_id' => ['required', 'integer', 'different:from_company_id', Rule::in($mine->keys()->all())],
            'from_account_id' => ['required', 'integer', $account('from')],
            'to_account_id' => ['required', 'integer', $account('to')],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'contract_no' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:255'],
        ], ['to_company_id.different' => __('Pulu göndərən və alan şirkət fərqli olmalıdır.')], ['loan_date' => __('Tarix'), 'from_company_id' => __('Göndərən şirkət'), 'to_company_id' => __('Alan şirkət'),
            'from_account_id' => __('Hesab'), 'to_account_id' => __('Hesab'), 'amount' => __('Məbləğ')]);
        $cur = fn (string $side) => $this->tenant->runAs($mine[(int) $d[$side.'_company_id']], fn () => BankAccount::findOrFail($d[$side.'_account_id'])->currency);
        if ($cur('from') !== $cur('to')) {
            throw ValidationException::withMessages(['to_account_id' => __('Hər iki hesab eyni valyutada olmalıdır.')]);
        }
        try {
            return $this->loans->save($loan, $mine[(int) $d['from_company_id']], $mine[(int) $d['to_company_id']], $d)->load('from', 'to');
        } catch (RateUnavailable $e) {
            throw ValidationException::withMessages(['loan_date' => $e->getMessage()]);
        }
    }
}
