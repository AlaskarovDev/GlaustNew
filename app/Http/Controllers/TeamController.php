<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Tenancy\Tenant;
use App\Support\Reports\TeamReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Komanda göstəriciləri: who did what, on which projects, in a period (the last N days or chosen dates), one member or all —
 * in the company the user is in, another of theirs, or all of them at once (those where the user may see the reports).
 */
class TeamController extends Controller
{
    /** The quick periods, in days (today included). */
    public const PRESETS = [2, 5, 7, 30];

    public function index(Request $request, TeamReport $report): View
    {
        $data = $request->validate([
            'user' => ['nullable', 'integer'],
            'company' => ['nullable', 'string', 'max:12'],
            'days' => ['nullable', 'integer', 'in:'.implode(',', self::PRESETS)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        // the companies: the user's own (usable) where the reports may be seen; the one they are in first
        $me = $request->user();
        $here = tenant();
        $companies = $me->companies()->get()->filter(fn ($c) => $c->isUsable() && $me->canIn($c, 'reports.view'))
            ->reject(fn ($c) => $c->id === $here->id)->sortBy('name')->prepend($here)->values();   // the company the user is in comes first, always
        $choice = $data['company'] ?? null;
        $chosen = match (true) {
            $choice === 'all' && $companies->count() > 1 => $companies,
            $choice !== null && $companies->contains('id', (int) $choice) => $companies->where('id', (int) $choice)->values(),
            default => collect([$here]),
        };
        $company = $chosen->count() > 1 ? 'all' : ($chosen->first()->id === $here->id ? null : $chosen->first()->id);

        $tenant = app(Tenant::class);
        $members = $chosen->flatMap(fn ($c) => $tenant->runAs($c, fn () => User::forTenant()->orderBy('name')->get(['id', 'name', 'email', 'is_active'])))
            ->unique('id')->sortBy('name')->values();
        $userId = isset($data['user']) && $members->contains('id', (int) $data['user']) ? (int) $data['user'] : null;

        // chosen dates win over a preset; none — the last 7 days
        $days = null;
        if (! empty($data['from']) || ! empty($data['to'])) {
            $from = \Carbon\Carbon::parse($data['from'] ?? $data['to'])->toDateString();
            $to = \Carbon\Carbon::parse($data['to'] ?? today())->toDateString();
            [$from, $to] = $from <= $to ? [$from, $to] : [$to, $from];
            $from = max($from, \Carbon\Carbon::parse($to)->subYear()->toDateString());   // a year at most
        } else {
            $days = (int) ($data['days'] ?? 7);
            $from = today()->subDays($days - 1)->toDateString();
            $to = today()->toDateString();
        }

        // each company in its own tenant; a member is looked at only where they are a member
        $parts = [];
        foreach ($chosen as $c) {
            $part = $tenant->runAs($c, fn () => ! $userId || User::forTenant()->whereKey($userId)->exists() ? $report->build($from, $to, $userId) : null);
            if ($part) {
                $parts[] = $part;
            }
        }

        return view('team.index', [
            'r' => TeamReport::merge($parts, $here->id, (bool) $userId), 'members' => $members, 'userId' => $userId, 'days' => $days,
            'companies' => $companies, 'company' => $company, 'chosen' => $chosen,
        ]);
    }
}
