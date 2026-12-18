<?php

namespace App\Jobs;

use App\Models\Company;
use App\Support\Contracts\ContractImport;
use App\Support\Contracts\ContractReader;
use App\Support\Tenancy\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/** Claude reads an uploaded contract (started right after the upload's response); its page follows the import's state. Runs once. */
class ReadContractFile implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public string $token, public int $companyId, public int $userId) {}

    public function handle(Tenant $tenant, ContractReader $reader): void
    {
        $company = Company::find($this->companyId);
        if (! $company) {
            return;
        }
        @set_time_limit(600);
        $tenant->runAs($company, function () use ($reader, $company) {
            $import = ContractImport::find($this->token, $this->userId);
            if (! $import || $import->data['status'] !== 'reading' || ! empty($import->data['started_at'])) {
                return;
            }
            $import->data['started_at'] = now()->toIso8601String();
            $import->save();
            try {
                $import->data['analysis'] = $reader->read(Storage::disk('local')->path($import->path()), $import->data['name'], $company);
                $import->data['status'] = 'ready';
            } catch (\Throwable $e) {
                if (! $e instanceof \RuntimeException) {
                    Log::warning('contract-file', ['token' => $this->token, 'error' => $e->getMessage()]);
                }
                $import->data['status'] = 'failed';
                $import->data['error'] = mb_substr($e instanceof \RuntimeException ? $e->getMessage() : __('Gözlənilməz xəta — yenidən cəhd edin.'), 0, 500);
            }
            $import->save();
        });
    }
}
