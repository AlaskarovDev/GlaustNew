<?php

use App\Models\Company;
use App\Services\AuthLogger;
use App\Services\Cbar\CurrencyRates;
use App\Services\Cbar\RateUnavailable;
use App\Services\NotificationMailer;
use App\Services\ReminderService;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
 * Every job iterates companies and runs inside Tenant::runAs(), because tenant
 * models are fail-closed: outside a tenant context they return nothing.
 */
$eachCompany = function (callable $fn): array {
    $out = [];
    foreach (Company::whereIn('subscription_status', ['trial', 'active'])->get() as $company) {
        if (! $company->isUsable()) {
            continue;
        }
        $out[$company->name] = app(Tenant::class)->runAs($company, fn () => $fn($company));
    }

    return $out;
};

Artisan::command('glaust:reminders {--send-only}', function () use ($eachCompany) {
    $lock = Cache::lock('glaust:reminders', 600);
    if (! $lock->get()) {
        $this->warn('Another run is in progress.');

        return;
    }
    try {
        $result = $eachCompany(function (Company $c) {
            $created = $this->option('send-only') ? 0 : app(ReminderService::class)->generate($c);
            if (! $this->option('send-only')) {   // Layihə idarəetməsi: cards moved on by the system, stage deadlines
                $wf = app(\App\Support\Workflow\WorkflowService::class);
                $wf->sync($c, 240);
                $created += $wf->dueReminders();
            }
            $sent = app(NotificationMailer::class)->sendDueReminders($c);

            return "yaradıldı: {$created}, mail: {$sent}";
        });
        foreach ($result as $name => $line) {
            $this->line("{$name}: {$line}");
        }
    } finally {
        $lock->release();
    }
})->purpose('Generate reminders from business dates and email the due ones');

Artisan::command('glaust:mail-sync', function () use ($eachCompany) {
    // the users' mailboxes: new letters in, each handed to Claude on the queue
    $result = $eachCompany(function (Company $c) {
        $n = 0;
        foreach (\App\Models\MailAccount::where('active', true)->get() as $a) {
            if (! \App\Support\Mail\MailboxSync::due($a)) {
                continue;
            }
            try {
                $n += app(\App\Support\Mail\MailboxSync::class)->run($a);
            } catch (\App\Support\Mail\MailError) {
                // kept on the account (last_error), shown on the mailbox page
            }
        }

        return $n;
    });
    foreach ($result as $name => $n) {
        if ($n) {
            $this->line("{$name}: {$n}");
        }
    }
})->purpose("Fetch new letters from the users' connected mailboxes");

Artisan::command('glaust:digest {--force}', function () use ($eachCompany) {
    $lock = Cache::lock('glaust:digest', 900);
    if (! $lock->get()) {
        return;
    }
    try {
        foreach ($eachCompany(fn (Company $c) => app(NotificationMailer::class)->sendDigests($c, (bool) $this->option('force'))) as $name => $n) {
            $this->line("{$name}: {$n} xülasə");
        }
    } finally {
        $lock->release();
    }
})->purpose('Send the morning digest to every user who has not had it today');

Artisan::command('glaust:cbar-fetch {date?}', function (CurrencyRates $rates) {
    $date = $this->argument('date') ?? $rates->today()->format('Y-m-d');
    try {
        Cache::forget('cbar_rates_'.str_replace('-', '', $rates->normalize($date)->format('Y-m-d')));
        $list = $rates->ratesFor($date);
        $this->info(count($list)." valyuta yükləndi ({$date}). USD = ".($list['USD']['rate'] ?? '—'));
    } catch (RateUnavailable|\InvalidArgumentException $e) {
        $this->error($e->getMessage());

        return 1;
    }
})->purpose("Load today's (or the given date's) official CBAR rates");

Artisan::command('glaust:cbar-backfill {days=45}', function (CurrencyRates $rates) {
    $this->info($rates->backfill((int) $this->argument('days')).' gün yükləndi.');
})->purpose('Fill missing days of CBAR history');

// cbar.az may refuse the hosting: bulletins fetched from another machine come in as base64(gzip(json))
// {"Y-m-d": {"bulletin": "Y-m-d", "rates": {"USD": {"rate": 1.7, "nominal": 1, "value": 1.7, "name": "…"}, …}}, …}
Artisan::command('glaust:cbar-store {payload}', function (CurrencyRates $rates) {
    $json = @gzdecode((string) base64_decode((string) $this->argument('payload'), true));
    $days = $json === false ? null : json_decode($json, true);
    if (! is_array($days)) {
        $this->error('Məlumat oxunmadı.');

        return 1;
    }
    $n = 0;
    foreach ($days as $date => $b) {
        $list = array_filter((array) ($b['rates'] ?? []), fn ($r, $code) => preg_match('/^[A-Z]{3}$/', (string) $code) && is_numeric($r['rate'] ?? null) && $r['rate'] > 0, ARRAY_FILTER_USE_BOTH);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date) || ! $list) {
            continue;
        }
        $rates->storeBulletin($date, $b['bulletin'] ?? null, array_map(fn ($r) => ['rate' => (float) $r['rate'], 'nominal' => (float) ($r['nominal'] ?? 1),
            'value' => (float) ($r['value'] ?? $r['rate']), 'name' => (string) ($r['name'] ?? '')], $list));
        $n++;
    }
    $this->info("{$n} gün yazıldı.");
})->purpose('Store CBAR bulletins fetched from another machine');

Artisan::command('glaust:sweep-sessions', function (AuthLogger $log) {
    $this->info($log->sweepExpiredSessions().' sessiya bitmiş kimi qeyd edildi.');
})->purpose('Log session_expired for sessions that ended without a logout');

/* ---------- schedule (Asia/Baku) ---------- */

// A real cron marks itself, so the web-request fallback stays off (see RunScheduleFromWeb).
Schedule::call(function () {
    if (PHP_SAPI === 'cli') {
        Cache::forever('schedule:cron-seen', now()->getTimestamp());
    }
})->name('cron-heartbeat')->everyMinute();

Schedule::command('glaust:reminders')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('glaust:mail-sync')->everyTwoMinutes()->withoutOverlapping(10);
Schedule::command('glaust:digest')->everyTenMinutes()->between('07:00', '12:00')->withoutOverlapping(15);
Schedule::command('glaust:cbar-fetch')->hourlyAt(7)->between('08:00', '23:00');
Schedule::command('glaust:cbar-backfill 45')->dailyAt('03:20');
Schedule::command('glaust:sweep-sessions')->everyFifteenMinutes();
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(5);
Schedule::command('model:prune')->daily();
