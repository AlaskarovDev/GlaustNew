<?php

namespace App\Support\Workflow;

/**
 * The stages a Trade goes through in this system, in order — from the contracts to the last settlement. Read from how
 * the Trades are worked: a seller's proforma is imported, calculated (logistics, commission, conversion), the buyer gets
 * its proforma and specification, the invoice is approved, the buyer pays, the seller is paid, the goods travel and are
 * handed over with the act, the commercial invoice closes it. Every company starts with these and may change them.
 */
class WorkflowDefaults
{
    /** [key, name, color, sla working days, rule, checklist [[title, required, rule]]] */
    public static function stages(): array
    {
        return [
            ['start', 'Başlanğıc', 'blue', 4, 'started', [
                ['Alış müqaviləsini seç', true, 'purchase_contract'],
                ['Satış müqaviləsini seç', true, 'sale_contract'],
                ['Sifarişə məsul təyin et', false, 'responsible'],
                ['Satıcının proformasını import et', true, 'seller_invoice'],
                ['Sətirləri, kodları və miqdarları satıcının sənədi ilə yoxla', false, null],
            ]],
            ['pricing', 'Qiymət və sənədlər', 'violet', 3, 'priced', [
                ['Logistika xərcini daxil et', true, 'logistics'],
                ['Komissiyanı tətbiq et', true, 'commission'],
                ['Konvertasiya kursunu tətbiq et', true, 'rub'],
                ['Proforma və spesifikasiyanı yarat', true, 'buyer_documents'],
                ['Fakturanı təsdiqlət', true, 'approval'],
                ['Sənədləri alıcıya göndər', false, null],
            ]],
            ['payments', 'Ödənişlər', 'saffron', 10, 'paid', [
                ['Alıcının ödənişini qəbul et və sifarişə bağla', true, 'buyer_paid'],
                ['Satıcıya ödənişi et və sifarişə bağla', true, 'seller_paid'],
            ]],
            ['delivery', 'Daşınma və bağlanış', 'teal', 21, 'settled', [
                ['Logistika şirkətinin fakturasını daxil et', true, 'logistics_act'],
                ['Təhvil aktının tarixini yaz', true, 'delivered'],
                ['Commercial Invoice hazırla', true, 'commercial'],
                ['Bütün hesablaşmaları bağla (alıcı, satıcı, logistika)', true, 'settled'],
            ]],
            ['done', 'Tamamlandı', 'green', null, null, []],
        ];
    }
}
