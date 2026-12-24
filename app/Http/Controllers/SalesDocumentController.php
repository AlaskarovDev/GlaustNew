<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\InvoiceAdjustment;
use App\Models\SalesDocument;
use App\Support\Export\PdfExporter;
use App\Support\Invoices\DocumentDesign;
use App\Support\Invoices\DocumentSheet;
use App\Support\Invoices\LineOrder;
use App\Support\Invoices\SalesDocumentBuilder;
use App\Support\Invoices\SellerDebt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The buyer's documents (proforma, specification): generated from the calculation, then every
 * field and line stays editable; the PDF is always rendered from the current state and every
 * save is kept in the audit history.
 */
class SalesDocumentController extends Controller
{
    public function show(SalesDocument $document, SalesDocumentBuilder $builder): View
    {
        $document->load(['deal.saleContract', 'project', 'sourceInvoice', 'counterparty', 'editor']);
        $history = AuditLog::with('user')->where('auditable_type', 'sales_document')->where('auditable_id', $document->id)->latest('created_at')->limit(25)->get();
        $sibling = SalesDocument::where('source_invoice_id', $document->source_invoice_id)->where('id', '!=', $document->id)->current()
            ->when($document->sourceInvoice?->hidesProforma(), fn ($q) => $q->where('kind', '!=', 'proforma'))->first();

        if ($document->isPacking()) {
            $builder->ensurePackingTable($document);
            $proforma = SalesDocument::where('source_invoice_id', $document->source_invoice_id)->where('kind', 'proforma')->current()->first();

            return view('sales-documents.packing', ['doc' => $document, 'history' => $history, 'proforma' => $proforma,
                'aiRun' => \App\Models\PackingAiRun::where('sales_document_id', $document->id)->latest('id')->first(),
                'aiReady' => \App\Support\Packing\PackingAi::configured()]);
        }

        return view('sales-documents.show', [
            'doc' => $document,
            'history' => $history,
            'sibling' => $sibling,
            'stale' => $builder->isStale($document),
            'pay' => $pay = \App\Support\Invoices\InvoicePayments::for($document),
            'sheet' => DocumentSheet::available($document) ? DocumentSheet::advance($document, $pay, old('sheet')) + DocumentSheet::config($document, old('lines'), old('sheet')) : null,
        ]);
    }

    public function update(Request $request, SalesDocument $document, SalesDocumentBuilder $builder): RedirectResponse
    {
        $this->authorize('projects.update');
        if ($document->isPacking()) {
            return $this->updatePacking($request, $document);
        }
        $lines = array_values(array_filter((array) $request->input('lines', []), fn ($l) => is_array($l) && trim(implode('', array_map('strval', array_diff_key($l, ['was' => 1])))) !== ''));
        foreach ($lines as &$l) {
            $l['quantity'] = parse_number($l['quantity'] ?? null);
            $l['unit_price'] = parse_number($l['unit_price'] ?? null);
            $l['total'] = parse_number($l['total'] ?? null);
        }
        unset($l);
        $extras = array_values(array_filter((array) $request->input('extra_rows', []), fn ($x) => is_array($x) && (trim((string) ($x['label'] ?? '')) !== '' || trim((string) ($x['amount'] ?? '')) !== '')));
        $extras = array_map(fn ($x) => ['label' => trim((string) ($x['label'] ?? '')), 'amount' => parse_number($x['amount'] ?? null)], $extras);
        $request->merge(['lines' => $lines, 'extra_rows' => $extras, 'freight' => parse_number($request->input('freight')), 'insurance' => parse_number($request->input('insurance'))]);

        $data = $request->validate([
            'number' => ['required', 'string', 'max:64'],
            'doc_date' => ['required', 'date'],
            'contract_number' => ['nullable', 'string', 'max:64'],
            'contract_date' => ['nullable', 'string', 'max:32'],
            'heading' => ['nullable', 'string', 'max:120'],
            'seller_block' => ['nullable', 'string', 'max:2000'],
            'customer_block' => ['nullable', 'string', 'max:2000'],
            'payment_terms' => ['nullable', 'string', 'max:255'],
            'delivery_terms' => ['nullable', 'string', 'max:255'],
            'freight' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'insurance' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'extra_rows' => ['array', 'max:10'],
            'extra_rows.*.label' => ['required', 'string', 'max:60'],
            'extra_rows.*.amount' => ['nullable', 'numeric', 'between:-999999999999,999999999999'],
            'seller_signatory' => ['nullable', 'string', 'max:255'],
            'buyer_signatory' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'revision_reason' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.hs_code' => ['nullable', 'string', 'max:32'],
            'lines.*.uom' => ['nullable', 'string', 'max:16'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.total' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'lines.*.note' => ['nullable', 'string', 'max:'.\App\Support\Invoices\LineNoteGuesser::MAX],
            'lines.*.calc' => ['nullable', 'string', 'max:3000'],
            'lines.*.was' => ['nullable', 'integer', 'min:0'],
            'sheet' => ['nullable', 'string', 'max:1000'],
            'apply_others' => ['nullable', 'array'],
        ], ['lines.min' => __('Sənəddə ən azı bir sətir olmalıdır.')], [
            'number' => __('Nömrə'), 'doc_date' => __('Tarix'), 'lines.*.description' => __('Təsvir'), 'lines.*.quantity' => __('Miqdar'), 'lines.*.unit_price' => __('Qiymət'),
            'extra_rows.*.label' => __('Sətrin adı'), 'extra_rows.*.amount' => __('Məbləğ'),
        ]);
        $applyTo = $data['apply_others'] ?? [];
        unset($data['apply_others']);
        $data['extra_rows'] = array_map(fn ($x) => ['label' => $x['label'], 'amount' => round((float) $x['amount'], 2)], $data['extra_rows'] ?? []) ?: null;

        // the calculation table: a total typed by hand (or any, with the automatic calculation stopped) stands as it is
        $data['sheet'] = DocumentSheet::posted($document, $data['sheet'] ?? null);
        $calc = $data['sheet'] ? array_map(fn ($l) => DocumentSheet::postedCalc($l['calc'] ?? null), $data['lines']) : [];
        $typed = fn ($l, $i) => $calc && isset($l['total']) && (! $data['sheet']['auto'] || in_array('Q', $calc[$i]['t'], true));
        $order = array_values(array_unique(array_map('intval', array_filter(array_map(fn ($l) => $l['was'] ?? null, $data['lines']), fn ($w) => $w !== null && $w !== ''))));
        $data['lines'] = array_map(fn ($l, $i) => [
            'n' => $i + 1,
            'description' => trim($l['description']),
            'hs_code' => trim((string) ($l['hs_code'] ?? '')),
            'uom' => trim((string) ($l['uom'] ?? '')),
            'quantity' => (float) $l['quantity'],
            'unit_price' => (float) $l['unit_price'],
            'total' => round($typed($l, $i) ? (float) $l['total'] : round((float) $l['quantity'] * (float) $l['unit_price'], $data['sheet']['round']['Q'] ?? 2), 2),
        ] + (($note = trim((string) ($l['note'] ?? ''))) !== '' ? ['note' => $note] : []) + ($calc ? ['calc' => $calc[$i]] : []), $data['lines'], array_keys($data['lines']));
        $data['total'] = $builder->total($data['lines'], $data['freight'] ?? null, $data['insurance'] ?? null, $data['extra_rows']);
        $data['updated_by'] = $request->user()->id;

        // a change of the total is kept with its difference and this reason; on request the seller's invoice
        // is corrected by the same share (the commercial invoice was wrong because the seller's invoice was)
        $document->revisionReason = trim((string) ($data['revision_reason'] ?? '')) ?: ($document->kind === 'commercial' ? __('Commercial Invoice əl ilə düzəldildi') : null);
        unset($data['revision_reason']);
        // the purchase side corrected (quantity, purchase price): our debt to the seller follows it exactly, so not by the share
        // (only with the calculation table: without it the lines do not say at what price they were bought)
        $before = $data['sheet'] ? SellerDebt::goods($document) : null;
        $after = $data['sheet'] ? SellerDebt::goods((clone $document)->fill($data)) : null;
        $document->adjustSeller = $document->kind === 'commercial' && $request->boolean('adjust_seller') && ($before === null || $after === null || abs($after - $before) < 0.005);
        // the goods dragged into another order: on the other documents too, when the user said so
        $was = array_values($document->lines ?? []);
        [$sorted, $applied] = [[], []];
        $adjusted = DB::transaction(function () use ($request, $document, $data, $before, $after, $was, $order, $applyTo, &$sorted, &$applied) {
            $old = $document->only(['number', 'doc_date']);
            $document->update($data);
            $applied = self::applyToOthers($document, $old, $applyTo);
            if ($request->boolean('reorder_others') && $document->sourceInvoice) {
                $sorted = LineOrder::follow($document->sourceInvoice, $was, $order, $document);
            }

            return SellerDebt::follow($document, $before, $after);
        });

        return back()->with('success', $document->title().' '.$document->number.__(' yadda saxlanıldı. PDF son vəziyyətdən yaradılacaq.').($applied ? ' '.implode(' ', $applied) : '').($sorted ? ' '.__('Eyni sıra tətbiq olundu: ').implode(', ', $sorted).'.' : '').self::debtNote($adjusted));
    }

    /**
     * The Commercial Invoice's new number / date on the other documents of the same invoice the user ticked.
     *
     * @param  array{number: mixed, doc_date: mixed}  $old
     * @return list<string> what was changed where, for the message
     */
    private static function applyToOthers(SalesDocument $document, array $old, array $applyTo): array
    {
        if ($document->kind !== 'commercial' || ! $document->source_invoice_id) {
            return [];
        }
        $now = $document->only(['number', 'doc_date']);
        $said = [];
        foreach (['number' => __('Nömrə'), 'doc_date' => __('Tarix')] as $field => $label) {
            $ids = array_filter(is_array($applyTo[$field] ?? null) ? $applyTo[$field] : [], 'is_numeric');
            if (! $ids || $old[$field] == $now[$field]) {
                continue;
            }
            $docs = SalesDocument::where('source_invoice_id', $document->source_invoice_id)->whereKeyNot($document->id)->current()->whereIn('id', array_map('intval', $ids))->get();
            foreach ($docs as $d) {
                $d->update([$field => $now[$field], 'updated_by' => auth()->id()]);
            }
            if ($docs->isNotEmpty()) {
                $said[] = $label.' → '.($field === 'number' ? $now[$field] : azdate($now[$field])).': '.$docs->map(fn ($d) => $d->title())->implode(', ').'.';
            }
        }

        return $said;
    }

    /** Replace the lines with the current calculation — for the commercial invoice, with the specification (header fields are kept). */
    public function refresh(SalesDocument $document, SalesDocumentBuilder $builder): RedirectResponse
    {
        $this->authorize('projects.update');
        if ($document->kind !== 'commercial' && ! in_array($document->kind, SalesDocument::AUTO_KINDS, true)) {
            return back()->with('error', __('Bu sənəd hesablamadan yenilənmir.'));
        }
        try {
            if ($document->kind === 'commercial') {
                $document->revisionReason = __('Spesifikasiyadan yeniləndi');
                $adjusted = self::refreshed($document, fn () => $builder->refreshCommercial($document));

                return back()->with('success', __('Commercial Invoice spesifikasiyadan yeniləndi.').self::debtNote($adjusted));
            }
            $document->revisionReason = __('Fakturanın hesablamasından yeniləndi');
            $adjusted = self::refreshed($document, fn () => $builder->refreshLines($document));
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Sətirlər hesablamadan yeniləndi.').self::debtNote($adjusted));
    }

    /** The lines taken again: the debt to the seller follows their purchase amount too. */
    private static function refreshed(SalesDocument $document, \Closure $refresh): ?InvoiceAdjustment
    {
        return DB::transaction(function () use ($document, $refresh) {
            $before = $document->sheet ? SellerDebt::goods($document) : null;   // without a table of its own nothing was corrected on it
            $refresh();

            return SellerDebt::follow($document, $before, SellerDebt::goods($document));
        });
    }

    private static function debtNote(?InvoiceAdjustment $a): string
    {
        return $a ? ' '.__('Satıcıya borc da dəyişdi: :v1.', ['v1' => ($a->amount > 0 ? '+' : '−').money(abs((float) $a->amount), $a->currency)]) : '';
    }

    public function pdf(Request $request, SalesDocument $document, PdfExporter $pdf, SalesDocumentBuilder $builder): Response
    {
        [$view, $data, $landscape, $paper] = $this->pdfSource($document, $builder);

        return $pdf->render($view, $data, \App\Support\Mail\DocumentMailer::fileName($document), $landscape, $request->boolean('inline'), $paper);
    }

    /** What the document's PDF is made of: the company's own sheet or ours. @return array{0: string, 1: array, 2: bool, 3: string} */
    private function pdfSource(SalesDocument $document, SalesDocumentBuilder $builder): array
    {
        $document->load('deal');
        $builder->ensurePackingTable($document);
        $company = tenant();
        $logo = null;
        if ($company->logo_path && Storage::disk('local')->exists($company->logo_path)) {
            $mime = Storage::disk('local')->mimeType($company->logo_path);
            if (in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true)) {
                $logo = 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($company->logo_path));
            }
        }

        $wide = $document->hasTable() && count($document->packing_table['columns']) > 8;   // the manufacturer's many columns: landscape

        if ($own = DocumentDesign::view($company, $document->kind)) {   // the company's own sheet
            return [$own, ['doc' => $document, 'marks' => DocumentDesign::marks($company)], $wide && count($document->packing_table['columns']) > 10, DocumentDesign::paper($document->kind)];
        }

        return ['pdf.'.$document->kind, ['doc' => $document, 'logo' => $logo], $wide, 'a4'];
    }

    /**
     * «E-poçtla göndər»: the letter as the user left it, from their own connected mailbox, the document's PDF attached.
     * Without a connected mailbox nothing is sent; a server that refuses is said so, and the letter stays in the window.
     */
    public function email(Request $request, SalesDocument $document, PdfExporter $pdf, SalesDocumentBuilder $builder, \App\Support\Mail\DocumentMailer $mailer): RedirectResponse
    {
        $this->authorize('projects.update');
        $account = \App\Models\MailAccount::mine();
        if (! $account) {
            return back()->with('error', __('Sənədi e-poçtla göndərmək üçün əvvəlcə «Poçt qutusu» bölməsində e-poçtunuzu qoşun.'));
        }
        $list = fn ($v) => array_values(array_unique(array_filter(array_map(fn ($e) => mb_strtolower(trim($e)), preg_split('/[,;\s]+/', (string) $v)))));
        $request->merge(['to_list' => $list($request->input('to')), 'cc_list' => $list($request->input('cc'))]);
        $data = $request->validate([
            'to_list' => ['required', 'array', 'min:1', 'max:10'], 'to_list.*' => ['email:rfc'],
            'cc_list' => ['array', 'max:10'], 'cc_list.*' => ['email:rfc'],
            'subject' => ['required', 'string', 'max:250'],
            'body' => ['required', 'string', 'max:20000'],
        ], ['to_list.required' => __('Kimə göndərildiyini yazın.')], ['to_list' => __('Kimə'), 'to_list.*' => __('Kimə'), 'cc_list' => __('Surət'), 'cc_list.*' => __('Surət'), 'subject' => __('Mövzu'), 'body' => __('Məktubun mətni')]);

        [$view, $vars, $landscape, $paper] = $this->pdfSource($document, $builder);
        @set_time_limit(120);
        try {
            $mailer->send($account, $request->user(), $data['to_list'], $data['cc_list'] ?? [], trim($data['subject']), $data['body'],
                $pdf->bytes($view, $vars, $landscape, $paper), \App\Support\Mail\DocumentMailer::fileName($document));
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with('mail_doc', $document->id)->with('error', __('Məktub göndərilmədi: poçt serveri qəbul etmədi (:s). Poçt qutusunun ayarlarını yoxlayın — Gmail, Yandex, Mail.ru-da «tətbiq parolu» lazımdır.', ['s' => $account->smtp()['host']]));
        }
        SalesDocument::whereKey($document->id)->update(['emailed_at' => now(), 'emailed_to' => mb_substr(implode(', ', $data['to_list']), 0, 500)]);   // no revision: nothing in the document changed

        return back()->with('success', __(':d e-poçtla göndərildi: :to.', ['d' => $document->title().' '.$document->number, 'to' => implode(', ', $data['to_list'])]));
    }

    /**
     * «Proformaya çevir»: the Commercial Invoice as it stands becomes the seller invoice's next proforma (the proforma's
     * number with «v2», «v3» …) and the Commercial Invoice stays to be issued anew — its number, payments and history
     * remain where they are. The earlier proforma is kept as it was; the system follows the latest version.
     */
    public function toProforma(SalesDocument $document): RedirectResponse
    {
        $this->authorize('projects.update');
        if ($document->kind !== 'commercial' || ! $document->source_invoice_id) {
            return back()->with('error', __('Yalnız Commercial Invoice proformaya çevrilir.'));
        }
        $proforma = DB::transaction(function () use ($document) {
            $versions = SalesDocument::where('source_invoice_id', $document->source_invoice_id)->where('kind', 'proforma')->lockForUpdate()->get();
            $first = $versions->sortBy('version')->first();
            $version = (int) $versions->max('version') + 1;
            $base = trim((string) preg_replace('/\s+v\d+$/i', '', (string) ($first?->number ?? $document->number)));

            $copy = $document->replicate(['packing_table']);
            $copy->fill(['kind' => 'proforma', 'version' => $version, 'number' => mb_substr($base.' v'.$version, 0, 64),
                'created_by' => auth()->id(), 'updated_by' => auth()->id()]);
            $copy->save();
            if ($document->sourceInvoice?->hidesProforma()) {   // a proforma is needed now: show the proformas again
                $document->sourceInvoice->update(['needs_proforma' => true]);
            }

            return $copy;
        });

        return redirect()->route('sales-documents.show', $document)->with('success', __('Commercial Invoice :v1 proformaya çevrildi: Proforma Invoice :v2 yarandı. Commercial Invoice yenidən redaktə üçün qalır.', ['v1' => $document->number, 'v2' => $proforma->number]));
    }

    /** The document as an Excel sheet laid out like its PDF (the goods as numbers, the totals as formulas). */
    public function xlsx(SalesDocument $document, SalesDocumentBuilder $builder): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $document->load('deal');
        $builder->ensurePackingTable($document);
        $book = (new \App\Support\Invoices\DocumentXlsx)->build($document);
        $name = ['proforma' => 'Proforma ', 'specification' => 'Specification ', 'commercial' => 'Commercial Invoice ', 'packing' => 'Packing List '][$document->kind].Str::slug($document->number).'.xlsx';

        return new \Symfony\Component\HttpFoundation\StreamedResponse(function () use ($book) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'max-age=0, no-store',
        ]);
    }

    /** Packing list: the header and its table (our PL form, or the manufacturer's list brought in by the AI). */
    private function updatePacking(Request $request, SalesDocument $document): RedirectResponse
    {
        $data = $request->validate([
            'number' => ['required', 'string', 'max:64'], 'doc_date' => ['required', 'date'],
            'contract_number' => ['nullable', 'string', 'max:64'], 'contract_date' => ['nullable', 'string', 'max:32'],
            'heading' => ['nullable', 'string', 'max:120'], 'seller_block' => ['nullable', 'string', 'max:2000'],
            'customer_block' => ['nullable', 'string', 'max:2000'], 'notes' => ['nullable', 'string', 'max:2000'],
            'seller_signatory' => ['nullable', 'string', 'max:255'], 'table_json' => ['required', 'string', 'max:3000000'],
        ], [], ['number' => __('Nömrə'), 'doc_date' => __('Tarix'), 'table_json' => __('Cədvəl')]);
        $table = json_decode($data['table_json'], true);
        if (! is_array($table) || empty($table['columns'])) {
            return back()->withInput()->with('error', __('Cədvəl oxunmadı — səhifəni yeniləyib yenidən cəhd edin.'));
        }
        unset($data['table_json']);
        $data['packing_table'] = \App\Support\Packing\PackingTable::normalize($table + ['sources' => $document->packing_table['sources'] ?? []]);
        $data['updated_by'] = $request->user()->id;
        $document->update($data);

        return back()->with('success', 'Packing List '.$document->number.__(' yadda saxlanıldı. PDF son vəziyyətdən yaradılacaq.'));
    }

    public function destroy(SalesDocument $document): RedirectResponse
    {
        $this->authorize('projects.delete');
        $deal = $document->deal_id;
        $document->delete();

        return redirect()->route('deals.show', $deal)->with('success', $document->title().' '.$document->number.__(' silindi. Fakturadan yenidən yaratmaq olar.'));
    }
}
