<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\Deal;

/**
 * The sale contract on a Trade's documents (proforma, specification, commercial invoice, packing list): its number and
 * date, and CUSTOMER as the contract writes it. Only what is empty or still the text made from the CRM card is replaced:
 * whatever was typed on a document by hand stays.
 */
class ContractOnDocuments
{
    /** @return int documents changed */
    public static function follow(Deal $deal): int
    {
        $contract = $deal->saleContract()->first();
        $buyer = $deal->counterparty()->first();
        if (! $contract || ! $buyer || $contract->counterparty_id !== $buyer->id) {
            return 0;
        }
        $n = 0;
        foreach ($deal->salesDocuments()->get() as $doc) {
            $new = [];
            if (blank($doc->contract_number)) {
                $new = ['contract_number' => $contract->number, 'contract_date' => $contract->contract_date?->format('d.m.Y')];
            } elseif ($doc->contract_number === $contract->number && blank($doc->contract_date)) {
                $new = ['contract_date' => $contract->contract_date?->format('d.m.Y')];
            }
            if (filled($contract->party_block) && $doc->customer_block !== $contract->party_block && self::fromCard($doc->customer_block, $buyer)) {
                $new['customer_block'] = $contract->party_block;
            }
            if ($new) {
                $doc->update($new);
                $n++;
            }
        }

        return $n;
    }

    /** Is the text empty or only what the CRM card gives (nothing of it typed by hand)? */
    public static function fromCard(?string $block, Counterparty $cp): bool
    {
        $card = mb_strtolower(implode("\n", array_filter([$cp->name, $cp->address, implode(', ', array_filter([$cp->city, $cp->country])), $cp->phone, $cp->email, ...$cp->contacts()->pluck('email')->all()])));
        foreach (preg_split('/\R/u', mb_strtolower((string) $block)) as $line) {
            if (($line = trim($line)) !== '' && ! str_contains($card, $line)) {
                return false;
            }
        }

        return true;
    }
}
