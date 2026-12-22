<?php

namespace App\Support\Invoices;

use App\Support\Contracts\ContractOnDocuments;
use App\Support\Packing\PackingTable;
use App\Models\Invoice;
use App\Models\SalesDocument;
use Illuminate\Support\Facades\DB;

/**
 * Generates the buyer's documents from a seller's invoice whose calculation is complete
 * (logistics + commission + RUB rate), the way the company's workbook does:
 *   PROFORMA: Item #, Description, Custom Code, QTY, UOM, Unit Price RUB (= P), Total (= P × E);
 *   SP:       the same lines in Russian units, then adjusted by hand when needed.
 *
 * Free-text blocks (seller, customer, terms, signatories) are carried over from the company's
 * previous document of the same kind — and for the customer, of the same buyer — so they are
 * typed once; the first time they come from the company and counterparty records.
 */
class SalesDocumentBuilder
{
    /** Units as printed on a Russian specification. */
    public const RU_UNITS = [
        'kg' => 'кг', 'kq' => 'кг', 'g' => 'г', 't' => 'т', 'ton' => 'т', 'tn' => 'т',
        'qm' => 'м2', 'm2' => 'м2', 'sqm' => 'м2', 'm²' => 'м2', 'm' => 'м', 'm3' => 'м3', 'cbm' => 'м3',
        'l' => 'л', 'lt' => 'л', 'pcs' => 'шт', 'pc' => 'шт', 'ədəd' => 'шт', 'set' => 'компл', 'roll' => 'рул',
    ];

    /**
     * Create the proforma, the specification, the commercial invoice and the packing list of $invoice if
     * its calculation is complete and they do not exist yet. Existing documents are never overwritten
     * (they may hold edits).
     *
     * @return list<SalesDocument> the documents created now
     */
    public function ensureFor(Invoice $invoice): array
    {
        if ($invoice->type !== 'supplier' || $invoice->isManual() || ! $invoice->rubReady()) {
            return [];
        }
        $created = [];
        DB::transaction(function () use ($invoice, &$created) {
            $existing = SalesDocument::where('source_invoice_id', $invoice->id)->pluck('kind')->all();
            foreach (SalesDocument::AUTO_KINDS as $kind) {
                if (! in_array($kind, $existing, true)) {
                    $created[] = $this->create($invoice, $kind);
                }
            }
            if (! in_array('commercial', $existing, true)) {
                $created[] = $this->issueCommercial($invoice);
            }
            if (! in_array('packing', $existing, true)) {
                $created[] = $this->createPacking($invoice);
            }
        });

        return $created;
    }

    /** Lines computed from the invoice now, in the shape stored on a document. */
    public function computedLines(Invoice $invoice, string $kind): array
    {
        $invoice->loadMissing('items');
        $invoice->items->each->setRelation('invoice', $invoice);

        return $invoice->items->map(function ($it) use ($kind) {
            $price = $it->unitPriceRubRounded();
            $qty = (float) $it->quantity;

            return [
                'n' => (int) $it->line_no,
                'description' => (string) $it->description,
                'hs_code' => (string) $it->hs_code,
                'uom' => $kind === 'specification' ? $this->ruUnit((string) $it->uom) : (string) $it->uom,
                'quantity' => $qty,
                'unit_price' => $price,
                'total' => $price === null ? 0.0 : round($it->totalRubRounded(), 2),   // P × E, or the total typed on the line
            ];
        })->values()->all();
    }

    /** Replace a document's lines with the current calculation (an explicit user action). */
    public function refreshLines(SalesDocument $doc): void
    {
        $invoice = $doc->sourceInvoice;
        if (! $invoice || ! $invoice->rubReady()) {
            throw new \RuntimeException(__('Mənbə fakturanın hesablaması tam deyil.'));
        }
        // the line under a good's name (specification) stays with the good of the same name
        $notes = collect($doc->lines ?? [])->filter(fn ($l) => trim((string) ($l['note'] ?? '')) !== '')
            ->mapWithKeys(fn ($l) => [mb_strtolower(trim((string) ($l['description'] ?? ''))) => $l['note']]);
        $lines = array_map(fn ($l) => $l + ($notes->has($k = mb_strtolower(trim($l['description']))) ? ['note' => $notes[$k]] : []), $this->computedLines($invoice, $doc->kind));
        $doc->update(['lines' => $lines, 'sheet' => null, 'total' => $this->total($lines, $doc->freight, $doc->insurance, $doc->extra_rows), 'updated_by' => auth()->id()]);
    }

    /**
     * True when the stored lines no longer match what the calculation gives now: quantities and prices, in any order
     * (the goods may be dragged on the document or on the seller's invoice).
     * The line number is not compared — the seller's may be 10, 20, … while the document's own page counts 1, 2, …
     */
    public function isStale(SalesDocument $doc): bool
    {
        $key = fn (array $lines) => collect($lines)->map(fn ($l) => [round((float) ($l['quantity'] ?? 0), 3), round((float) ($l['unit_price'] ?? 0), 4)])->sort()->values()->all();
        if ($doc->kind === 'commercial') {
            $base = $this->commercialLines($doc->source_invoice_id);

            return $base !== null && $key($base) !== $key($doc->lines ?? []);
        }
        if (! in_array($doc->kind, SalesDocument::AUTO_KINDS, true)) {
            return false;
        }
        $invoice = $doc->sourceInvoice;
        if (! $invoice || ! $invoice->rubReady()) {
            return false;
        }

        return $key($this->computedLines($invoice, $doc->kind)) !== $key($doc->lines ?? []);
    }

    /** The commercial invoice's lines as the specification (else the proforma) gives them now, in English units. */
    public function commercialLines(?int $invoiceId): ?array
    {
        $docs = SalesDocument::where('source_invoice_id', $invoiceId)->whereIn('kind', ['proforma', 'specification'])->current()->get()->keyBy('kind');
        $base = $docs->get('specification') ?? $docs->get('proforma');

        return $base ? array_map(fn ($l) => ['uom' => $this->enUnit((string) ($l['uom'] ?? ''))] + $l, $base->lines ?? []) : null;
    }

    /**
     * The commercial invoice (INVOICE sheet): created together with the proforma. Lines come from the
     * specification — the version adjusted by hand (units, quantities, prices) — in English units;
     * header blocks and terms from the proforma. Editable like the others; every change of its total
     * is kept with the difference.
     */
    public function issueCommercial(Invoice $invoice): SalesDocument
    {
        $existing = SalesDocument::where('source_invoice_id', $invoice->id)->where('kind', 'commercial')->first();
        if ($existing) {
            return $existing;
        }
        $docs = SalesDocument::where('source_invoice_id', $invoice->id)->current()->get()->keyBy('kind');
        $proforma = $docs->get('proforma');
        $base = $docs->get('specification') ?? $proforma;
        if (! $proforma || ! $base) {
            throw new \RuntimeException(__('Proforma faktura tapılmadı.'));
        }
        $lines = array_map(fn ($l) => ['uom' => $this->enUnit((string) ($l['uom'] ?? ''))] + $l, $base->lines);
        $date = today();
        $n = SalesDocument::withTrashed()->where('kind', 'commercial')->count() + 1;

        $commercial = SalesDocument::create([
            'deal_id' => $proforma->deal_id,
            'project_id' => $proforma->project_id,
            'source_invoice_id' => $invoice->id,
            'kind' => 'commercial',
            'number' => 'I'.$n.'/'.$date->format('dm'),
            'doc_date' => $date,
            'contract_number' => $proforma->contract_number,
            'contract_date' => $proforma->contract_date,
            'counterparty_id' => $proforma->counterparty_id,
            'currency' => $proforma->currency,
            'heading' => $proforma->heading,
            'seller_block' => $proforma->seller_block,
            'customer_block' => $proforma->customer_block,
            'payment_terms' => $proforma->payment_terms,
            'delivery_terms' => $proforma->delivery_terms,
            'freight' => $proforma->freight,
            'insurance' => $proforma->insurance,
            'extra_rows' => $proforma->extra_rows,
            'notes' => $proforma->notes,
            'seller_signatory' => $proforma->seller_signatory,
            'buyer_signatory' => $proforma->buyer_signatory,
            'lines' => $lines,
            'total' => $this->total($lines, $proforma->freight, $proforma->insurance, $proforma->extra_rows),
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);
        $this->syncPacking($commercial);

        return $commercial;
    }

    /**
     * Packing List (the PL sheet): header like the proforma, a row per product (No, Description, HS Code, QTY, UOM)
     * — Netto, Brutto and the pallets are filled in by hand, or the manufacturer's list is brought in by the AI.
     */
    public function createPacking(Invoice $invoice): SalesDocument
    {
        $proforma = SalesDocument::where('source_invoice_id', $invoice->id)->where('kind', 'proforma')->current()->firstOrFail();
        $commercial = SalesDocument::where('source_invoice_id', $invoice->id)->where('kind', 'commercial')->first();

        return SalesDocument::create([
            'deal_id' => $proforma->deal_id, 'project_id' => $proforma->project_id, 'source_invoice_id' => $invoice->id, 'kind' => 'packing',
            'number' => $commercial?->number ?? $proforma->number, 'doc_date' => $commercial?->doc_date ?? $proforma->doc_date,
            'contract_number' => $proforma->contract_number, 'contract_date' => $proforma->contract_date, 'counterparty_id' => $proforma->counterparty_id,
            'currency' => $proforma->currency, 'heading' => $proforma->heading, 'seller_block' => $proforma->seller_block, 'customer_block' => $proforma->customer_block,
            'seller_signatory' => $proforma->seller_signatory, 'buyer_signatory' => $proforma->buyer_signatory,
            'lines' => [], 'packing_table' => PackingTable::standard($this->packingSource($proforma)), 'total' => 0,
            'created_by' => auth()->id(), 'updated_by' => auth()->id(),
        ]);
    }

    /** A packing list without its table (made the old way, or taken back to the start): our form from its pallets or the proforma. */
    public function ensurePackingTable(SalesDocument $doc, bool $fresh = false): void
    {
        if (! $doc->isPacking() || ($doc->hasTable() && ! $fresh)) {
            return;
        }
        $proforma = SalesDocument::where('source_invoice_id', $doc->source_invoice_id)->where('kind', 'proforma')->current()->first();
        $lines = $proforma ? $this->packingSource($proforma) : [];
        $pallets = array_filter($doc->pallets(), fn ($p) => ! empty($p['items']));
        $table = ! $fresh && $pallets ? PackingTable::fromPallets($pallets, $lines) : PackingTable::standard($lines);
        $doc->forceFill(['packing_table' => $table])->saveQuietly();
    }

    /** The proforma's products (their units as on the PL sheet: m2, kg, pcs). */
    private function packingSource(SalesDocument $proforma): array
    {
        return array_values((array) ($proforma->lines ?? []));
    }

    /** The packing list refers to the commercial invoice once it exists (its number and date). */
    private function syncPacking(SalesDocument $commercial): void
    {
        SalesDocument::where('source_invoice_id', $commercial->source_invoice_id)->where('kind', 'packing')
            ->update(['number' => $commercial->number, 'doc_date' => $commercial->doc_date]);
    }

    /** The commercial invoice keeps its number; its lines, freight and insurance follow the specification / proforma again. */
    public function refreshCommercial(SalesDocument $commercial): void
    {
        $lines = $this->commercialLines($commercial->source_invoice_id);
        $proforma = SalesDocument::where('source_invoice_id', $commercial->source_invoice_id)->where('kind', 'proforma')->current()->first();
        if ($lines === null || ! $proforma) {
            throw new \RuntimeException(__('Proforma faktura tapılmadı.'));
        }
        $commercial->update([
            'lines' => $lines, 'sheet' => null, 'freight' => $proforma->freight, 'insurance' => $proforma->insurance, 'extra_rows' => $proforma->extra_rows,
            'total' => $this->total($lines, $proforma->freight, $proforma->insurance, $proforma->extra_rows), 'updated_by' => auth()->id(),
        ]);
    }

    /** Russian unit back to the English one used on the invoice (кг -> kg, м2 -> qm). */
    public function enUnit(string $uom): string
    {
        $map = ['кг' => 'kg', 'г' => 'g', 'т' => 't', 'м2' => 'qm', 'м²' => 'qm', 'м' => 'm', 'м3' => 'm3', 'л' => 'l', 'шт' => 'pcs', 'компл' => 'set', 'рул' => 'roll'];

        return $map[mb_strtolower(trim($uom))] ?? $uom;
    }

    public function ruUnit(string $uom): string
    {
        return self::RU_UNITS[mb_strtolower(trim($uom))] ?? $uom;
    }

    public function total(array $lines, $freight = null, $insurance = null, ?array $extras = null): float
    {
        return round(array_sum(array_map(fn ($l) => (float) ($l['total'] ?? 0), $lines)) + (float) $freight + (float) $insurance + array_sum(array_column($extras ?? [], 'amount')), 2);
    }

    private function create(Invoice $invoice, string $kind): SalesDocument
    {
        $invoice->loadMissing('deal.saleContract', 'deal.counterparty.contacts');
        $deal = $invoice->deal;
        $buyer = $deal->counterparty;
        $contract = $deal->saleContract;
        $company = tenant();
        $date = $invoice->fx_date ?? today();

        $previous = SalesDocument::where('kind', $kind)->latest('id')->first();
        $previousForBuyer = $buyer ? SalesDocument::where('kind', $kind)->where('counterparty_id', $buyer->id)->latest('id')->first() : null;
        $proforma = $kind === 'specification' ? SalesDocument::where('source_invoice_id', $invoice->id)->where('kind', 'proforma')->current()->first() : null;

        $lines = $this->computedLines($invoice, $kind);
        $ru = $kind === 'specification';

        // CUSTOMER: as typed on the last document under this contract, else as the contract writes it, else as on the last document, else from the CRM
        $typed = $previousForBuyer && ! ContractOnDocuments::fromCard($previousForBuyer->customer_block, $buyer) ? $previousForBuyer->customer_block : null;
        $customer = $typed && (blank($contract?->party_block) || $previousForBuyer->contract_number === $contract->number) ? $typed
            : ($contract?->party_block ?: ($buyer ? $this->counterpartyBlock($buyer) : null));

        return SalesDocument::create([
            'deal_id' => $deal->id,
            'project_id' => $deal->project_id,
            'source_invoice_id' => $invoice->id,
            'kind' => $kind,
            'number' => $proforma?->number ?? $this->nextNumber($date),
            'doc_date' => $date,
            'contract_number' => $contract?->number,
            'contract_date' => $contract?->contract_date?->format('d.m.Y'),
            'counterparty_id' => $buyer?->id,
            'currency' => $deal->saleCurrency(),
            'heading' => $company->setting('documents.heading') ?? $previous?->heading ?? mb_strtoupper($company->name),
            'seller_block' => $company->setting('documents.seller_block') ?? $previous?->seller_block ?? $this->companyBlock($company),
            'customer_block' => $customer,
            'payment_terms' => $company->setting('documents.payment_terms_'.($ru ? 'ru' : 'en')) ?? $previous?->payment_terms ?? ($ru ? '100% предоплата' : '100% advance payment'),
            'delivery_terms' => $company->setting('documents.delivery_terms_'.($ru ? 'ru' : 'en')) ?? $previous?->delivery_terms,
            'seller_signatory' => $company->director_name ? Signatories::line($kind, $company->director_name) : ($previous?->seller_signatory ?? Signatories::line($kind, null)),
            'buyer_signatory' => $buyer?->director_name ? Signatories::line($kind, $buyer->director_name) : ($previousForBuyer?->buyer_signatory ?? Signatories::line($kind, null)),
            'lines' => $lines,
            'total' => $this->total($lines),
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);
    }

    /** "P{n}/{ddmm}" like the company's P23/0804: n = proformas so far + 1. */
    private function nextNumber(\DateTimeInterface $date): string
    {
        $n = SalesDocument::withTrashed()->where('kind', 'proforma')->where('version', 1)->count() + 1;   // a later version keeps its proforma's number

        return 'P'.$n.'/'.$date->format('dm');
    }

    private function companyBlock($company): string
    {
        return implode("\n", array_filter([$company->name, $company->address, $company->phone, $company->email]));
    }

    private function counterpartyBlock($c): string
    {
        $contactEmail = $c->contacts?->first(fn ($p) => $p->email)?->email;

        return implode("\n", array_filter([
            $c->name,
            $c->address,
            implode(', ', array_filter([$c->city, $c->country])),
            $c->phone,
            $c->email,
            $contactEmail && $contactEmail !== $c->email ? $contactEmail : null,
        ]));
    }
}
