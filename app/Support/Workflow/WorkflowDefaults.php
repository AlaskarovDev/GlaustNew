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
            ['contracts', 'Müqavilələr', 'slate', 3, 'contracts', [
                ['Alış müqaviləsini seç', true, 'purchase_contract'],
                ['Satış müqaviləsini seç', true, 'sale_contract'],
                ['Trade-ə məsul təyin et', false, 'responsible'],
            ]],
            ['seller_invoice', 'Satıcı fakturası', 'blue', 3, 'seller_invoice', [
                ['Satıcının proformasını import et', true, 'seller_invoice'],
                ['Sətirləri, kodları və miqdarları satıcının sənədi ilə yoxla', false, null],
            ]],
            ['calculation', 'Hesablama', 'violet', 2, 'calculation', [
                ['Logistika xərcini daxil et', true, 'logistics'],
                ['Komissiyanı tətbiq et', true, 'commission'],
                ['Konvertasiya kursunu tətbiq et', true, 'rub'],
            ]],
            ['buyer_documents', 'Alıcıya sənədlər', 'teal', 1, 'buyer_documents', [
                ['Proforma və spesifikasiyanı yarat', true, 'buyer_documents'],
                ['Sənədləri alıcıya göndər', false, null],
            ]],
            ['approval', 'Təsdiq', 'amber', 2, 'approval', [
                ['Fakturanı təsdiqə göndər və təsdiqlət', true, 'approval'],
            ]],
            ['buyer_payment', 'Alıcının ödənişi', 'saffron', 10, 'buyer_paid', [
                ['Alıcının ödənişini qəbul et və Trade-ə bağla', true, 'buyer_paid'],
            ]],
            ['seller_payment', 'Satıcıya ödəniş', 'rose', 3, 'seller_paid', [
                ['Satıcıya ödənişi et və Trade-ə bağla', true, 'seller_paid'],
            ]],
            ['logistics', 'Daşınma', 'blue', 21, 'delivered', [
                ['Logistika şirkətinin fakturasını daxil et', true, 'logistics_act'],
                ['Təhvil aktının tarixini yaz', true, 'delivered'],
            ]],
            ['closing', 'Bağlanış', 'violet', 5, 'settled', [
                ['Commercial Invoice hazırla', true, 'commercial'],
                ['Bütün hesablaşmaları bağla (alıcı, satıcı, logistika)', true, 'settled'],
            ]],
            ['done', 'Tamamlandı', 'green', null, null, []],
        ];
    }
}
