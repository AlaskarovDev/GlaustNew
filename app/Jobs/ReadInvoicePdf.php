<?php

namespace App\Jobs;

use App\Models\Company;
use App\Support\Invoices\InvoiceBundle;
use App\Support\Invoices\InvoicePdfReader;
use App\Support\Tenancy\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Claude reads the seller's invoice PDFs of a pending import (started right after the upload's response). The import's
 * JSON carries the status the review page follows: reading → ready | failed. Runs once.
 */
class ReadInvoicePdf implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public string $token, public int $companyId) {}

    public function handle(Tenant $tenant, InvoicePdfReader $reader): void
    {
        $company = Company::find($this->companyId);
        if (! $company) {
            return;
        }
        @set_time_limit(600);
        $tenant->runAs($company, function () use ($reader) {
            $disk = Storage::disk('local');
            $meta = 'imports/'.$this->companyId.'/'.$this->token.'.json';
            $import = json_decode((string) $disk->get($meta), true);
            if (! is_array($import) || ($import['status'] ?? '') !== 'reading' || ! empty($import['started_at'])) {
                return;
            }
            $import['started_at'] = now()->toIso8601String();
            $disk->put($meta, json_encode($import, JSON_UNESCAPED_UNICODE));
            try {
                $files = InvoiceBundle::files($import, $this->token);
                $unread = array_filter($files, fn ($f) => empty($f['analysis']));
                [$read, $errors] = $reader->readMany(array_map(fn ($f) => ['path' => $disk->path('imports/'.$this->companyId.'/'.$f['stored']), 'name' => $f['name']], $unread));
                foreach ($read as $i => $analysis) {
                    $files[$i]['analysis'] = $analysis;
                }
                $import = ['files' => $files] + $import;   // what was read stays read: trying again takes only the rest
                if ($errors) {
                    throw new \RuntimeException(implode(' · ', count($files) > 1 ? array_map(fn ($i, $m) => $files[$i]['name'].': '.$m, array_keys($errors), $errors) : $errors));
                }
                $import = ['status' => 'ready', 'analysis' => InvoiceBundle::combine($files)] + $import;
            } catch (\Throwable $e) {
                if (! $e instanceof \RuntimeException) {
                    Log::warning('invoice-pdf', ['token' => $this->token, 'error' => $e->getMessage()]);
                }
                $import = ['status' => 'failed', 'error' => mb_substr($e instanceof \RuntimeException ? $e->getMessage() : __('Gözlənilməz xəta — yenidən cəhd edin.'), 0, 500)] + $import;
            }
            $disk->put($meta, json_encode($import, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        });
    }
}
