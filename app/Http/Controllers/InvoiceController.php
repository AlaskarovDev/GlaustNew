<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Deal;
use App\Models\Invoice;
use App\Services\Cbar\CurrencyRates;
use App\Services\Cbar\RateUnavailable;
use App\Support\Export\PdfExporter;
use App\Support\Export\SpreadsheetExporter;
use App\Rules\SpreadsheetFile;
use App\Jobs\ReadInvoicePdf;
use App\Support\Invoices\AnyInvoiceSheet;
use App\Support\Invoices\DocumentNumber;
use App\Support\Invoices\InvoiceBundle;
use App\Support\Invoices\InvoicePdfReader;
use App\Support\Invoices\PartyCheck;
use App\Support\Invoices\PaymentPlan;
use App\Support\Invoices\TermsTranslator;
use App\Support\Packing\PackingAi;
use App\Support\Invoices\SupplierInvoiceSheet;
use App\Tables\Column;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

class InvoiceController extends Controller
{
    public function template(): Response
    {
        $book = SupplierInvoiceSheet::template();

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), 'glaust-satici-faktura-sablon.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * The seller's invoice from any Excel: the file is read, the columns we need are found by their
     * headers on whichever sheet has them, and the user reviews what was taken before anything is saved.
     */
    public function import(Request $request, Deal $deal): RedirectResponse
    {
        $this->authorize('projects.create');
        // several documents together: their goods become one invoice (see InvoiceBundle)
        $files = array_values(array_filter(Arr::wrap($request->file('files') ?: $request->file('file'))));
        $request->validate(['invoice_date' => ['required', 'date', 'before_or_equal:today']], [], ['invoice_date' => __('Faktura tarixi')]);
        $refuse = fn (string $m) => throw ValidationException::withMessages(['file' => $m]);
        if (! $files) {
            $refuse(__('Faktura faylını seçin.'));
        }
        if (count($files) > InvoiceBundle::MAX_FILES) {
            $refuse(__('Bir dəfəyə ən çoxu :n sənəd seçmək olar.', ['n' => InvoiceBundle::MAX_FILES]));
        }
        $pdf = fn (UploadedFile $f) => InvoicePdfReader::accepts((string) $f->getClientOriginalExtension());   // a PDF (or a photo) is read by Claude; a spreadsheet by its headers
        $seen = [];
        foreach ($files as $f) {
            $label = count($files) > 1 ? '«'.$f->getClientOriginalName().'»' : __('Faktura faylı');
            Validator::make(['file' => $f], ['file' => $pdf($f) ? ['required', 'file', 'max:20480', 'mimes:pdf,png,jpg,jpeg,webp'] : ['required', 'file', 'max:10240', new SpreadsheetFile]], [], ['file' => $label])->validate();
            $hash = md5_file($f->getRealPath());
            if (isset($seen[$hash])) {
                $refuse(__('Eyni sənəd iki dəfə seçilib: :a və :b.', ['a' => $seen[$hash], 'b' => $f->getClientOriginalName()]));
            }
            $seen[$hash] = $f->getClientOriginalName();
        }

        // The seller is needed (the invoice is theirs); the purchase contract is optional.
        if (! $deal->supplier_id) {
            return back()->with('error', __('Satıcının fakturası üçün əvvəlcə sifarişdə satıcını («Satıcı tərəf») seçin.'));
        }
        $toRead = array_filter($files, $pdf);
        if ($toRead && ! PackingAi::configured()) {
            return back()->with('error', __('PDF fakturanı AI oxuyur — bunun üçün Tənzimləmələr → AI-da Claude API açarı lazımdır. Excel faylını isə açarsız yükləmək olar.'));
        }

        $token = (string) Str::uuid();
        $list = [];
        foreach ($files as $i => $f) {
            $name = $f->getClientOriginalName();
            $analysis = null;
            if (! $pdf($f)) {
                try {
                    $analysis = AnyInvoiceSheet::analyze($f->getRealPath());
                } catch (\Throwable $e) {
                    report($e);

                    return back()->with('error', (count($files) > 1 ? $name.': ' : '').__('Fayl Excel kimi oxunmadı (.xlsx, .xls və ya .csv olmalıdır).'));
                }
                // no number in the sheet: the one in the file's name, to be checked on the review
                if (! $analysis['number'] && ! isset($analysis['map']['proforma']) && ($fromName = DocumentNumber::fromFileName($name))) {
                    $analysis = ['number' => $fromName, 'number_from_name' => true] + $analysis;
                }
                if (count($files) > 1 && ! InvoiceBundle::readable($analysis)) {
                    return back()->with('error', __(':f: sütunlar tanınmadı. Bu faylı ayrıca yükləyin — orada sütunları əl ilə seçmək olur.', ['f' => $name]));
                }
            }
            $ext = strtolower($f->getClientOriginalExtension()) ?: 'xlsx';
            $list[] = ['name' => mb_substr($name, 0, 190), 'ext' => $ext, 'mime' => $f->getMimeType(), 'size' => $f->getSize(),
                'stored' => $token.(count($files) > 1 ? '-'.($i + 1) : '').'.'.$ext, 'analysis' => $analysis];
        }
        try {
            $analysis = $toRead ? null : InvoiceBundle::combine($list);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        foreach ($files as $i => $f) {
            $f->storeAs(self::importDir(), $list[$i]['stored'], 'local');
        }
        self::putImport($token, ['deal_id' => $deal->id, 'user_id' => $request->user()->id, 'name' => mb_substr(implode(', ', array_column($list, 'name')), 0, 190), 'files' => $list,
            'invoice_date' => $request->input('invoice_date'), 'status' => $toRead ? 'reading' : 'ready', 'created' => now()->toIso8601String(), 'analysis' => $analysis,
            'additional' => $request->boolean('additional')]);   // «Əlavə invoice»: the review asks only for the commission
        if ($toRead) {   // kept, and Claude reads them right after this response; the review page waits for it
            ReadInvoicePdf::dispatchAfterResponse($token, tenant()->id);
        }

        return redirect()->route('invoices.import.review', [$deal, $token]);
    }

    /** Claude could not read a document: once more, only what is not read yet. */
    public function importRetry(Deal $deal, string $token): RedirectResponse
    {
        $this->authorize('projects.create');
        $import = $this->pendingImport($deal, $token);
        if (($import['status'] ?? '') === 'failed') {
            unset($import['started_at'], $import['requeued'], $import['error']);
            self::putImport($token, ['status' => 'reading', 'created' => now()->toIso8601String()] + $import);
            ReadInvoicePdf::dispatchAfterResponse($token, tenant()->id);
        }

        return redirect()->route('invoices.import.review', [$deal, $token]);
    }

    private static function putImport(string $token, array $import): void
    {
        Storage::disk('local')->put(self::importDir().'/'.$token.'.json', json_encode($import, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** What was found in the file, editable; nothing is saved until it is confirmed. */
    public function importReview(Deal $deal, string $token): View
    {
        $this->authorize('projects.create');
        $import = $this->pendingImport($deal, $token);
        if (($import['status'] ?? 'ready') !== 'ready') {
            // not started a minute after the upload (the process was cut short): hand it to the queue
            if ($import['status'] === 'reading' && empty($import['started_at']) && now()->diffInSeconds(\Carbon\Carbon::parse($import['created']), true) > 60 && empty($import['requeued'])) {
                $import['requeued'] = true;
                self::putImport($token, $import);
                ReadInvoicePdf::dispatch($token, tenant()->id);
            }

            return view('invoices.import-reading', ['deal' => $deal, 'import' => $import, 'token' => $token]);
        }
        $a = $import['analysis'];

        return view('invoices.import-review', [
            'deal' => $deal, 'token' => $token, 'import' => $import, 'analysis' => $a,
            'rows' => AnyInvoiceSheet::rows($a['raw'], $a['map']), 'fields' => AnyInvoiceSheet::FIELDS,
            'warnings' => PartyCheck::warnings($a, $deal, request()->user()),
            'additional' => ! empty($import['additional']), 'main' => self::mainInvoice($deal, 'commission_rate'),
        ]);
    }

    /** The confirmed rows become the invoice(s); rows not sent mean «as found». All or nothing. */
    public function importConfirm(Request $request, Deal $deal, string $token, CurrencyRates $rates): RedirectResponse
    {
        $this->authorize('projects.create');
        $import = $this->pendingImport($deal, $token);
        if (($import['status'] ?? 'ready') !== 'ready') {
            return redirect()->route('invoices.import.review', [$deal, $token]);
        }
        // the lines come as one field: hundreds of them as separate fields would be cut by PHP's max_input_vars
        if (is_array($lines = json_decode((string) $request->input('rows_json'), true))) {
            $request->merge(['rows' => $lines, 'rows_json' => null]);
        }
        $additional = ! empty($import['additional']);
        if ($additional) {
            $request->merge(['commission_rate' => parse_number(str_replace('%', '', (string) $request->input('commission_rate')))]);
        }
        $data = $request->validate([
            'commission_rate' => [Rule::requiredIf($additional), 'nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,4'],
            'invoice_date' => ['nullable', 'date', 'before_or_equal:today'],
            'currency' => ['nullable', Rule::in(config('glaust.currencies'))],
            'number' => ['nullable', 'string', 'max:60'],
            'rows' => ['nullable', 'array', 'max:1000'],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'payment_terms_lang' => ['nullable', Rule::in(array_keys(TermsTranslator::LANGUAGES))],
            'plan' => ['nullable', 'array', 'max:24'],
            'needs_proforma' => ['required', 'boolean'],
        ], ['needs_proforma.required' => __('Proformaya ehtiyac olub-olmadığını seçin.')], ['invoice_date' => __('Faktura tarixi'), 'currency' => __('Valyuta'), 'number' => __('Proforma nömrəsi'), 'payment_terms' => __('Ödəniş şərtləri'), 'commission_rate' => __('Komissiya faizi')]);
        $a = $import['analysis'];
        // another seller's document, or one billed to another company: only after the person says it is right
        if (! $request->boolean('party_ok') && PartyCheck::warnings($a, $deal, $request->user())) {
            return back()->withInput()->with('error', __('Sənəddəki tərəflər bu sifarişə uyğun gəlmir. Yoxlayın; sənəd düzgündürsə, bunu təsdiqləyin.'));
        }
        $rows = $request->has('rows') ? (array) $request->input('rows') : AnyInvoiceSheet::rows($a['raw'], $a['map']);
        $documents = array_filter(array_column($a['documents'] ?? [], 'number'));
        if (! empty($a['documents'])) {   // several documents: one invoice, its lines numbered through
            $rows = array_map(fn ($r) => is_array($r) ? ['proforma' => '', 'line_no' => ''] + $r : $r, $rows);
        }
        $parsed = AnyInvoiceSheet::finalize($rows, $data['number'] ?? $a['number'] ?? null);
        if ($parsed['errors']) {
            return back()->withInput()->with('import_errors', $parsed['errors'])
                ->with('error', count($parsed['errors']).__(' sətirdə çatışmayan və ya uyğunsuz data var — düzəldin və yenidən təsdiq edin.'));
        }

        // a document already here, by itself or inside an invoice made of several
        $taken = $deal->invoices()->where('type', 'supplier')->pluck('number')->flatMap(fn ($n) => InvoiceBundle::numbers((string) $n));
        $existing = $taken->intersect(array_map('strval', [...array_keys($parsed['invoices']), ...$documents]))->unique()->all();
        if ($existing) {
            return back()->withInput()->with('error', __('Bu proforma(lar) artıq bu sifarişdə var: ').implode(', ', $existing).__('. Təkrar import edilmədi.'));
        }
        self::purgeDeleted($deal, array_keys($parsed['invoices']));   // a deleted invoice with the same number may be imported again

        $currency = $data['currency'] ?? $a['currency'] ?? 'EUR';
        $date = $data['invoice_date'] ?? $import['invoice_date'];
        try {
            $rate = $rates->rate($currency, $date);
        } catch (RateUnavailable $e) {
            return back()->withInput()->with('error', $e->getMessage().__(' Faktura yadda saxlanmadı.'));
        }

        // the payment terms as reviewed («as found» when the form did not carry them)
        $asFound = ! $request->has('plan_present');
        $terms = trim((string) ($asFound ? ($a['payment_terms'] ?? '') : ($data['payment_terms'] ?? '')));
        $fileTotal = round(array_sum(array_map(fn ($items) => round(array_sum(array_column($items, 'total')), 2), $parsed['invoices'])), 2);
        $plan = PaymentPlan::clean($asFound ? ($a['payments'] ?? []) : ($data['plan'] ?? []), $fileTotal);
        if (count($parsed['invoices']) > 1 && $fileTotal > 0) {   // several invoices in one file: a fixed sum is shared between them
            $plan = array_map(fn ($p) => $p['percent'] !== null ? $p : ['percent' => round($p['amount'] / $fileTotal * 100, 4), 'amount' => null] + $p, $plan);
        }

        $dir = self::importDir();
        $created = DB::transaction(function () use ($parsed, $deal, $request, $currency, $rate, $date, $import, $dir, $token, $terms, $plan, $data, $additional) {
            $out = [];
            foreach ($parsed['invoices'] as $number => $items) {
                $total = round(array_sum(array_column($items, 'total')), 2);
                $invoice = $deal->invoices()->create([
                    'project_id' => $deal->project_id, 'type' => 'supplier', 'number' => (string) $number,
                    'invoice_date' => $date, 'counterparty_id' => $deal->supplier_id,
                    'contract_id' => $deal->purchase_contract_id, 'currency' => $currency, 'total' => $total,
                    'cbar_rate' => $rate, 'total_azn' => round($total * $rate, 2), 'status' => 'draft',
                    'source_file' => $import['name'], 'created_by' => $request->user()->id, 'payment_terms' => $terms !== '' ? $terms : null,
                    'payment_terms_lang' => $data['payment_terms_lang'] ?? null, 'needs_proforma' => (bool) $data['needs_proforma'],
                    'additional' => $additional,
                ]);
                $invoice->items()->createMany($items);
                PaymentPlan::store($invoice, $plan);
                $out[] = $invoice;
            }
            // the uploaded files stay with the first invoice
            foreach (InvoiceBundle::files($import, $token) as $f) {
                $path = 'attachments/'.tenant()->id.'/'.now()->format('Y/m').'/'.Str::uuid().'.'.$f['ext'];
                if (Storage::disk('local')->exists($dir.'/'.$f['stored'])) {
                    Storage::disk('local')->move($dir.'/'.$f['stored'], $path);
                    $out[0]->attachments()->create(['original_name' => $f['name'], 'path' => $path,
                        'mime' => $f['mime'], 'size' => $f['size'], 'uploaded_by' => $request->user()->id]);
                }
            }
            if (in_array($deal->status, ['draft', 'active'], true)) {
                $deal->update(['status' => 'invoiced']);
            }

            return $out;
        });
        Storage::disk('local')->delete($dir.'/'.$token.'.json');

        $lines = array_sum(array_map('count', $parsed['invoices']));
        $msg = count($created) === 1
            ? __('Faktura :v1 import edildi: :v2 sətir, ', ['v1' => $created[0]->number, 'v2' => $lines]).money($created[0]->total, $currency).'.'
            : count($created).__(' faktura import edildi (:v1 sətir).', ['v1' => $lines]);
        if ($additional) {
            $missing = array_filter(array_map(fn (Invoice $inv) => $this->additionalCalculation($inv, (float) $data['commission_rate']), $created));
            $msg .= ' '.__('Əlavə invoice: komissiya :p% tətbiq olundu, logistika yoxdur.', ['p' => $created[0]->refresh()->commissionLabel()])
                .($missing ? ' '.reset($missing) : '');
        }

        return redirect()->route(count($created) === 1 ? 'invoices.show' : 'deals.show', count($created) === 1 ? $created[0] : $deal)->with('success', $msg);
    }

    private static function importDir(): string
    {
        return 'imports/'.tenant()->id;
    }

    /** @return array<string, mixed> the stored upload of this Trade, or 404 */
    private function pendingImport(Deal $deal, string $token): array
    {
        abort_unless(Str::isUuid($token), 404);
        $json = Storage::disk('local')->get(self::importDir().'/'.$token.'.json');
        $import = $json ? json_decode($json, true) : null;
        abort_unless(is_array($import) && (int) ($import['deal_id'] ?? 0) === $deal->id, 404);

        return $import;
    }

    /** The Trade's main seller invoice an additional one follows: the first one not additional with `$with` set (in `$currency`, for a rate). */
    private static function mainInvoice(Deal $deal, string $with, ?string $currency = null): ?Invoice
    {
        return $deal->invoices()->where('type', 'supplier')->where('additional', false)->where('status', '!=', 'cancelled')
            ->whereNotNull($with)->when($currency, fn ($q) => $q->where('currency', $currency))->orderBy('id')->first();
    }

    /**
     * «Əlavə invoice»: logistics 0, our commission % on every line as on any invoice (Total × %), the conversion and the
     * column rounding of the main invoice (no main one in this currency: the CBAR rate of the invoice date) — then the
     * buyer's documents. @return string|null what is left to do by hand
     */
    private function additionalCalculation(Invoice $invoice, float $rate): ?string
    {
        $main = self::mainInvoice($invoice->deal, 'fx_rate', $invoice->currency);
        if ($main?->column_rounding) {
            $invoice->update(['column_rounding' => $main->column_rounding]);
        }
        app(\App\Support\Invoices\LogisticsAllocator::class)->apply($invoice, 'actual', 'total', $invoice->currency, 0.0);
        app(\App\Support\Invoices\CommissionCalculator::class)->apply($invoice->refresh(), $rate);
        $left = null;
        if ($main) {
            $invoice->update(Arr::only($main->getAttributes(), ['fx_source', 'fx_date', 'fx_bulletin_date', 'fx_base_azn', 'fx_target_azn', 'fx_rate']) + ['fx_updated_at' => now()]);
        } else {
            try {
                app(\App\Support\Invoices\RubConverter::class)->apply($invoice, 'cbar', $invoice->invoice_date->toDateString());
            } catch (ValidationException $e) {
                $left = collect($e->errors())->flatten()->first().' '.__('Kursu fakturada tətbiq edin — sənədlər ondan sonra yaranacaq.');
            }
        }
        $this->documentsReady($invoice->refresh());

        return $left;
    }

    /** Fakturasız: only the Total (as in the Total column) without lines; logistics, commission and RUB follow as usual. */
    public function manual(Request $request, Deal $deal, \App\Support\Invoices\ManualInvoice $manual): RedirectResponse
    {
        $this->authorize('projects.create');
        // The seller is needed (the invoice is theirs); the purchase contract is optional.
        if (! $deal->supplier_id) {
            return back()->with('error', __('Satıcının fakturası üçün əvvəlcə sifarişdə satıcını («Satıcı tərəf») seçin.'));
        }
        $request->merge(['amount' => parse_number($request->input('amount'))]);
        $data = $request->validate([
            'number' => ['nullable', 'string', 'max:60', Rule::unique('invoices', 'number')->where('deal_id', $deal->id)->where('type', 'supplier')->whereNull('deleted_at')],
            'invoice_date' => ['required', 'date', 'before_or_equal:today'],
            'currency' => ['required', Rule::in(config('glaust.currencies'))],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
        ], [], ['number' => __('Faktura nömrəsi'), 'invoice_date' => __('Faktura tarixi'), 'currency' => __('Valyuta'), 'amount' => __('Məbləğ')]);
        if (! empty($data['number'])) {
            self::purgeDeleted($deal, [$data['number']]);
        }
        $invoice = $manual->create($deal, ['number' => $data['number'] ?? null, 'invoice_date' => $data['invoice_date'], 'currency' => $data['currency'], 'amount' => (float) $data['amount']], $request->user()->id);

        return redirect()->route('invoices.show', $invoice)->with('success', __('Fakturasız məbləğ daxil edildi: :v1. İndi logistika, komissiya və RUB çevirməsini tətbiq edin.', ['v1' => money($invoice->total, $invoice->currency)]));
    }

    /** Fakturasız: the final figure with every cost included, as the user has it — stored, never recomputed. */
    public function final(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('projects.update');
        abort_unless($invoice->isManual(), 404);
        $request->merge(['final_amount' => parse_number($request->input('final_amount'))]);
        $before = $invoice->final_amount !== null ? round((float) $invoice->final_amount, 2) : null;
        $changing = $before !== null && abs($before - round((float) $request->input('final_amount'), 2)) >= 0.005;
        // a figure already billed and now changed: why and from when — the reconciliation act shows it
        $data = $request->validate([
            'final_amount' => ['required', 'numeric', 'gt:0', 'max:99999999999'],
            'change_reason' => [$changing ? 'required' : 'nullable', 'string', 'max:255'],
            'change_date' => ['nullable', 'date', 'before_or_equal:today'],
        ], ['change_reason.required' => __('Məbləğ dəyişir — səbəbini yazın.')], ['final_amount' => __('Yekun məbləğ'), 'change_reason' => __('Dəyişmənin səbəbi')]);
        $after = round((float) $data['final_amount'], 2);
        DB::transaction(function () use ($invoice, $before, $after, $changing, $data, $request) {
            $cur = $invoice->final_currency ?: \App\Support\Invoices\RubConverter::target($invoice);
            if ($changing) {
                \App\Models\SaleAmountChange::create(['invoice_id' => $invoice->id, 'deal_id' => $invoice->deal_id, 'change_date' => $data['change_date'] ?? today()->toDateString(),
                    'currency' => $cur, 'total_before' => $before, 'total_after' => $after, 'difference' => round($after - $before, 2),
                    'reason' => trim($data['change_reason']), 'created_by' => $request->user()->id]);
            }
            $invoice->update(['final_amount' => $after, 'final_currency' => $cur]);
        });

        return back()->with('success', __('Yekun məbləğ yadda saxlandı: :v1.', ['v1' => money($invoice->final_amount, $invoice->final_currency)])
            .($changing ? ' '.__('Dəyişmə üzləşmə aktına yazıldı.') : ''));
    }

    public function clearFinal(Invoice $invoice): RedirectResponse
    {
        $this->authorize('projects.update');
        abort_unless($invoice->isManual(), 404);
        $invoice->update(['final_amount' => null, 'final_currency' => null]);

        return back()->with('success', __('Yekun məbləğ silindi.'));
    }

    /** Deleted invoices keep their number in the unique index: remove them for good before the number is reused. */
    private static function purgeDeleted(Deal $deal, array $numbers): void
    {
        Invoice::onlyTrashed()->where('deal_id', $deal->id)->where('type', 'supplier')->whereIn('number', array_map('strval', $numbers))
            ->get()->each(function (Invoice $old) {
                \App\Models\SalesDocument::withTrashed()->where('source_invoice_id', $old->id)->update(['source_invoice_id' => null]);
                $old->forceDelete();
            });
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load(['deal', 'project', 'counterparty', 'contract', 'items', 'creator', 'attachments.uploader', 'salesDocuments']);
        $invoice->items->each->setRelation('invoice', $invoice);
        $history = AuditLog::with('user')->where('auditable_type', 'invoice')->where('auditable_id', $invoice->id)->latest('created_at')->limit(15)->get();

        // The proforma is a snapshot (it may hold hand edits); flag it when the calculation has moved on.
        $proforma = \App\Models\SalesDocument::proformaOf($invoice->salesDocuments, $invoice->id);
        $proformaStale = $proforma && ! $invoice->hidesProforma() && app(\App\Support\Invoices\SalesDocumentBuilder::class)->isStale($proforma->setRelation('sourceInvoice', $invoice));

        return view('invoices.show', ['invoice' => $invoice, 'history' => $history, 'columns' => SupplierInvoiceSheet::COLUMNS, 'proformaStale' => $proformaStale]);
    }

    public function status(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('projects.update');
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Invoice::STATUSES))]]);
        $invoice->update($data);

        return back()->with('success', 'Status: '.Invoice::STATUSES[$data['status']][0]);
    }

    /**
     * Logistics cost after the import: forecast or actual; one amount split by Total share,
     * or an amount per line — all lines in one currency.
     */
    public function logistics(Request $request, Invoice $invoice, \App\Support\Invoices\LogisticsAllocator $allocator): RedirectResponse
    {
        $this->authorize('projects.update');
        if ($invoice->status === 'cancelled') {
            return back()->with('error', __('Ləğv edilmiş fakturaya xərc əlavə olunmur.'));
        }
        if ($invoice->isAdditional()) {
            return back()->with('error', __('Əlavə invoice-də logistika olmur — yalnız komissiya.'));
        }
        $request->merge([
            'logistics_amount' => parse_number($request->input('logistics_amount')),
            'items' => array_map(fn ($v) => $v === null || $v === '' ? null : parse_number($v), (array) $request->input('items', [])),
        ]);
        $currencies = Rule::in(config('glaust.currencies'));
        $data = $request->validate([
            'logistics_mode' => ['required', Rule::in(array_keys(Invoice::LOGISTICS_MODES))],
            'logistics_method' => ['required', Rule::in(array_keys(Invoice::LOGISTICS_METHODS))],
            'logistics_currency' => ['required_if:logistics_method,total', 'nullable', $currencies],
            'logistics_amount' => ['required_if:logistics_method,total', 'nullable', 'numeric', 'min:0', 'max:999999999'],
            'items' => ['required_if:logistics_method,per_item', 'array'],
            'items.*' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'item_currency' => ['required_if:logistics_method,per_item', 'array'],
            'item_currency.*' => ['nullable', $currencies],
        ], [], ['logistics_mode' => __('Xərcin növü'), 'logistics_method' => __('Bölüşdürmə üsulu'), 'logistics_currency' => __('Valyuta'), 'logistics_amount' => __('Logistika xərci')]);

        $currency = $data['logistics_currency'] ?? null;
        if ($data['logistics_method'] === 'per_item') {
            $used = array_values(array_unique(array_filter((array) ($data['item_currency'] ?? []))));
            if (count($used) !== 1) {
                return back()->withInput()->withErrors(['item_currency' => count($used) ? __('Bütün məhsullar üzrə xərc eyni valyutada olmalıdır (seçilib: ').implode(', ', $used).').' : __('Valyutanı seçin.')]);
            }
            $currency = $used[0];
        }

        $allocator->apply($invoice, $data['logistics_mode'], $data['logistics_method'], $currency,
            isset($data['logistics_amount']) ? (float) $data['logistics_amount'] : null, $data['items'] ?? []);
        $invoice->refresh();
        $this->documentsReady($invoice);

        return back()->with('success', __('Logistika xərci (').__(Invoice::LOGISTICS_MODES[$invoice->logistics_mode]).__(') bölüşdürüldü: ')
            .money($invoice->logistics_amount, $invoice->logistics_currency)
            .($invoice->logistics_currency !== $invoice->currency ? ' = '.money($invoice->logistics_total, $invoice->currency) : '').'.');
    }

    /**
     * The imported lines corrected by hand: changed (code, description, HS code, quantity, UOM, price, Total), added, removed —
     * then numbered 1…n in the order given. The seller's own figures change — under the invoice's freight / discount when it has
     * them — and everything that follows the Totals is worked again: the invoice total, freight and discount, a logistics cost
     * spread by Total (one entered per line: 0 for a new line), our commission.
     */
    public function updateItems(Request $request, Invoice $invoice, \App\Support\Invoices\FreightDiscount $terms): RedirectResponse
    {
        $this->authorize('projects.update');
        if ($invoice->type !== 'supplier' || $invoice->isManual() || $invoice->status === 'cancelled') {
            return back()->with('error', __('Yalnız import olunmuş satıcı fakturasının sətirləri redaktə olunur.'));
        }
        $items = $invoice->items()->get()->keyBy('id');
        $rows = array_values((array) $request->input('rows', []));
        foreach ($rows as $i => $r) {
            foreach (['quantity', 'unit_price', 'total'] as $k) {
                $rows[$i][$k] = isset($r[$k]) && $r[$k] !== '' ? parse_number($r[$k]) : null;
            }
        }
        $request->merge(['rows' => $rows]);
        $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*.id' => ['nullable', 'integer'],
            'rows.*.product_code' => ['nullable', 'string', 'max:64'],
            'rows.*.description' => ['required', 'string', 'max:255'],
            'rows.*.hs_code' => ['nullable', 'string', 'max:20'],
            'rows.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'rows.*.uom' => ['nullable', 'string', 'max:16'],
            'rows.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'rows.*.total' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ], ['rows.required' => __('Fakturada ən azı bir sətir qalmalıdır.'), 'rows.min' => __('Fakturada ən azı bir sətir qalmalıdır.')],
            ['rows.*.description' => 'Description', 'rows.*.quantity' => 'Quantity', 'rows.*.unit_price' => 'Unit Price', 'rows.*.total' => 'Total']);
        $ids = array_values(array_filter(array_map(fn ($r) => isset($r['id']) && $r['id'] !== '' ? (int) $r['id'] : null, $rows)));
        if (array_diff($ids, $items->keys()->all()) || count($ids) !== count(array_unique($ids))) {
            abort(404);
        }

        $hasTerms = $invoice->freight_amount !== null || $invoice->discount_percent !== null;
        $perItem = $invoice->logistics_method === 'per_item';
        [$added, $removed, $sorted] = [0, 0, []];
        DB::transaction(function () use ($request, $rows, $items, $ids, $invoice, $terms, $hasTerms, $perItem, &$added, &$removed, &$sorted) {
            if ($request->boolean('reorder_others')) {   // the goods were dragged: the documents too (found by the lines as they were)
                $sorted = $this->orderDocuments($invoice, $items, $ids);
            }
            foreach ($items->except($ids) as $gone) {
                $gone->delete();
                $removed++;
            }
            foreach ($rows as $n => $r) {
                $qty = round((float) $r['quantity'], 3);
                $price = round((float) $r['unit_price'], 4);
                $total = $r['total'] !== null ? round((float) $r['total'], 2) : round($qty * $price, 2);
                $data = ['line_no' => $n + 1, 'product_code' => trim((string) ($r['product_code'] ?? '')) ?: null, 'description' => trim($r['description']),
                    'hs_code' => trim((string) ($r['hs_code'] ?? '')) ?: null, 'quantity' => $qty, 'uom' => trim((string) ($r['uom'] ?? '')) ?: null]
                    + ($hasTerms ? ['base_unit_price' => $price, 'base_total' => $total] : ['unit_price' => $price, 'total' => $total]);
                if (! empty($r['id'])) {
                    $items[(int) $r['id']]->update($data);
                } else {
                    // a new line under terms starts from its own figure (the terms put it in total / unit_price below)
                    $invoice->items()->create($data + ['unit_price' => $price, 'total' => $total]
                        + ($perItem && $invoice->hasLogistics() ? ['logistics_original' => 0, 'logistics' => 0] : []));
                    $added++;
                }
            }
            // the seller's figures again through the terms (none: just the new Totals) — totals, logistics, commission follow
            $terms->apply($invoice->fresh(), $invoice->freight_amount !== null ? (float) $invoice->freight_amount : null,
                $invoice->discount_percent !== null ? (float) $invoice->discount_percent : null,
                $invoice->discount_mode === 'amount' ? (float) $invoice->discount_amount : null);   // an amount stays the amount
            if ($perItem && $invoice->hasLogistics()) {   // the lines' own costs, fewer or more lines now
                $fresh = $invoice->items()->get();
                $invoice->update(['logistics_amount' => round((float) $fresh->sum('logistics_original'), 2), 'logistics_total' => round((float) $fresh->sum('logistics'), 2)]);
            }
        });
        $invoice->refresh();
        $this->documentsReady($invoice);

        return back()->with('success', __('Sətirlər yeniləndi').($added ? __(' (:n əlavə edildi)', ['n' => $added]) : '').($removed ? __(' (:n silindi)', ['n' => $removed]) : '')
            .__('. Fakturanın cəmi: ').money($invoice->total, $invoice->currency).'.'.($sorted ? ' '.__('Eyni sıra tətbiq olundu: ').implode(', ', $sorted).'.' : ''));
    }

    /**
     * The goods dragged into another order: every line of the invoice, numbered 1…n again. No figure changes, and the
     * documents already made follow only when asked to (`others`).
     */
    public function orderItems(Request $request, Invoice $invoice): JsonResponse
    {
        $this->authorize('projects.update');
        if ($invoice->type !== 'supplier' || $invoice->isManual() || $invoice->status === 'cancelled') {
            return response()->json(['ok' => false, 'message' => __('Yalnız import olunmuş satıcı fakturasının sətirləri redaktə olunur.')]);
        }
        $order = array_map(fn ($v) => is_scalar($v) ? (int) $v : 0, array_values((array) $request->input('order', [])));
        $items = $invoice->items()->get()->keyBy('id');
        if (count($order) !== $items->count() || array_diff($items->keys()->all(), $order)) {   // changed meanwhile in another window
            return response()->json(['ok' => false, 'message' => __('Fakturanın sətirləri dəyişib — səhifə yenilənir, yenidən cəhd edin.')]);
        }
        $sorted = [];
        DB::transaction(function () use ($request, $order, $items, $invoice, &$sorted) {
            foreach ($order as $n => $id) {
                $items[$id]->update(['line_no' => $n + 1]);
            }
            if ($request->boolean('others')) {
                $sorted = $this->orderDocuments($invoice, $items, $order);
            }
        });
        $request->session()->flash('success', __('Malların sırası dəyişdirildi.').($sorted ? ' '.__('Eyni sıra tətbiq olundu: ').implode(', ', $sorted).'.' : ''));

        return response()->json(['ok' => true]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\InvoiceItem>  $items  by id, in the order before
     * @param  list<int>  $ids  the new order
     */
    private function orderDocuments(Invoice $invoice, \Illuminate\Support\Collection $items, array $ids): array
    {
        $place = array_flip($items->keys()->all());

        return \App\Support\Invoices\LineOrder::follow($invoice, $items->values()->map(fn ($it) => ['description' => $it->description, 'quantity' => $it->quantity])->all(),
            array_map(fn ($id) => $place[$id], $ids), $invoice);
    }

    /**
     * The seller invoice's own terms, both optional: the freight it bills (NAVLUN) and a discount in percent — spread
     * over the lines by their Total. Both empty: back to the seller's own figures.
     */
    public function terms(Request $request, Invoice $invoice, \App\Support\Invoices\FreightDiscount $terms): RedirectResponse
    {
        $this->authorize('projects.update');
        if ($invoice->type !== 'supplier' || $invoice->isManual() || $invoice->status === 'cancelled') {
            return back()->with('error', __('Navlun və endirim yalnız məhsul sətirləri olan satıcı fakturasına tətbiq olunur.'));
        }
        // the discount: in percent (the old field name too) or as an amount
        $mode = $request->input('discount_mode') === 'amount' ? 'amount' : 'percent';
        $raw = $request->input('discount_value', $request->input('discount_percent'));
        $request->merge([
            'freight_amount' => parse_number($request->input('freight_amount')),
            'discount_value' => parse_number(str_replace('%', '', (string) $raw)),
        ]);
        $data = $request->validate([
            'freight_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'discount_value' => $mode === 'percent' ? ['nullable', 'numeric', 'min:0', 'lt:100', 'decimal:0,4'] : ['nullable', 'numeric', 'min:0', 'max:999999999', 'decimal:0,2'],
        ], [], ['freight_amount' => __('Navlun'), 'discount_value' => $mode === 'percent' ? __('Endirim faizi') : __('Endirim məbləği')]);
        $value = isset($data['discount_value']) ? (float) $data['discount_value'] : null;

        $terms->apply($invoice, isset($data['freight_amount']) ? (float) $data['freight_amount'] : null,
            $mode === 'percent' ? $value : null, $mode === 'amount' ? $value : null);
        $invoice->refresh();
        $this->documentsReady($invoice);

        $parts = array_filter([
            $invoice->discount_percent !== null ? ($invoice->discount_mode === 'amount'
                ? __('endirim −:a (:p%)', ['p' => rtrim(rtrim(num($invoice->discount_percent, 2), '0'), ','), 'a' => money($invoice->discount_amount, $invoice->currency)])
                : __('endirim :p% = −:a', ['p' => rtrim(rtrim(num($invoice->discount_percent, 4), '0'), ','), 'a' => money($invoice->discount_amount, $invoice->currency)])) : null,
            $invoice->freight_amount !== null ? __('navlun +:a', ['a' => money($invoice->freight_amount, $invoice->currency)]) : null,
        ]);

        return back()->with('success', $parts
            ? __('Məhsullar arasında bölüşdürüldü: ').implode(', ', $parts).__('. Fakturanın cəmi: ').money($invoice->total, $invoice->currency).'.'
            : __('Navlun və endirim silindi — satıcının ilkin rəqəmləri bərpa olundu.'));
    }

    /** The seller's payment terms: the text and the parts with their dates. */
    public function paymentPlan(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('projects.update');
        if ($invoice->type !== 'supplier' || $invoice->status === 'cancelled') {
            return back()->with('error', __('Bu fakturada ödəniş şərtləri dəyişdirilmir.'));
        }
        $data = $request->validate(['payment_terms' => ['nullable', 'string', 'max:255'],
            'payment_terms_lang' => ['nullable', Rule::in(array_keys(TermsTranslator::LANGUAGES))], 'plan' => ['nullable', 'array', 'max:24']],
            [], ['payment_terms' => __('Ödəniş şərtləri')]);
        $plan = PaymentPlan::clean($data['plan'] ?? [], $invoice->adjustedTotal());
        DB::transaction(function () use ($invoice, $data, $plan) {
            $invoice->update(['payment_terms' => $data['payment_terms'] ?? null, 'payment_terms_lang' => $data['payment_terms_lang'] ?? null]);
            PaymentPlan::store($invoice, $plan);
        });

        return back()->with('success', __('Ödəniş şərtləri yadda saxlandı.'));
    }

    public function clearLogistics(Invoice $invoice, \App\Support\Invoices\LogisticsAllocator $allocator): RedirectResponse
    {
        $this->authorize('projects.update');
        if ($invoice->isAdditional()) {
            return back()->with('error', __('Əlavə invoice-də logistika olmur — yalnız komissiya.'));
        }
        $allocator->clear($invoice);

        return back()->with('success', __('Logistika xərci silindi.'));
    }

    /** Our commission %: applied to every line (Total × %), before or after the logistics cost. */
    public function commission(Request $request, Invoice $invoice, \App\Support\Invoices\CommissionCalculator $calculator): RedirectResponse
    {
        $this->authorize('projects.update');
        if ($invoice->status === 'cancelled') {
            return back()->with('error', __('Ləğv edilmiş fakturaya komissiya tətbiq olunmur.'));
        }
        $request->merge(['commission_rate' => parse_number(str_replace('%', '', (string) $request->input('commission_rate')))]);
        $data = $request->validate([
            'commission_rate' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,4'],
        ], [], ['commission_rate' => __('Komissiya faizi')]);

        $calculator->apply($invoice, (float) $data['commission_rate']);
        $invoice->refresh();
        $this->documentsReady($invoice);

        return back()->with('success', __('Komissiya ').$invoice->commissionLabel().__('% tətbiq olundu: ').money($invoice->commission_total, $invoice->currency).'.');
    }

    public function clearCommission(Invoice $invoice, \App\Support\Invoices\CommissionCalculator $calculator): RedirectResponse
    {
        $this->authorize('projects.update');
        $calculator->clear($invoice);

        return back()->with('success', __('Komissiya silindi.'));
    }

    /**
     * Invoice currency -> RUB for the RUR columns, for the date our invoice will be issued:
     * the CBAR rate of that day, or a forecast rate for a day CBAR has not published yet.
     */
    public function rub(Request $request, Invoice $invoice, \App\Support\Invoices\RubConverter $converter): RedirectResponse
    {
        $this->authorize('projects.update');
        if ($invoice->status === 'cancelled') {
            return back()->with('error', __('Ləğv edilmiş fakturada çevirmə edilmir.'));
        }
        $request->merge(['fx_base_azn' => parse_number($request->input('fx_base_azn')), 'fx_target_azn' => parse_number($request->input('fx_target_azn'))]);
        $data = $request->validate([
            'fx_source' => ['required', Rule::in(array_keys(\App\Support\Invoices\RubConverter::SOURCES))],
            'fx_date' => ['required', 'date', Rule::when($request->input('fx_source') === 'cbar', ['before_or_equal:today'])],
            'fx_base_azn' => ['required_if:fx_source,forecast', 'nullable', 'numeric', 'gt:0', 'max:1000000'],
            'fx_target_azn' => ['required_if:fx_source,forecast', 'nullable', 'numeric', 'gt:0', 'max:1000000'],
            'round_digits' => ['nullable', 'integer', 'min:0', 'max:8'],
        ], ['fx_date.before_or_equal' => __('Gələcək tarix üçün CBAR kursu hələ dərc olunmayıb — «Proqnoz» seçin.')],
            ['fx_source' => __('Kurs mənbəyi'), 'fx_date' => __('Faktura tarixi'), 'fx_base_azn' => __('Proq ').$invoice->currency, 'fx_target_azn' => __('Proq RUB')]);

        $forecast = $data['fx_source'] === 'forecast';
        $converter->apply($invoice, $data['fx_source'], $data['fx_date'],
            $forecast ? (float) $data['fx_base_azn'] : null, $forecast ? (float) $data['fx_target_azn'] : null);
        $invoice->refresh();
        if (isset($data['round_digits'])) {   // «Round» chosen in the form itself
            $rounded = round((float) $invoice->fx_rate, (int) $data['round_digits']);
            if ($rounded > 0) {
                $converter->override($invoice, $rounded);
                $invoice->refresh();
            }
        }
        $this->documentsReady($invoice);

        return back()->with('success', __(\App\Support\Invoices\RubConverter::SOURCES[$invoice->fx_source]).__(' tətbiq olundu: 1 ').$invoice->currency.' = '.num($invoice->fx_rate, 4).' RUB ('.azdate($invoice->fx_date).').');
    }

    /** Hand-edit the conversion rate (1 {currency} = ? {target}); every RUR figure and report then uses it. */
    public function rubRate(Request $request, Invoice $invoice, \App\Support\Invoices\RubConverter $converter): RedirectResponse
    {
        $this->authorize('projects.update');
        if (! $invoice->hasRub()) {
            return back()->with('error', __('Əvvəlcə kursu tətbiq edin.'));
        }
        if ($request->filled('round_digits')) {   // «Round»: the calculated rate rounded to as many decimals as asked
            $data = $request->validate(['round_digits' => ['integer', 'min:0', 'max:8']], [], ['round_digits' => __('Rəqəm sayı')]);
            $base = \App\Support\Invoices\RubConverter::computed($invoice) ?? (float) $invoice->fx_rate;
            $rounded = round($base, (int) $data['round_digits']);
            if ($rounded <= 0) {
                return back()->with('error', __('Bu qədər yuvarlaqlaşdırmada kurs 0 olur.'));
            }
            $converter->override($invoice, $rounded);
        } else {
            $request->merge(['fx_rate' => parse_number($request->input('fx_rate'))]);
            $data = $request->validate(['fx_rate' => ['required', 'numeric', 'gt:0', 'max:1000000']], [], ['fx_rate' => __('Kurs')]);
            $converter->override($invoice, (float) $data['fx_rate']);
        }
        $invoice->refresh();

        return back()->with('success', __('Kurs dəyişdi: 1 ').$invoice->currency.' = '.rate_fmt($invoice->fx_rate).' '.\App\Support\Invoices\RubConverter::target($invoice).'.');
    }

    /**
     * The computed columns of the lines typed by hand: rows[item id][column key] = figure; an empty field brings the formula
     * back. The invoice's commission total follows the lines' commissions; documents already made keep their lines until refreshed.
     */
    public function overrideItems(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('projects.update');
        if ($invoice->type !== 'supplier' || $invoice->isManual() || $invoice->status === 'cancelled') {
            return back()->with('error', __('Yalnız import olunmuş satıcı fakturasının sətirləri redaktə olunur.'));
        }
        $items = $invoice->items()->get()->keyBy('id');
        $given = (array) $request->input('ovr', []);
        if (array_diff(array_map('intval', array_keys($given)), $items->keys()->all())) {
            abort(404);
        }
        $parsed = [];
        foreach ($given as $id => $cols) {
            foreach (array_intersect_key((array) $cols, array_flip(\App\Models\InvoiceItem::OVERRIDABLE)) as $k => $v) {
                $v = trim((string) $v);
                $parsed[(int) $id][$k] = $v === '' ? null : (parse_number($v) ?? $v);   // text stays text, so it fails validation
            }
        }
        $request->merge(['parsed' => $parsed]);
        $request->validate(['parsed.*.*' => ['nullable', 'numeric', 'min:0', 'max:999999999999']], [], ['parsed.*.*' => __('Rəqəm')]);

        $changed = 0;
        DB::transaction(function () use ($parsed, $items, $invoice, &$changed) {
            foreach ($parsed as $id => $cols) {
                $item = $items[$id];
                $now = array_filter(array_replace($item->overrides ?? [], $cols), fn ($v) => $v !== null);
                $now = array_map(fn ($v) => round((float) $v, 4), $now);
                if ($now != ($item->overrides ?? [])) {
                    $item->update(['overrides' => $now ?: null]);
                    $changed++;
                }
            }
            $this->sumCommission($invoice);
        });

        return back()->with('success', $changed ? __(':n sətir yeniləndi. Boş xana düsturla hesablanır.', ['n' => $changed]) : __('Dəyişiklik yoxdur.'));
    }

    private function sumCommission(Invoice $invoice): void
    {
        if ($invoice->hasCommission()) {
            $invoice->update(['commission_total' => round((float) $invoice->items()->get()->sum(fn ($it) => (float) $it->setRelation('invoice', $invoice)->commissionExact()), 2)]);
        }
    }

    /** «Round» on a computed column: as many digits after the comma as asked, for every line; empty digits — without it again. */
    public function roundColumn(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('projects.update');
        if ($invoice->type !== 'supplier' || $invoice->isManual() || $invoice->status === 'cancelled') {
            return back()->with('error', __('Yalnız import olunmuş satıcı fakturasının sətirləri redaktə olunur.'));
        }
        $data = $request->validate(['column' => ['required', Rule::in(\App\Models\InvoiceItem::OVERRIDABLE)], 'digits' => ['nullable', 'integer', 'min:0', 'max:4']],
            [], ['digits' => __('Rəqəm sayı')]);
        $rounding = $invoice->column_rounding ?? [];
        unset($rounding[$data['column']]);
        if (isset($data['digits'])) {
            $rounding[$data['column']] = (int) $data['digits'];
        }
        DB::transaction(function () use ($invoice, $rounding) {
            $invoice->update(['column_rounding' => $rounding ?: null]);
            $this->sumCommission($invoice);
        });

        return back()->with('success', isset($data['digits']) ? __('Sütun vergüldən sonra :n rəqəmə yuvarlaqlaşdırıldı.', ['n' => (int) $data['digits']]) : __('Sütunun yuvarlaqlaşdırılması ləğv edildi.'));
    }

    public function clearRub(Invoice $invoice, \App\Support\Invoices\RubConverter $converter): RedirectResponse
    {
        $this->authorize('projects.update');
        $converter->clear($invoice);

        return back()->with('success', __('RUB çevirməsi silindi.'));
    }

    /** Create the buyer's documents (proforma, specification, commercial invoice, packing list) the first time the calculation is complete. */
    private function documentsReady(Invoice $invoice): void
    {
        $created = app(\App\Support\Invoices\SalesDocumentBuilder::class)->ensureFor($invoice);
        if ($created) {
            session()->flash('documents_created', collect($created)->reject(fn ($d) => $d->isProforma() && $invoice->hidesProforma())->map(fn ($d) => $d->title().' '.$d->number)->all());
        }
    }

    /** The answer to «Proformaya ehtiyac varmı?» changed later: the proforma appears in the lists or leaves them. */
    public function needsProforma(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorize('projects.update');
        abort_if($invoice->type !== 'supplier' || $invoice->isManual(), 404);
        $invoice->update(['needs_proforma' => (bool) $request->validate(['needs_proforma' => ['required', 'boolean']])['needs_proforma']]);

        return back()->with('success', $invoice->needs_proforma ? __('Proforma sənədlər siyahısında göstərilir.') : __('Proforma sənədlər siyahısından çıxarıldı.'));
    }

    /** Recreate a deleted or missing buyer document from the current calculation. */
    public function documents(Invoice $invoice, \App\Support\Invoices\SalesDocumentBuilder $builder): RedirectResponse
    {
        $this->authorize('projects.update');
        if ($invoice->isManual()) {
            return back()->with('error', __('Fakturasız məbləğ üçün sənəd hazırlanmır.'));
        }
        if (! $invoice->rubReady()) {
            return back()->with('error', __('Əvvəlcə 3 addımı tamamlayın: logistika, komissiya, RUB konvertasiyası.'));
        }
        $created = $builder->ensureFor($invoice);

        return back()->with('success', $created ? __('Yaradıldı: ').collect($created)->reject(fn ($d) => $d->isProforma() && $invoice->hidesProforma())->map(fn ($d) => $d->title().' '.$d->number)->implode(', ').'.' : __('Sənədlər artıq mövcuddur.'));
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        $this->authorize('projects.delete');
        $deal = $invoice->deal_id;
        DB::transaction(function () use ($invoice) {
            $invoice->salesDocuments()->get()->each->delete();   // its proforma / specification / CI / PL go with it
            $invoice->delete();
        });

        return redirect()->route('deals.show', $deal)->with('success', __('Faktura :v1 silindi.', ['v1' => $invoice->number]));
    }

    public function export(Request $request, Invoice $invoice): Response
    {
        $invoice->load('items', 'deal', 'counterparty');
        $invoice->items->each->setRelation('invoice', $invoice);
        $rub = $invoice->rubReady();
        $cols = [];
        foreach (SupplierInvoiceSheet::COLUMNS as $key => [$label, $fillable]) {
            $both = $invoice->hasLogistics() && $invoice->hasCommission();
            $computed = $invoice->isManual() ? null : match (true) {   // a manual entry's figure is entered, not computed
                $key === 'logistics' && $invoice->hasLogistics() => Column::make($label.' ('.$invoice->currency.')', fn ($it) => $it->logisticsValue(), 'money', total: true),
                $key === 'unit_price_log' && $invoice->hasLogistics() => Column::make($label, fn ($it) => $it->unitPriceLog(), 'money'),
                $key === 'fee' && $invoice->hasCommission() => Column::make('Commission '.$invoice->commissionLabel().'%', fn ($it) => $it->commissionExact(), 'money', total: true),
                $key === 'unit_price_ccl_eur' && $both => Column::make($label, fn ($it) => $it->unitPriceCcl(), 'money'),
                $key === 'total_ccl_eur' && $both => Column::make($label, fn ($it) => $it->totalCcl(), 'money', total: true),
                $key === 'unit_price_rur' && $rub => Column::make($label, fn ($it) => $it->unitPriceRub(), 'money'),
                $key === 'total_rur' && $rub => Column::make($label, fn ($it) => $it->totalRub(), 'money', total: true),
                $key === 'unit_price_rur_rounded' && $rub => Column::make($label.' (yuvarlaq)', fn ($it) => $it->unitPriceRubRounded(), 'money'),
                $key === 'total_rur_rounded' && $rub => Column::make($label.' (yuvarlaq)', fn ($it) => $it->totalRubRounded(), 'money', total: true),
                default => null,
            };
            if ($computed) {
                $cols[] = $computed;

                continue;
            }
            if (! $fillable) {
                continue; // computed columns whose inputs are not entered yet
            }
            $cols[] = match ($key) {
                'proforma' => Column::make($label, fn () => $invoice->number),
                'line_no' => Column::make($label, 'line_no', 'number'),
                'quantity' => Column::make($label, 'quantity', 'number', total: true),
                'unit_price' => Column::make($label, 'unit_price', 'rate'),
                'total' => Column::make($label, 'total', 'money', total: true),
                default => Column::make($label, $key),
            };
        }
        $title = $invoice->typeLabel().' '.$invoice->number;
        $filters = [($invoice->counterparty?->name ?? '').' · '.azdate($invoice->invoice_date).' · Sifariş '.$invoice->deal?->code];
        $name = 'faktura-'.Str::slug($invoice->number).'-'.now()->format('Y-m-d');

        return $request->query('format') === 'pdf'
            ? app(PdfExporter::class)->download($title, $cols, $invoice->items, $name.'.pdf', $filters)
            : app(SpreadsheetExporter::class)->download($title, $cols, $invoice->items, $name.'.xlsx', $filters);
    }
}
