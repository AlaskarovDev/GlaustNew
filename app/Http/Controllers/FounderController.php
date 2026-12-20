<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\FounderEntry;
use App\Services\Cbar\RateUnavailable;
use App\Services\FounderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Təsisçi qoyuluşu: the founders' money in and out of the company's accounts — like the expenses, by account. */
class FounderController extends Controller
{
    public function __construct(private FounderService $founders) {}

    public function index(Request $request, ?FounderEntry $editing = null): View
    {
        $this->authorize('bank.view');
        $f = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'founder' => ['nullable', 'string', 'max:190'],
            'account' => ['nullable', 'integer'], 'direction' => ['nullable', Rule::in(array_keys(FounderEntry::DIRECTIONS))]]);
        $from = $f['from'] ?? today()->subYears(2)->startOfYear()->toDateString();
        $to = $f['to'] ?? today()->toDateString();
        $q = FounderEntry::with('account')->whereBetween('entry_date', [$from, $to.' 23:59:59'])
            ->when($f['founder'] ?? null, fn ($q, $v) => $q->where('founder', $v))
            ->when($f['account'] ?? null, fn ($q, $v) => $q->where('bank_account_id', $v))
            ->when($f['direction'] ?? null, fn ($q, $v) => $q->where('direction', $v));
        $entries = (clone $q)->orderByDesc('entry_date')->orderByDesc('id')->get();
        $all = FounderEntry::with('account')->get();

        return view('founders.index', [
            'entries' => $entries, 'from' => $from, 'to' => $to, 'filters' => $f,
            'stats' => ['in' => (float) $entries->where('direction', 'in')->sum('amount_azn'), 'out' => (float) $entries->where('direction', 'out')->sum('amount_azn')],
            // what is owed to each founder now, by currency (all time)
            'owed' => FounderEntry::owed($all),
            'names' => $all->pluck('founder')->unique()->sort()->values(),
            'accounts' => BankAccount::where('is_active', true)->orderBy('bank_name')->orderBy('name')->get()->pipe(BankAccount::turanFirst(...)),
            'entry' => $editing ?? new FounderEntry(['entry_date' => today(), 'direction' => 'in', 'nature' => 'loan']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('bank.create');
        $e = $this->save(new FounderEntry, $request);

        return redirect()->route('founders.index')->with('success', ($e->direction === 'in' ? __('Mədaxil yazıldı: ') : __('Məxaric yazıldı: '))
            .$e->founder.' · '.money($e->amount, $e->currency).' · '.$e->account?->name.'.');
    }

    public function edit(Request $request, FounderEntry $founder): View
    {
        $this->authorize('bank.update');

        return $this->index($request, $founder);
    }

    public function update(Request $request, FounderEntry $founder): RedirectResponse
    {
        $this->authorize('bank.update');
        $this->save($founder, $request);

        return redirect()->route('founders.index')->with('success', __('Yazı yeniləndi.'));
    }

    public function destroy(FounderEntry $founder): RedirectResponse
    {
        $this->authorize('bank.delete');
        $this->founders->delete($founder);

        return back()->with('success', __('Yazı silindi; hesabdakı hərəkət də ləğv edildi.'));
    }

    private function save(FounderEntry $entry, Request $request): FounderEntry
    {
        $request->merge(['amount' => parse_number($request->input('amount'))]);
        $d = $request->validate([
            'entry_date' => ['required', 'date', 'before_or_equal:today'],
            'direction' => ['required', Rule::in(array_keys(FounderEntry::DIRECTIONS))],
            'nature' => ['nullable', Rule::in(array_keys(FounderEntry::NATURES[$request->input('direction')] ?? FounderEntry::NATURES['in']))],
            'founder' => ['required', 'string', 'max:190'],
            'bank_account_id' => ['required', 'integer', Rule::exists('bank_accounts', 'id')->where('company_id', tenant()->id)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [], ['entry_date' => __('Tarix'), 'founder' => __('Təsisçi'), 'bank_account_id' => __('Hesab'), 'amount' => __('Məbləğ')]);
        try {
            return $this->founders->save($entry, $d);
        } catch (RateUnavailable $e) {
            throw ValidationException::withMessages(['entry_date' => $e->getMessage()]);
        }
    }
}
