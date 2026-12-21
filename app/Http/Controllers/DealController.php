<?php

namespace App\Http\Controllers;

use App\Jobs\ReadDealContract;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\Deal;
use App\Models\Project;
use App\Models\User;
use App\Rules\TenantExists;
use App\Services\NumberGenerator;
use App\Support\Contracts\ContractImport;
use App\Support\Contracts\ContractReader;
use App\Support\ContractSides;
use App\Support\Contracts\ContractOnDocuments;
use App\Support\Deals\DealCode;
use App\Support\Packing\PackingAi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Trade: a buy-and-resell lot of a project, with both contracts and its invoices. */
class DealController extends Controller
{
    /** @var array<string, Attachment> side => the contract file just saved */
    private array $added = [];

    public function create(Request $request, Project $project, NumberGenerator $numbers): View
    {
        $this->authorize('projects.create');
        $project->load('counterparty', 'supplier', 'saleContract', 'purchaseContract');

        // The project's own sides are filled at once. The rest of an earlier order (sides, contracts, currencies) only
        // when the person says so: the page asks «köhnə sifarişdən doldurum?», «Bəli» opens it again with ?from=<order>.
        $earlier = $this->earlierDeals($project);
        $from = $request->filled('from') ? $earlier->firstWhere('id', $request->integer('from')) : null;
        $users = self::users();
        $deal = new Deal([
            'code' => $numbers->next('deal'), 'title' => 'Sifariş — '.$project->name, 'deal_date' => today(),
            'currency' => $from?->currency ?? 'EUR', 'sale_currency' => $from?->sale_currency ?? 'RUB',
            'status' => 'draft', 'responsible_id' => $from && isset($users[$from->responsible_id]) ? $from->responsible_id : $request->user()->id,
        ]);
        $deal->setRelation('project', $project);
        foreach (['counterparty' => ['counterparty_id', 'saleContract', 'sale_contract_id'], 'supplier' => ['supplier_id', 'purchaseContract', 'purchase_contract_id']] as $rel => [$key, $contract, $contractKey]) {
            $party = self::kept($from?->{$rel}) ?? $project->{$rel};
            $signed = self::kept($from?->{$contract});
            if (! $signed || $signed->counterparty_id !== $party?->id) {
                $signed = $project->{$contract}?->counterparty_id === $party?->id ? $project->{$contract} : null;
            }
            $deal->{$key} = $party?->id;
            $deal->setRelation($rel, $party);
            $deal->{$contractKey} = $signed?->id;
            $deal->setRelation($contract, $signed);
        }
        // Code and name from the sides' initials (FAP/01 …); kept in hidden fields so the store can
        // tell an untouched suggestion (recomputed from the sides finally chosen) from a typed one.
        if ($s = DealCode::suggest($deal->supplier, $deal->counterparty)) {
            $deal->code = $s['code'];
            $deal->title = $s['title'];
        }

        return view('deals.form', ['deal' => $deal, 'project' => $project, 'from' => $from, 'earlier' => $earlier]);
    }

    /** Orders a new one can be filled from, the latest first: the project's, and those of other projects with its buyer and seller. */
    private function earlierDeals(Project $project): \Illuminate\Support\Collection
    {
        return Deal::with('counterparty', 'supplier', 'saleContract', 'purchaseContract', 'responsible')->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->where('project_id', $project->id)
                ->when($project->counterparty_id && $project->supplier_id, fn ($w) => $w->orWhere(fn ($o) => $o->where('counterparty_id', $project->counterparty_id)->where('supplier_id', $project->supplier_id))))
            ->latest('deal_date')->latest('id')->limit(20)->get();
    }

    /** A company or contract deleted since is not put into a new order. */
    private static function kept(?\Illuminate\Database\Eloquent\Model $m): ?\Illuminate\Database\Eloquent\Model
    {
        return $m && ! $m->trashed() ? $m : null;
    }

    public function store(Request $request, Project $project, NumberGenerator $numbers): RedirectResponse
    {
        $this->authorize('projects.create');
        $autoCode = blank($request->input('code')) || $request->input('code') === $request->input('suggested_code');
        $autoTitle = filled($request->input('suggested_title')) && $request->input('title') === $request->input('suggested_title');
        if (blank($request->input('code'))) {
            $request->merge(['code' => $numbers->next('deal')]);
        }
        $deal = DB::transaction(function () use ($request, $project, $autoCode, $autoTitle) {
            $data = $this->validated($request);
            $s = ($autoCode || $autoTitle) ? DealCode::suggest(
                empty($data['supplier_id']) ? null : Counterparty::find($data['supplier_id']),
                empty($data['counterparty_id']) ? null : Counterparty::find($data['counterparty_id']),
            ) : null;
            if ($s && $autoCode) {
                $data['code'] = $s['code'];
            }
            if ($s && $autoTitle) {
                $data['title'] = $s['title'];
            }
            $deal = Deal::create($data + ['project_id' => $project->id]);
            $this->storeContractFiles($request, $deal);

            return $deal;
        });

        $this->readContractFiles($request, $deal);

        return redirect()->route('deals.show', $deal)->with('success', __('Sifariş :v1 yaradıldı. İndi təchizatçı fakturasını Excel-dən import edin.', ['v1' => $deal->code]));
    }

    /** Tabs follow the order of the work: invoices (buy, calculate, documents) -> income (buyer pays) -> logistics. */
    public const TABS = ['invoices', 'income', 'logistics', 'finance', 'contracts'];

    public function show(Request $request, Deal $deal): View
    {
        $deal->load([
            'project', 'counterparty', 'supplier', 'responsible',
            'saleContract.attachments.uploader', 'purchaseContract.attachments.uploader',
            'invoices' => fn ($q) => $q->withCount('items'), 'attachments.uploader',
            'salesDocuments', 'payments.account', 'supplierPayments.account', 'supplierPayments.feeAccount', 'supplierPayments.feeExpense',
            'logisticsActs.payments.account', 'logisticsActs.attachments', 'logisticsActs.counterparty', 'logisticsActs.invoice', 'logisticsActs.reminder',
        ]);
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'invoices';
        $history = AuditLog::with('user')->where('auditable_type', 'deal')->where('auditable_id', $deal->id)->latest('created_at')->limit(15)->get();
        $accounts = $request->user()->can('bank.create')
            ? \App\Models\BankAccount::where('is_active', true)->orderBy('currency')->orderBy('name')->get(['id', 'name', 'bank_name', 'currency'])->pipe(\App\Models\BankAccount::turanFirst(...))
            : collect();

        $exchangeAccounts = $accounts->isEmpty() ? $accounts   // the currency exchange popup, as on its own page
            : \App\Models\BankAccount::where('is_active', true)->withBalance()->orderBy('bank_name')->orderBy('currency')->get()->pipe(\App\Models\BankAccount::turanFirst(...));

        return view('deals.show', compact('deal', 'history', 'tab', 'accounts', 'exchangeAccounts'));
    }

    public function edit(Deal $deal): View
    {
        $this->authorize('projects.update');
        $deal->load('project', 'counterparty', 'supplier', 'saleContract.attachments', 'purchaseContract.attachments', 'attachments');

        return view('deals.form', ['deal' => $deal, 'project' => $deal->project]);
    }

    public function update(Request $request, Deal $deal): RedirectResponse
    {
        $this->authorize('projects.update');
        DB::transaction(function () use ($request, $deal) {
            $data = $this->validated($request, $deal);
            // Invoices are bound to the side's contract: it cannot be swapped under them.
            foreach (['purchase_contract_id' => 'supplier', 'sale_contract_id' => 'customer'] as $field => $type) {
                if ((int) ($data[$field] ?? 0) !== (int) $deal->{$field} && $deal->invoices()->where('type', $type)->exists()) {
                    throw ValidationException::withMessages([$field => __('Bu müqaviləyə bağlı fakturalar var — əvvəlcə fakturaları silin.')]);
                }
            }
            $this->removeContractFiles($request, $deal);   // those of the contracts it had when the form was opened
            $deal->update($data);
            $this->storeContractFiles($request, $deal);
            if ($deal->wasChanged('sale_contract_id')) {
                ContractOnDocuments::follow($deal);
            }
        });

        return redirect()->route('deals.show', $this->readContractFiles($request, $deal) ? [$deal, 'tab' => 'contracts'] : $deal)->with('success', __('Sifariş yeniləndi.'));
    }

    public function destroy(Deal $deal): RedirectResponse
    {
        $this->authorize('projects.delete');
        // a Trade with money on it goes with everything it holds — confirmed by typing its code
        if (trim((string) request('confirm_code')) !== $deal->code && app(\App\Services\DealRemover::class)->summary($deal) !== array_fill_keys(['invoices', 'documents', 'payments', 'supplier_payments', 'logistics', 'expenses', 'exchanges'], 0)) {
            return back()->with('error', __('Silmək üçün sifarişin kodunu düzgün yazın: :v1', ['v1' => $deal->code]));
        }
        $project = $deal->project_id;
        app(\App\Services\DealRemover::class)->deleteDeal($deal);

        return redirect()->route('projects.show', [$project, 'tab' => 'deals'])->with('success', __('Sifariş :v1 silindi.', ['v1' => $deal->code]));
    }

    /** A code is one for the whole company: the order that has it may be in another project — say which, and the next free code. */
    private function codeTaken(string $code, ?Deal $deal): string
    {
        $holder = Deal::with('project')->where('code', $code)->when($deal, fn ($q) => $q->whereKeyNot($deal->id))->first();
        $text = $holder ? __('Bu kodla sifariş artıq var: «:v1», layihə :v2.', ['v1' => $holder->title, 'v2' => trim($holder->project?->code.' · '.$holder->project?->name, ' ·')]) : __('Bu kodla sifariş artıq var.');
        $free = DealCode::free($code);

        return $free ? $text.' '.__('Boş kod: :v1.', ['v1' => $free]) : $text;
    }

    private function validated(Request $request, ?Deal $deal = null): array
    {
        $data = $request->validate(array_merge([
            'code' => ['required', 'string', 'max:32', Rule::unique('deals', 'code')->where('company_id', tenant()->id)->ignore($deal?->id)],
            'title' => ['required', 'string', 'max:190'],
            'deal_date' => ['required', 'date'],
            'currency' => ['required', Rule::in(config('glaust.currencies'))],
            'sale_currency' => ['nullable', Rule::in(config('glaust.currencies'))],
            'status' => ['required', Rule::in(Deal::STATUSES)],
            'responsible_id' => ['nullable', 'integer', TenantExists::plain('users')],
            'notes' => ['nullable', 'string', 'max:5000'],
            'sale_contract_file' => ['nullable', 'file', 'extensions:'.implode(',', ContractReader::EXTENSIONS), 'max:'.config('glaust.upload.max_kb')],
            'purchase_contract_file' => ['nullable', 'file', 'extensions:'.implode(',', ContractReader::EXTENSIONS), 'max:'.config('glaust.upload.max_kb')],
        ], ContractSides::rules()), ['code.unique' => $this->codeTaken((string) $request->input('code'), $deal), 'extensions' => __('PDF, Word (.docx) və ya şəkil (PNG, JPG) seçin.')], ContractSides::attributes() + [
            'code' => __('Kod'), 'title' => 'Ad', 'deal_date' => __('Tarix'), 'currency' => __('Alış valyutası'), 'sale_currency' => __('Satış valyutası'), 'sale_contract_file' => __('Satış müqaviləsinin PDF-i'), 'purchase_contract_file' => __('Alış müqaviləsinin PDF-i'),
        ]);

        foreach (['sale_contract' => 'counterparty_id', 'purchase_contract' => 'supplier_id'] as $prefix => $party) {
            $file = $request->file($prefix.'_file');
            if ($file && empty($data[$prefix.'_id']) && empty($data[$party])) {
                throw ValidationException::withMessages([$prefix.'_file' => __('Müqavilə faylı üçün əvvəlcə bu tərəfi seçin.')]);
            }
            if ($file && ! ContractReader::genuine($file->getRealPath(), strtolower($file->getClientOriginalExtension()))) {
                throw ValidationException::withMessages([$prefix.'_file' => __('Fayl zədəlidir və ya adındakı formatda deyil.')]);
            }
        }
        unset($data['sale_contract_file'], $data['purchase_contract_file']);
        $data['sale_currency'] = ($data['sale_currency'] ?? null) ?: ($deal?->sale_currency ?: 'RUB');

        return ContractSides::check($data);
    }

    /** AI reads the contract files just added: the contract, the CRM card and the buyer's documents follow (ReadDealContract). */
    private function readContractFiles(Request $request, Deal $deal): bool
    {
        if (! $this->added || ! PackingAi::configured() || ! $request->user()->can('contracts.create')) {
            return false;
        }
        foreach ($this->added as $side => $file) {
            ReadDealContract::start($deal, $file, $side, $request->user()->id);
        }

        return true;
    }

    /** «AI ilə oxu» beside a contract file already here. */
    public function readContract(Request $request, Deal $deal, Attachment $attachment): RedirectResponse
    {
        $this->authorize('projects.update');
        $this->authorize('contracts.create');
        $side = match (true) {
            $attachment->attachable_type === 'deal' && (int) $attachment->attachable_id === $deal->id => $attachment->side,
            $attachment->attachable_type === 'contract' && (int) $attachment->attachable_id === (int) $deal->sale_contract_id => 'sale',
            $attachment->attachable_type === 'contract' && (int) $attachment->attachable_id === (int) $deal->purchase_contract_id => 'purchase',
            default => null,
        };
        abort_unless($side && in_array(strtolower(pathinfo($attachment->original_name, PATHINFO_EXTENSION)), ContractReader::EXTENSIONS, true), 404);
        if (! PackingAi::configured()) {
            return back()->with('error', __('Müqaviləni AI oxuyur — bunun üçün Tənzimləmələr → AI-da Claude API açarı lazımdır.'));
        }
        if ((ReadDealContract::status($deal)[$side]['state'] ?? '') !== 'reading') {
            ReadDealContract::start($deal, $attachment, $side, $request->user()->id);
        }

        return redirect()->route('deals.show', [$deal, 'tab' => 'contracts']);
    }

    /** Wrong files crossed out on the form: the Trade's own contract files and those of its two contracts only. */
    private function removeContractFiles(Request $request, Deal $deal): void
    {
        $ids = array_filter(array_map('intval', (array) $request->input('remove_files')));
        if ($ids) {
            $deal->attachments()->whereNotNull('side')->whereIn('id', $ids)->get()->each->delete();
        }
        $contracts = array_filter([$deal->sale_contract_id, $deal->purchase_contract_id]);
        if ($ids && $contracts) {
            $files = Attachment::where('attachable_type', 'contract')->whereIn('attachable_id', $contracts)->whereIn('id', $ids)->get();
            if ($files->isNotEmpty()) {
                $this->authorize('contracts.update');
                $files->each->delete();
            }
        }
    }

    /** Contract files are kept on the contract itself, where everyone finds them; on a side without one, on the Trade. */
    private function storeContractFiles(Request $request, Deal $deal): void
    {
        foreach (['sale_contract' => $deal->sale_contract_id, 'purchase_contract' => $deal->purchase_contract_id] as $field => $contractId) {
            $file = $request->file($field.'_file');
            if (! $file) {
                continue;
            }
            $owner = $contractId ? Contract::findOrFail($contractId) : $deal;
            $ext = strtolower($file->getClientOriginalExtension());
            $path = $file->storeAs('attachments/'.tenant()->id.'/'.now()->format('Y/m'), Str::uuid().'.'.$ext, 'local');
            $this->added[$field === 'sale_contract' ? 'sale' : 'purchase'] = $owner->attachments()->create([
                'side' => $contractId ? null : ($field === 'sale_contract' ? 'sale' : 'purchase'),
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 190), 'path' => $path,
                'mime' => ContractImport::MIME[$ext], 'size' => $file->getSize(), 'uploaded_by' => auth()->id(),
            ]);
        }
    }

    public static function users(): array
    {
        return User::forTenant()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }
}
