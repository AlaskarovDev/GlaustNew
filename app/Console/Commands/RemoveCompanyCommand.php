<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Support\Packing\PackingAi;
use App\Support\Tenancy\CompanyGroup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Removes one company with everything it owns. Id and exact name are both required; dry run unless --force. The database is
 * copied first (storage/app/backups). Its users are kept: each moves into another company of theirs, a platform owner without
 * one keeps the platform area. The group (its root and its AI key) goes on without the company. All in one transaction, undone
 * if a single row of another company would disappear.
 */
class RemoveCompanyCommand extends Command
{
    protected $signature = 'glaust:company-remove {company : id} {name : its exact name} {--force : actually delete}';

    protected $description = 'Bir şirkəti bütün məlumatları ilə silir';

    public function handle(): int
    {
        $company = Company::find((int) $this->argument('company'));
        if (! $company || $company->name !== (string) $this->argument('name')) {
            $this->error('Bu nömrə və adla şirkət tapılmadı.');

            return self::FAILURE;
        }
        if (DB::getDriverName() !== 'sqlite') {
            $this->error('Yalnız SQLite bazası üçün yazılıb.');

            return self::FAILURE;
        }
        $id = $company->id;
        $tables = array_values(array_filter(array_map(fn ($t) => is_array($t) ? $t['name'] : $t, Schema::getTableListing(null, false)),
            fn ($t) => ! in_array($t, ['migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sqlite_sequence'], true)));
        $scoped = array_values(array_filter($tables, fn ($t) => ! in_array($t, ['companies', 'users'], true) && Schema::hasColumn($t, 'company_id')));

        $moves = [];
        $stuck = 0;
        foreach (DB::table('users')->where('company_id', $id)->get(['id', 'is_super_admin']) as $u) {
            $m = DB::table('company_user')->where('user_id', $u->id)->where('company_id', '!=', $id)->whereNotNull('role_id')->orderBy('company_id')->first();
            $moves[$u->id] = ['company_id' => $m?->company_id, 'role_id' => $m?->role_id, 'permission_overrides' => $m?->permission_overrides];
            $stuck += ! $m && ! $u->is_super_admin ? 1 : 0;
        }
        $rows = array_sum(array_map(fn ($t) => DB::table($t)->where('company_id', $id)->count(), $scoped));
        $this->line("#{$id} {$company->name}: {$rows} sətir · burada işləyən istifadəçi: ".count($moves)
            .' · başqa şirkətə keçir: '.count(array_filter($moves, fn ($m) => $m['company_id'])).' · yalnız platforma paneli qalır: '.(count(array_filter($moves, fn ($m) => ! $m['company_id'])) - $stuck));
        if ($stuck) {
            $this->error("{$stuck} istifadəçinin başqa şirkəti yoxdur — əvvəlcə onları başqa şirkətə əlavə edin.");

            return self::FAILURE;
        }
        // someone has to be able to run the rest
        $owner = DB::table('users')->join('company_user', 'company_user.user_id', '=', 'users.id')->where('users.is_super_admin', true)->where('users.is_active', true)
            ->where('company_user.company_id', '!=', $id)->exists();
        if (! $owner) {
            $this->error('Başqa şirkətdə platforma sahibi yoxdur — əvvəlcə glaust:platform-owner.');

            return self::FAILURE;
        }
        if (! $this->option('force')) {
            $this->warn('Yoxlama rejimi — heç nə silinmədi. Silmək üçün --force.');

            return self::SUCCESS;
        }

        Storage::disk('local')->makeDirectory('backups');
        $backup = Storage::disk('local')->path("backups/before-company-{$id}-".now()->format('Ymd-His').'.sqlite');
        DB::statement('VACUUM INTO ?', [$backup]);
        if (! is_file($backup) || filesize($backup) < 1000) {
            $this->error('Ehtiyat nüsxə alınmadı — heç nə silinmədi.');

            return self::FAILURE;
        }
        $this->info('Ehtiyat nüsxə: '.basename($backup).' ('.round(filesize($backup) / 1048576, 2).' MB)');

        $others = fn () => array_map(fn ($t) => DB::table($t)->where(fn ($q) => $q->where('company_id', '!=', $id)->orWhereNull('company_id'))->count(), array_combine($scoped, $scoped))
            + ['users' => DB::table('users')->count(), 'companies' => DB::table('companies')->where('id', '!=', $id)->count()];
        $before = $others();
        $broken = count(DB::select('PRAGMA foreign_key_check'));

        DB::statement('PRAGMA foreign_keys = OFF');
        try {
            DB::transaction(function () use ($company, $id, $tables, $scoped, $moves, $others, $before, $broken) {
                $this->leaveGroup($company);
                foreach ($moves as $user => $to) {
                    DB::table('users')->where('id', $user)->update($to);
                }
                foreach ($scoped as $t) {
                    DB::table($t)->where('company_id', $id)->delete();
                }
                DB::table('companies')->where('id', $id)->delete();
                // rows without a company column whose parent is gone go too; references that may be empty are emptied
                do {
                    $round = 0;
                    foreach ($tables as $t) {
                        foreach (DB::select("PRAGMA foreign_key_list(\"{$t}\")") as $fk) {
                            $q = DB::table($t)->whereNotNull($fk->from)->whereNotIn($fk->from, DB::table($fk->table)->select($fk->to ?? 'id'));
                            $round += strtoupper($fk->on_delete) === 'SET NULL' ? $q->update([$fk->from => null]) : $q->delete();
                        }
                    }
                } while ($round > 0);
                if ($others() !== $before) {
                    throw new RuntimeException('Başqa şirkətin sətirləri də silinəcəkdi — hamısı geri qaytarıldı.');
                }
                if (count(DB::select('PRAGMA foreign_key_check')) > $broken) {
                    throw new RuntimeException('Xarici açarlar uyğun gəlmir — hamısı geri qaytarıldı.');
                }
            });
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            DB::statement('PRAGMA foreign_keys = ON');
        }

        foreach (['attachments', 'imports', 'logos', 'mail', 'assistant'] as $dir) {
            Storage::disk('local')->deleteDirectory($dir.'/'.$id);
        }
        Cache::flush();
        $this->info('Şirkət silindi. Qalan şirkətlər: '.DB::table('companies')->count().', onların məlumatı dəyişməyib.');

        return self::SUCCESS;
    }

    /** The group's root passes to another of its companies; an AI key only this company holds goes to it as well. */
    private function leaveGroup(Company $company): void
    {
        $rest = CompanyGroup::of($company)->where('id', '!=', $company->id)->values();
        if ($rest->isEmpty()) {
            return;
        }
        $heir = $rest->first();
        if ((int) $company->group_id === $company->id) {
            DB::table('companies')->whereIn('id', $rest->pluck('id'))->update(['group_id' => $heir->id]);
        }
        if (PackingAi::readable($company) && ! $rest->contains(fn ($c) => PackingAi::readable($c) !== null)) {
            $heir->putSetting('ai.anthropic_key', $company->setting('ai.anthropic_key'));
            DB::table('companies')->where('id', $heir->id)->update(['settings' => json_encode($heir->settings, JSON_UNESCAPED_UNICODE)]);
        }
    }
}
