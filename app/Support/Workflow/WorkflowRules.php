<?php

namespace App\Support\Workflow;

use App\Models\Deal;
use App\Support\DealObligations;

/**
 * The facts of a Trade the board reads from the system — each one completes a stage or ticks a checklist item, and
 * says where in the system the work is done (the link that opens when the item is clicked). Computed once per Trade
 * per request (facts()), never stored.
 */
class WorkflowRules
{
    /** key => label shown in the settings. */
    public const RULES = [
        'contracts' => 'Alış və satış müqavilələri seçilib',
        'purchase_contract' => 'Alış müqaviləsi seçilib',
        'sale_contract' => 'Satış müqaviləsi seçilib',
        'responsible' => 'Sifarişin məsulu təyin edilib',
        'seller_invoice' => 'Satıcının fakturası import olunub',
        'logistics' => 'Logistika xərci daxil edilib',
        'commission' => 'Komissiya tətbiq olunub',
        'rub' => 'Konvertasiya kursu tətbiq olunub',
        'calculation' => 'Hesablama tamamlanıb',
        'buyer_documents' => 'Alıcıya proforma və spesifikasiya hazırdır',
        'approval' => 'Faktura təsdiqlənib',
        'buyer_paid' => 'Alıcı tam ödəyib',
        'seller_paid' => 'Satıcıya tam ödənilib',
        'logistics_act' => 'Logistika fakturası daxil edilib',
        'delivered' => 'Mal təhvil verilib (akt tarixi)',
        'commercial' => 'Commercial Invoice hazırdır',
        'settled' => 'Bütün hesablaşmalar bağlanıb',
        'started' => 'Müqavilələr seçilib və satıcının fakturası import olunub',
        'priced' => 'Hesablama, alıcının sənədləri və təsdiq tamamdır',
        'paid' => 'Alıcı da, satıcı da tam ödənilib',
    ];

    /** @var array<int, array<string, bool>> */
    private static array $cache = [];

    /** @return array<string, bool> every rule's state for the Trade */
    public static function facts(Deal $deal): array
    {
        if (isset(self::$cache[$deal->id])) {
            return self::$cache[$deal->id];
        }
        $deal->loadMissing(['invoices', 'salesDocuments', 'logisticsActs']);
        $sellers = $deal->invoices->where('type', 'supplier')->where('status', '!=', 'cancelled');
        $calc = $sellers->reject->isManual();
        $ob = DealObligations::for($deal);
        $approvalOn = (bool) array_filter((array) tenant()?->setting('approval_flow', []), fn ($s) => ! empty($s['user_id']));
        $docs = $deal->salesDocuments;
        $proformaFor = $docs->where('kind', 'proforma')->pluck('source_invoice_id')->all();

        $f = [
            'purchase_contract' => (bool) $deal->purchase_contract_id,
            'sale_contract' => (bool) $deal->sale_contract_id,
            'responsible' => (bool) $deal->responsible_id,
            'seller_invoice' => $sellers->isNotEmpty(),
            'logistics' => $calc->isNotEmpty() && $calc->every->hasLogistics(),
            'commission' => $calc->isNotEmpty() && $calc->every->hasCommission(),
            'rub' => $calc->isNotEmpty() && $calc->every->hasRub(),
            'calculation' => $sellers->isNotEmpty() && $calc->every->rubReady() && $sellers->filter->isManual()->every(fn ($i) => $i->saleTotal() !== null),
            'buyer_documents' => $sellers->isNotEmpty() && $calc->every(fn ($i) => in_array($i->id, $proformaFor, true)),
            'approval' => $sellers->isNotEmpty() && (! $approvalOn || $calc->every(fn ($i) => $i->approval_status === 'approved')),
            'buyer_paid' => $ob['buyer']['billed'] !== [] && $ob['buyer']['due'] === [],
            'seller_paid' => $ob['seller']['invoiced'] !== [] && $ob['seller']['due'] === [],
            'logistics_act' => $deal->logisticsActs->isNotEmpty(),
            'delivered' => (bool) $ob['delivered'],
            'commercial' => $sellers->isNotEmpty() && ($calc->isEmpty() || $docs->contains('kind', 'commercial')),
            'settled' => (bool) $ob['delivered'] && $ob['payable'] === [] && $ob['receivable'] === [] && $ob['buyer']['billed'] !== [],
        ];
        $f['contracts'] = $f['purchase_contract'] && $f['sale_contract'];
        $f['started'] = $f['contracts'] && $f['seller_invoice'];
        $f['priced'] = $f['calculation'] && $f['buyer_documents'] && $f['approval'];
        $f['paid'] = $f['buyer_paid'] && $f['seller_paid'];
        if ($deal->status === 'completed') {   // a Trade closed by hand: every step is behind it
            $f = array_map(fn () => true, $f);
        }

        return self::$cache[$deal->id] = $f;
    }

    public static function holds(Deal $deal, ?string $rule): bool
    {
        return $rule !== null && (self::facts($deal)[$rule] ?? false);
    }

    /** Forget the cached facts (after something changed within the request). */
    public static function forget(?int $dealId = null): void
    {
        if ($dealId === null) {
            self::$cache = [];
        } else {
            unset(self::$cache[$dealId]);
        }
    }

    /** Where the work of a rule is done. */
    public static function url(Deal $deal, ?string $rule): ?string
    {
        if ($rule === null) {
            return null;
        }
        $firstCalc = fn () => $deal->invoices->where('type', 'supplier')->where('status', '!=', 'cancelled')->reject->isManual()->first();
        $tab = fn (string $t, string $hash = '') => route('deals.show', [$deal, 'tab' => $t]).$hash;

        return match ($rule) {
            'contracts', 'purchase_contract', 'sale_contract', 'responsible' => route('deals.edit', $deal),
            'seller_invoice', 'started' => $tab('invoices'),
            'logistics', 'commission', 'rub', 'calculation', 'approval', 'priced' => ($i = $firstCalc()) ? route('invoices.show', $i) : $tab('invoices'),
            'buyer_documents', 'commercial' => $tab('invoices'),
            'buyer_paid', 'seller_paid', 'paid' => $tab('income'),
            'logistics_act', 'delivered' => $tab('logistics'),
            'settled' => $tab('finance'),
            default => null,
        };
    }
}
