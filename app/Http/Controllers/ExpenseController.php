<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\Category;
use App\Models\Deal;
use App\Models\Expense;
use App\Rules\TenantExists;
use App\Services\ExpenseService;
use App\Support\Export\PdfExporter;
use App\Support\Export\SpreadsheetExporter;
use App\Tables\Column;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Xərclərin idarəetmə mərkəzi: expenses, their categories, paid / unpaid, cash / bank transfer. */
class ExpenseController extends Controller
{
    public function __construct(private ExpenseService $expenses) {}

    public function index(Request $request): View|Response
    {
        $f = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'category_id' => ['nullable', 'integer'], 'doc_type' => ['nullable', Rule::in(array_keys(Expense::DOC_TYPES))],
            'status' => ['nullable', Rule::in(array_keys(Expense::STATUSES))], 'method' => ['nullable', Rule::in(array_keys(Expense::METHODS))],
            'q' => ['nullable', 'string', 'max:100'], 'format' => ['nullable', 'in:xlsx,pdf'],
        ]);
        $from = $f['from'] ?? today()->subYears(2)->startOfMonth()->toDateString();   // default: last 2 years
        $to = $f['to'] ?? today()->endOfMonth()->toDateString();

        $query = fn () => Expense::query()
            ->whereBetween('expense_date', [$from, $to.' 23:59:59'])
            ->when($f['category_id'] ?? null, fn (Builder $q, $c) => $q->where('category_id', $c))
            ->when($f['doc_type'] ?? null, fn (Builder $q, $t) => $q->where('doc_type', $t))
            ->when($f['status'] ?? null, fn (Builder $q, $s) => $q->where('status', $s))
            ->when($f['method'] ?? null, fn (Builder $q, $m) => $q->where('payment_method', $m))
            ->when($f['q'] ?? null, fn (Builder $q, $t) => $q->where(fn ($w) => $w->where('description', 'like', "%{$t}%")->orWhere('reference', 'like', "%{$t}%")));

        if ($format = $f['format'] ?? null) {
            $this->authorize('expenses.export');
            $rows = $query()->with(['category', 'counterparty', 'account'])->orderBy('expense_date')->get();
            $cols = [
                Column::make(__('Tarix'), 'expense_date', 'date'),
                Column::make(__('Kateqoriya'), fn ($e) => $e->category?->name ?? '—'),
                Column::make(__('Sənəd'), fn ($e) => $e->doc_type ? $e->docLabel() : null),
                Column::make(__('Təsvir'), 'description'),
                Column::make(__('Kimə'), fn ($e) => $e->counterparty?->name),
                Column::make(__('Məbləğ'), 'amount', 'money'),
                Column::make(__('Valyuta'), 'currency'),
                Column::make('AZN', 'amount_azn', 'money', total: true),
                Column::make('Status', fn ($e) => __(Expense::STATUSES[$e->status][0])),
                Column::make(__('Ödəniş'), fn ($e) => $e->payment_method ? __(Expense::METHODS[$e->payment_method]).($e->account ? ' · '.$e->account->name : '') : '—'),
                Column::make(__('Ödəniş tarixi'), 'paid_at', 'date'),
            ];
            $name = 'xercler-'.$from.'-'.$to;
            $filters = [__('Dövr: ').azdate($from).' — '.azdate($to)];

            return $format === 'pdf'
                ? app(PdfExporter::class)->download(__('Xərclər'), $cols, $rows, $name.'.pdf', $filters)
                : app(SpreadsheetExporter::class)->download(__('Xərclər'), $cols, $rows, $name.'.xlsx', $filters);
        }

        $all = $query()->get(['id', 'status', 'amount_azn', 'category_id', 'doc_type', 'due_date', 'payment_method']);
        $stats = [
            'total' => $all->sum('amount_azn'),
            'paid' => $all->where('status', 'paid')->sum('amount_azn'),
            'unpaid' => $all->where('status', 'unpaid')->sum('amount_azn'),
            'overdue' => $all->where('status', 'unpaid')->filter(fn ($e) => $e->due_date && $e->due_date->lt(today()))->count(),
            'bank' => $all->where('payment_method', 'bank')->sum('amount_azn'),
            'cash' => $all->where('payment_method', 'cash')->sum('amount_azn'),
        ];
        $categories = Category::where('scope', 'expense')->orderBy('name')->get();
        // by category, a document without one by its type
        $byCategory = $all->groupBy(fn ($e) => $e->category_id ?: ($e->doc_type ? 'doc:'.$e->doc_type : 0))->map(fn ($g) => $g->sum('amount_azn'))->sortDesc();

        return view('expenses.index', [
            'expenses' => $query()->with(['category', 'counterparty', 'account', 'deal'])->orderByDesc('expense_date')->orderByDesc('id')->paginate(25)->withQueryString(),
            'stats' => $stats, 'categories' => $categories, 'byCategory' => $byCategory, 'from' => $from, 'to' => $to, 'filters' => $f,
            'unpaidAll' => Expense::where('status', 'unpaid')->sum('amount_azn'),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('expenses.create');
        $deal = $request->integer('deal_id') ? Deal::find($request->integer('deal_id')) : null;

        // filled from elsewhere (the bank audit's «Başqa xərc»): the day, amount, currency, account and text of the bank line
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date')) ? $request->query('date') : today()->toDateString();
        $account = $request->integer('bank_account_id') ? \App\Models\BankAccount::find($request->integer('bank_account_id')) : null;

        return $this->form(new Expense([
            'expense_date' => $date, 'currency' => $account?->currency ?? 'AZN', 'status' => 'paid', 'payment_method' => 'bank', 'paid_at' => $date,
            'deal_id' => $deal?->id, 'project_id' => $deal?->project_id, 'bank_account_id' => $account?->id,
            'amount' => $request->filled('amount') ? abs((float) $request->query('amount')) : null,
            'description' => \Illuminate\Support\Str::limit((string) $request->query('description', ''), 250, '…') ?: null,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('expenses.create');
        $expense = $this->expenses->save(new Expense, $this->validated($request));
        $this->attachFiles($request, $expense);

        $back = (string) $request->input('back');
        $back = str_starts_with($back, url('/').'/') ? $back : null;   // only back into the app

        return redirect()->to($request->boolean('another') ? route('expenses.create') : ($back ?? route('expenses.index')))
            ->with('success', __('Xərc əlavə edildi').($expense->bank_transaction_id ? __(' və ').$expense->account?->name.__(' hesabından silindi') : '').'.');
    }

    public function edit(Request $request, Expense $expense): View
    {
        $this->authorize('expenses.update');
        if ($request->boolean('pay') && $expense->isPayable()) {
            $expense->status = 'paid';
            $expense->payment_method = 'bank';
            $expense->paid_at = today();
        }

        return $this->form($expense);
    }

    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $this->authorize('expenses.update');
        if ($locked = $this->allocatedMessage($expense)) {
            return back()->with('error', $locked);
        }
        $this->expenses->save($expense, $this->validated($request));
        $this->attachFiles($request, $expense);

        return redirect()->route('expenses.index')->with('success', __('Xərc yeniləndi.'));
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $this->authorize('expenses.delete');
        if ($locked = $this->allocatedMessage($expense)) {
            return back()->with('error', $locked);
        }
        $this->expenses->delete($expense);

        return back()->with('success', __('Xərc silindi').($expense->payment_method === 'bank' ? __('; bank hesabından silinmə də ləğv edildi') : '').'.');
    }

    /* ----- categories (Xərc kateqoriyaları) ----- */

    public function categories(): View
    {
        $categories = Category::where('scope', 'expense')->withCount('expenses')->withSum('expenses', 'amount_azn')->orderBy('name')->get();

        return view('expenses.categories', compact('categories'));
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $this->authorize('expenses.create');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('categories')->where('company_id', tenant()->id)->where('scope', 'expense')],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'pl_line' => ['nullable', Rule::in([...array_keys(\App\Support\Reports\ProfitLossReport::expenseLines()), \App\Support\Reports\ProfitLossReport::NONE, \App\Support\Reports\ProfitLossReport::ASSET])],
        ], ['name.unique' => __('Bu adda kateqoriya var.')], ['name' => 'Ad']);
        Category::create($data + ['scope' => 'expense', 'cashflow' => $request->boolean('cashflow', true)]);

        return back()->with('success', __('Kateqoriya əlavə edildi: ').$data['name'].'.');
    }

    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        $this->authorize('expenses.update');
        abort_unless($category->scope === 'expense', 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('categories')->where('company_id', tenant()->id)->where('scope', 'expense')->ignore($category->id)],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'pl_line' => ['nullable', Rule::in([...array_keys(\App\Support\Reports\ProfitLossReport::expenseLines()), \App\Support\Reports\ProfitLossReport::NONE, \App\Support\Reports\ProfitLossReport::ASSET])],
        ], ['name.unique' => __('Bu adda kateqoriya var.')], ['name' => 'Ad']);
        $category->update($data + ['pl_line' => null, 'cashflow' => $request->boolean('cashflow')]);

        return back()->with('success', __('Kateqoriya yeniləndi.'));
    }

    public function destroyCategory(Category $category): RedirectResponse
    {
        $this->authorize('expenses.delete');
        abort_unless($category->scope === 'expense', 404);
        $used = $category->expenses()->count();
        $category->delete();

        return back()->with('success', __('Kateqoriya silindi').($used ? __(' (:v1 xərc kateqoriyasız qaldı)', ['v1' => $used]) : '').'.');
    }

    private function form(Expense $expense): View
    {
        return view('expenses.form', [
            'expense' => $expense,
            'categories' => Category::where('scope', 'expense')->orderBy('name')->get(),
            'accounts' => BankAccount::where('is_active', true)->withBalance()->orderBy('bank_name')->orderBy('currency')->get()->pipe(BankAccount::turanFirst(...)),
            // the number each document type would get now — shown as it is picked
            'nextNumbers' => collect(Expense::DOC_TYPES)->keys()->mapWithKeys(fn ($t) => [$t => Expense::nextNumber($t, $expense->expense_date ?? today())])->all(),
        ]);
    }

    /** A document taken into goods' cost is fixed until its cost allocation is cancelled. */
    private function allocatedMessage(Expense $expense): ?string
    {
        return $expense->cost_allocation_id ? __('Bu sənəd maliyyət dağıtımına daxildir (:n) — əvvəlcə dağıtımı ləğv edin.', ['n' => $expense->allocation?->doc_no]) : null;
    }

    /** The document's scans / PDFs, kept with it. */
    private function attachFiles(Request $request, Expense $expense): void
    {
        foreach ((array) $request->file('files', []) as $file) {
            $path = $file->storeAs('attachments/'.tenant()->id.'/'.now()->format('Y/m'), \Illuminate\Support\Str::uuid().'.'.$file->extension(), 'local');
            $expense->attachments()->create(['original_name' => mb_substr($file->getClientOriginalName(), 0, 190), 'path' => $path,
                'mime' => $file->getMimeType(), 'size' => $file->getSize(), 'uploaded_by' => $request->user()->id]);
        }
    }

    private function validated(Request $request): array
    {
        $request->merge(['amount' => parse_number($request->input('amount'))]);

        return $request->validate([
            'doc_type' => ['required', Rule::in(array_keys(Expense::DOC_TYPES))],
            'doc_number' => ['nullable', 'string', 'max:64'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['file', 'max:'.config('glaust.upload.max_kb'), 'mimes:'.config('glaust.upload.mimes')],
            'expense_date' => ['required', 'date'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('company_id', tenant()->id)->where('scope', 'expense')],
            'pl_line' => ['nullable', Rule::in([...array_keys(\App\Support\Reports\ProfitLossReport::expenseLines()), \App\Support\Reports\ProfitLossReport::NONE, \App\Support\Reports\ProfitLossReport::ASSET])],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'currency' => ['required', Rule::in(config('glaust.currencies'))],
            'counterparty_id' => ['nullable', 'integer', TenantExists::in('counterparties')],
            'project_id' => ['nullable', 'integer', TenantExists::in('projects')],
            'deal_id' => ['nullable', 'integer', TenantExists::in('deals')],
            'status' => ['required', Rule::in(array_keys(Expense::STATUSES))],
            'due_date' => ['nullable', 'date'],
            'payment_method' => ['required_if:status,paid', 'nullable', Rule::in(array_keys(Expense::METHODS))],
            'paid_at' => ['required_if:status,paid', 'nullable', 'date', 'before_or_equal:today'],
            'bank_account_id' => ['required_if:payment_method,bank', 'nullable', 'integer', TenantExists::in('bank_accounts')],
            'reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['bank_account_id.required_if' => __('Hesabdan köçürmə üçün bank hesabını seçin.'), 'paid_at.required_if' => __('Ödəniş tarixini seçin.'), 'payment_method.required_if' => __('Ödəniş üsulunu seçin.')],
            ['doc_type' => __('Sənəd növü'), 'expense_date' => __('Tarix'), 'category_id' => __('Kateqoriya'), 'description' => __('Təsvir'), 'amount' => __('Məbləğ'), 'paid_at' => __('Ödəniş tarixi'), 'bank_account_id' => __('Bank hesabı')]);
    }
}
