<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\MailMessage;
use App\Models\User;
use App\Support\Mail\MailAnalyzer;
use App\Support\Packing\PackingAi;
use App\Support\Tenancy\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/** Claude reads one letter (on the queue). Runs once: a second pick-up finds the letter taken and leaves it. */
class AnalyzeMail implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public int $messageId, public int $companyId) {}

    public function handle(Tenant $tenant, MailAnalyzer $ai): void
    {
        $company = Company::find($this->companyId);
        if (! $company) {
            return;
        }
        @set_time_limit(300);
        $tenant->runAs($company, function () use ($ai, $company) {
            if (! PackingAi::configured($company)) {   // no key: the letter still pops up, without the reading
                MailMessage::whereKey($this->messageId)->where('status', 'pending')->update(['status' => 'skipped', 'error' => __('Claude API açarı daxil edilməyib: Tənzimləmələr → AI.')]);

                return;
            }
            if (! MailMessage::whereKey($this->messageId)->whereIn('status', ['pending', 'failed', 'skipped'])->update(['status' => 'running'])) {
                return;
            }
            $msg = MailMessage::findOrFail($this->messageId);
            $user = User::find($msg->user_id);
            try {
                $out = $ai->analyze($msg, $user);
                $msg->forceFill([
                    'status' => 'done', 'analysis' => $out['analysis'], 'category' => $out['category'], 'urgency' => $out['urgency'],
                    'counterparty_id' => $out['counterparty_id'], 'error' => null, 'analyzed_at' => now(),
                ] + ($msg->deal_by_hand ? [] : ['deal_id' => $out['deal_id']]))->save();
            } catch (\Throwable $e) {
                if (! $e instanceof \RuntimeException) {
                    Log::warning('mail-ai', ['message' => $msg->id, 'error' => $e->getMessage()]);
                }
                $msg->forceFill(['status' => 'failed', 'error' => mb_substr($e instanceof \RuntimeException ? $e->getMessage() : __('Gözlənilməz xəta — yenidən cəhd edin.'), 0, 1000)])->save();
            }
        });
    }
}
