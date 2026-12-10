<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\PackingAiRun;
use App\Support\Packing\PackingAi;
use App\Support\Tenancy\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * The manufacturer's files to our packing list, on the queue (Claude takes minutes). Runs once: a second pick-up of the
 * same job (the queue's retry_after is shorter than the call) finds the run started and leaves it.
 */
class ConvertPackingList implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public int $runId, public int $companyId) {}

    public function handle(Tenant $tenant, PackingAi $ai): void
    {
        $company = Company::find($this->companyId);
        if (! $company) {
            return;
        }
        @set_time_limit(900);
        $tenant->runAs($company, function () use ($ai) {
            if (! PackingAiRun::whereKey($this->runId)->where('status', 'queued')->update(['status' => 'running', 'started_at' => now()])) {
                return;
            }
            $run = PackingAiRun::with('document')->findOrFail($this->runId);
            $doc = $run->document;
            try {
                $out = $ai->convert($run->files ?? [], $doc);
                $run->update(['previous' => $doc->packing_table, 'usage' => $out['usage']]);
                $doc->forceFill(['packing_table' => $out['table'], 'updated_by' => $run->user_id])->save();
                $run->update(['status' => 'done', 'finished_at' => now()]);
            } catch (\Throwable $e) {
                if (! $e instanceof \RuntimeException) {
                    Log::warning('packing-ai', ['run' => $run->id, 'error' => $e->getMessage()]);
                }
                $msg = $e instanceof \RuntimeException ? $e->getMessage() : __('Gözlənilməz xəta — yenidən cəhd edin.');
                $run->update(['status' => 'failed', 'error' => mb_substr($msg, 0, 1000), 'finished_at' => now()]);
            } finally {
                $dir = storage_path('app/packing-ai/'.$run->company_id.'/'.$run->id);
                if (is_dir($dir)) {   // the uploaded files are not kept
                    File::deleteDirectory($dir);
                }
            }
        });
    }

    public function failed(\Throwable $e): void
    {
        $company = Company::find($this->companyId);
        if ($company) {   // only one that never started: a started one finishes or is timed out by the status check
            app(Tenant::class)->runAs($company, fn () => PackingAiRun::whereKey($this->runId)->where('status', 'queued')
                ->update(['status' => 'failed', 'error' => __('Növbə işi alınmadı — yenidən cəhd edin.'), 'finished_at' => now()]));
        }
    }
}
