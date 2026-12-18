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
use App\Support\Contracts\ContractReader;
use App\Support\Tenancy\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * A contract file uploaded on a Trade whose side has no contract: Claude reads it, the contract with that number is linked
 * (or made) and the file moves onto it. Until then — and when it cannot be read or does not fit the side — the file stays
 * among the Trade's own files, and the Trade's page says why (Cache, see status()). Runs once.
 */
class ReadDealContract implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    /** @param 'sale'|'purchase' $side */
    public function __construct(public int $dealId, public int $attachmentId, public string $side, public int $companyId, public int $userId) {}

    /** Sale and purchase side of a Trade: ['state' => reading|failed, 'message' => …] or null. */
    public static function status(Deal $deal): array
    {
        return array_filter([
            'sale' => $deal->sale_contract_id ? null : Cache::get(self::key($deal->id, 'sale')),
            'purchase' => $deal->purchase_contract_id ? null : Cache::get(self::key($deal->id, 'purchase')),
        ]);
    }

    public static function start(Deal $deal, Attachment $file, string $side, int $userId): void
    {
        Cache::put(self::key($deal->id, $side), ['state' => 'reading', 'message' => '', 'at' => now()->toIso8601String()], now()->addMinutes(12));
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
            $file = Attachment::where('attachable_type', 'deal')->where('attachable_id', $this->dealId)->find($this->attachmentId);
            $key = self::key($this->dealId, $this->side);
            if (! $file) {   // deleted meanwhile
                Cache::forget($key);

                return;
            }
            try {
                $read = $reader->read(Storage::disk('local')->path($file->path), $file->original_name, $company);
                DB::transaction(fn () => $this->link($read, $file, $rates));
                Cache::forget($key);
            } catch (\Throwable $e) {
                if (! $e instanceof RuntimeException || $e instanceof \PDOException) {
                    Log::warning('deal-contract', ['deal' => $this->dealId, 'error' => $e->getMessage()]);
                    $e = new RuntimeException(__('Gözlənilməz xəta — yenidən cəhd edin.'));
                }
                Cache::put($key, ['state' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 400)], now()->addDays(3));
            }
        });
    }

    private function link(array $read, Attachment $file, CurrencyRates $rates): void
    {
        $sale = $this->side === 'sale';
        [$slot, $partyKey] = $sale ? ['sale_contract_id', 'counterparty_id'] : ['purchase_contract_id', 'supplier_id'];
        $deal = Deal::lockForUpdate()->find($this->dealId);
        $party = $deal ? Counterparty::find($deal->{$partyKey}) : null;
        if (! $deal || ! $party) {
            throw new RuntimeException(__('Sifarişdə bu tərəf seçilməyib.'));
        }
        if ($deal->{$slot}) {   // a contract was linked meanwhile: the file belongs to it
            $file->update(['attachable_type' => 'contract', 'attachable_id' => $deal->{$slot}]);

            return;
        }
        $c = $read['contract'];
        $match = ContractImport::matchParty($read);
        if ($match && $match->id !== $party->id) {
            throw new RuntimeException(__('Fayldakı müqavilə «:a» ilədir, sifarişdə isə «:b» seçilib.', ['a' => $match->name, 'b' => $party->name]));
        }
        if (! $match && $c['kind'] !== $this->side) {
            throw new RuntimeException($sale ? __('Fayl satış müqaviləsinə oxşamır — düzgün tərəfə yüklədiyinizi yoxlayın.') : __('Fayl alış müqaviləsinə oxşamır — düzgün tərəfə yüklədiyinizi yoxlayın.'));
        }
        if ($c['number'] === '' || ! $c['contract_date']) {
            throw new RuntimeException(__('Müqavilənin nömrəsi və ya tarixi oxunmadı.'));
        }

        $contract = Contract::withTrashed()->where('number', $c['number'])->first();
        if ($contract && ($contract->trashed() || $contract->counterparty_id !== $party->id || $contract->kind !== $this->side)) {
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
        if ($match && User::find($this->userId)?->can('crm.update')) {
            ContractImport::fillParty($match, $read['party']);
        }
        $file->update(['attachable_type' => 'contract', 'attachable_id' => $contract->id]);
        $deal->update([$slot => $contract->id]);
        $deal->invoices()->where('type', $sale ? 'customer' : 'supplier')->whereNull('contract_id')->update(['contract_id' => $contract->id]);
    }

    private static function key(int $deal, string $side): string
    {
        return 'deal-contract:'.$deal.':'.$side;
    }
}
