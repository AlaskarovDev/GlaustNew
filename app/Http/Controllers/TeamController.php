<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Reports\TeamReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Komanda göstəriciləri: who did what, on which projects, in a period (the last N days or chosen dates), one member or all. */
class TeamController extends Controller
{
    /** The quick periods, in days (today included). */
    public const PRESETS = [2, 5, 7, 30];

    public function index(Request $request, TeamReport $report): View
    {
        $data = $request->validate([
            'user' => ['nullable', 'integer'],
            'days' => ['nullable', 'integer', 'in:'.implode(',', self::PRESETS)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $members = User::forTenant()->orderBy('name')->get(['id', 'name', 'email', 'is_active']);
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

        return view('team.index', [
            'r' => $report->build($from, $to, $userId), 'members' => $members, 'userId' => $userId, 'days' => $days,
        ]);
    }
}
