<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Category;
use App\Models\FounderEntry;
use Illuminate\Support\Facades\DB;

/** A founder's entry and its movement on the account, kept together: saved, changed (moved to another account) or removed as one. */
class FounderService
{
    public function __construct(private BankLedger $ledger) {}

    /** @param array{entry_date: string, direction: string, founder: string, bank_account_id: int, amount: float, nature?: ?string, description?: ?string} $d */
    public function save(FounderEntry $entry, array $d): FounderEntry
    {
        return DB::transaction(function () use ($entry, $d) {
            $account = BankAccount::findOrFail($d['bank_account_id']);
            if ($entry->bank_transaction_id && ($tx = BankTransaction::find($entry->bank_transaction_id))) {
                $this->ledger->delete($tx);
            }
            $category = Category::firstOrCreate(['scope' => 'bank', 'name' => FounderEntry::CATEGORIES[$d['direction']]], ['color' => '#a16207']);
            $amount = round((float) $d['amount'], 2);
            $text = ($d['direction'] === 'in' ? 'Təsisçi qoyuluşu: ' : 'Təsisçiyə qaytarılma: ').$d['founder'].(! empty($d['description']) ? ' · '.$d['description'] : '');
            $tx = $this->ledger->record($account, ['direction' => $d['direction'], 'transaction_date' => $d['entry_date'], 'amount' => $amount,
                'purpose' => mb_substr($text, 0, 255), 'category_id' => $category->id, 'reference' => 'founder']);
            $entry->fill(['entry_date' => $d['entry_date'], 'direction' => $d['direction'], 'nature' => $d['nature'] ?? 'loan', 'founder' => trim($d['founder']), 'bank_account_id' => $account->id,
                'amount' => $amount, 'currency' => $account->currency, 'cbar_rate' => $tx->cbar_rate, 'amount_azn' => $tx->cbar_amount_azn,
                'description' => $d['description'] ?? null, 'bank_transaction_id' => $tx->id]);
            $entry->created_by ??= auth()->id();
            $entry->save();

            return $entry;
        });
    }

    public function delete(FounderEntry $entry): void
    {
        DB::transaction(function () use ($entry) {
            if ($entry->bank_transaction_id && ($tx = BankTransaction::find($entry->bank_transaction_id))) {
                $this->ledger->delete($tx);
            }
            $entry->delete();
        });
    }
}
