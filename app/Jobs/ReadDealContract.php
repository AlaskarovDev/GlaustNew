<?php

namespace App\Jobs;

use App\Models\Attachment;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\Deal;
use App\Models\User;
use App\Services\Cbar\CurrencyRates;
use App\Support\Contracts\ContractImport;
use App\Support\Contracts\ContractOnDocuments;
use App\Support\Contracts\ContractReader;
use App\Support\Invoices\PartyCheck;
use App\Support\Tenancy\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * A contract file added on a Trade: Claude reads it. On a side without a contract the one with that number is linked (or
 * made) and the file moves onto it; on a side with one the file is already there. Then the other side's empty CRM fields
 * are filled, and the buyer's documents take the contract's number, date and CUSTOMER text. When the file cannot be read
 * or does not fit the side it stays with the Trade, and the Trade's page says why (Cache, see status()). Runs once.
 */
class ReadDealContract implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    /** @param 'sale'|'purchase' $side */
    public function __construct(public int $dealId, public int $attachmentId, public string $side, public int $companyId, public int $userId) {}

    /** By side: ['state' => reading|failed|done, 'message' => …, 'file' => id, 'linked' => there was a contract already]. */
    public static function status(Deal $deal): array
    {
        $out = [];
        foreach (['purchase' => $deal->purchase_contract_id, 'sale' => $deal->sale_contract_id] as $side => $contract) {
            $s = Cache::get(self::key($deal->id, $side));
            // solved meanwhile: another contract was linked, or the file was removed
            if ($s && ! ($s['state'] === 'failed' && (($contract && ! $s['linked']) || ! Attachment::whereKey($s['file'])->exists()))) {
                $out[$side] = $s;
            }
        }

        return $out;
    }

    public static function start(Deal $deal, Attachment $file, string $side, int $userId): void
    {
        Cache::put(self::key($deal->id, $side), ['state' => 'reading', 'message' => '', 'file' => $file->id, 'linked' => $file->attachable_type === 'contract', 'at' => now()->toIso8601String()], now()->addMinutes(12));
        self::dispatchAfterResponse($deal->id, $file->id, $side, (int) $deal->company_id, $userId);
    }

    public function handle(Tenant $tenant, ContractReader $reader, CurrencyRates $rates): void
    {
        $company = Company::find($this->companyId);
        if (! $company) {
            return;
        }
        @set_time_limit(600);
        $tenant->runAs($company, function () use ($company, $reader, $rates) {
            $file = Attachment::whereIn('attachable_type', ['deal', 'contract'])->find($this->attachmentId);
            $key = self::key($this->dealId, $this->side);
            if (! $file) {   // deleted meanwhile
                Cache::forget($key);

                return;
            }
            try {
                $read = $reader->read(Storage::disk('local')->path($file->path), $file->original_name, $company);
                $message = DB::transaction(fn () => $this->link($read, $file, $rates));
                Cache::put($key, ['state' => 'done', 'message' => $message, 'file' => $file->id, 'linked' => true], now()->addHours(2));
            } catch (\Throwable $e) {
                if (! $e instanceof RuntimeException || $e instanceof \PDOException) {
                    Log::warning('deal-contract', ['deal' => $this->dealId, 'error' => $e->getMessage()]);
                    $e = new RuntimeException(__('Gözlənilməz xəta — yenidən cəhd edin.'));
                }
                Cache::put($key, ['state' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 400), 'file' => $file->id, 'linked' => $file->fresh()?->attachable_type === 'contract'], now()->addDays(3));
            }
        });
    }

    private function link(array $read, Attachment $file, CurrencyRates $rates): string
    {
        $sale = $this->side === 'sale';
        [$slot, $partyKey] = $sale ? ['sale_contract_id', 'counterparty_id'] : ['purchase_contract_id', 'supplier_id'];
        $deal = Deal::lockForUpdate()->find($this->dealId);
        $party = $deal ? Counterparty::find($deal->{$partyKey}) : null;
        if (! $deal || ! $party) {
            throw new RuntimeException(__('Sifarişdə bu tərəf seçilməyib.'));
        }
        $c = $read['contract'];
        $match = ContractImport::matchParty($read);
        if (! $match && $read['party']['name'] !== '' && PartyCheck::same($read['party']['name'], $party->name)) {
            $match = $party;
        }
        if ($match && $match->id !== $party->id) {
            throw new RuntimeException(__('Fayldakı müqavilə «:a» ilədir, sifarişdə isə «:b» seçilib.', ['a' => $match->name, 'b' => $party->name]));
        }
        if (! $match && $c['kind'] !== $this->side) {
            throw new RuntimeException($sale ? __('Fayl satış müqaviləsinə oxşamır — düzgün tərəfə yüklədiyinizi yoxlayın.') : __('Fayl alış müqaviləsinə oxşamır — düzgün tərəfə yüklədiyinizi yoxlayın.'));
        }
        $contract = $deal->{$slot} ? Contract::find($deal->{$slot}) : null;   // the side has its contract: the file belongs to it
        if (! $contract && ($c['number'] === '' || ! $c['contract_date'])) {
            throw new RuntimeException(__('Müqavilənin nömrəsi və ya tarixi oxunmadı.'));
        }

        $contract ??= Contract::withTrashed()->where('number', $c['number'])->first();
        if ($contract && ! $deal->{$slot} && ($contract->trashed() || $contract->counterparty_id !== $party->id || $contract->kind !== $this->side)) {
            throw new RuntimeException($contract->trashed() ? __(':n nömrəli müqavilə silinmişlər arasındadır.', ['n' => $c['number']])
                : __(':n nömrəli müqavilə sistemdə başqa kontragent və ya növ ilə var.', ['n' => $c['number']]));
        }
        if (! $contract) {
            $currency = $c['currency'] ?? ($sale ? $deal->saleCurrency() : $deal->currency);
            $rate = $rates->rate($currency, $c['contract_date']);   // no official rate: RateUnavailable, nothing is made
            $check = array_filter([
                __('AI fayldan oxuyub («:f») — yoxlayın.', ['f' => $file->original_name]),
                $read['our_side'] ? '' : __('Müqavilədə şirkətimizin adı tapılmadı.'),
                $match ? '' : __('Fayldakı qarşı tərəf: :p', ['p' => $read['party']['name'] ?: '—']),
                $read['check'], $c['notes'],
            ]);
            $parent = $read['amendment_to'] !== '' ? Contract::where('number', $read['amendment_to'])->where('counterparty_id', $party->id)->first() : null;
            $contract = Contract::create([
                'number' => $c['number'], 'contract_date' => $c['contract_date'], 'counterparty_id' => $party->id, 'kind' => $this->side,
                'subject' => $c['subject'], 'amount' => $c['amount'], 'currency' => $currency, 'cbar_rate' => $rate, 'rate_date' => $c['contract_date'],
                'amount_azn' => round($c['amount'] * $rate, 2), 'start_date' => $c['start_date'], 'end_date' => $c['end_date'], 'auto_renew' => $c['auto_renew'],
                'payment_terms' => $c['payment_terms'] ?: null, 'status' => $read['signed'] === 'both' ? 'signed' : 'draft', 'project_id' => $deal->project_id,
                'responsible_id' => $this->userId, 'parent_id' => $parent?->id, 'notes' => mb_substr(implode("\n", $check), 0, 5000),
            ]);
            foreach ($read['payments'] as $p) {
                $contract->payments()->create(['due_date' => $p['due_date'], 'amount' => $p['amount'], 'note' => $p['note'] ?: null]);
            }
        }
        $file->update(['attachable_type' => 'contract', 'attachable_id' => $contract->id, 'side' => null]);
        if (! $deal->{$slot}) {
            $deal->update([$slot => $contract->id]);
            $deal->invoices()->where('type', $sale ? 'customer' : 'supplier')->whereNull('contract_id')->update(['contract_id' => $contract->id]);
        }

        $done = [__('Müqavilə № :n oxundu.', ['n' => $contract->number])];
        if (! $match) {   // whose requisites these are is not sure: the CRM and the documents are left alone
            $done[] = __('Fayldakı qarşı tərəf («:a») CRM-dəki «:b» ilə uyğun gəlmir — CRM doldurulmadı, yoxlayın.', ['a' => $read['party']['name'] ?: '—', 'b' => $party->name]);

            return implode(' ', $done);
        }
        if (($read['party_block'] ?? '') !== '' && (blank($contract->party_block) || $contract->number === $c['number'])) {
            $contract->update(['party_block' => $read['party_block']]);
        }
        $filled = User::find($this->userId)?->can('crm.update') ? ContractImport::fillParty($party, $read['party']) : [];
        $done[] = $filled ? __('CRM-də «:p» üçün dolduruldu: :f.', ['p' => $party->name, 'f' => implode(', ', array_map(fn ($f) => __(ContractReader::LABELS[$f] ?? $f), $filled))])
            : __('CRM-də doldurulacaq boş sahə yox idi.');
        if ($sale && ($n = ContractOnDocuments::follow($deal->refresh()))) {
            $done[] = __('Müqavilə məlumatları :n sənədə yazıldı.', ['n' => $n]);
        }

        return implode(' ', $done);
    }

    private static function key(int $deal, string $side): string
    {
        return 'deal-contract:'.$deal.':'.$side;
    }
}
