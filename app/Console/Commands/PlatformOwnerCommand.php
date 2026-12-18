<?php

namespace App\Console\Commands;

use App\Models\CompanyUser;
use App\Models\User;
use App\Services\AuthLogger;
use Illuminate\Console\Command;

/**
 * Makes an existing account a platform owner («Platforma idarəetməsi», «… kimi daxil ol»). The account is found by the start of
 * its name and must be the only active one like it. Dry run unless --force. The output lands in the deploy log: no e-mails.
 */
class PlatformOwnerCommand extends Command
{
    protected $signature = 'glaust:platform-owner {name : start of the user\'s name} {--force : actually do it}';

    protected $description = 'Mövcud istifadəçini platforma sahibi edir';

    public function handle(AuthLogger $log): int
    {
        $name = trim((string) $this->argument('name'));
        $found = mb_strlen($name) < 3 ? collect() : User::query()->where('is_active', true)->get()
            ->filter(fn (User $u) => str_starts_with(mb_strtolower($u->name), mb_strtolower($name)))->values();
        foreach ($found as $u) {
            $roles = CompanyUser::with('role')->where('user_id', $u->id)->get();
            $this->line("#{$u->id} · şirkət: {$roles->count()}, admin olduğu: ".$roles->filter(fn ($m) => $m->role?->is_admin)->count().' · sahib: '.($u->is_super_admin ? 'bəli' : 'xeyr'));
        }
        if ($found->count() !== 1) {
            $this->error('Bir istifadəçi tapılmalıdır, tapılan: '.$found->count());

            return self::FAILURE;
        }
        $user = $found->first();
        if ($user->is_super_admin) {
            $this->info('Artıq platforma sahibidir.');
        } elseif (! $this->option('force')) {
            $this->warn('Yoxlama rejimi — heç nə dəyişmədi. Etmək üçün --force.');
        } else {
            $user->forceFill(['is_super_admin' => true])->save();
            $log->impersonation($user, $user, 'owner_granted');
            $this->info('Platforma sahibi edildi.');
        }

        return self::SUCCESS;
    }
}
