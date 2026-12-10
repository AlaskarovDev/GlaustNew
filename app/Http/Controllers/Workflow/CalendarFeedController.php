<?php

namespace App\Http\Controllers\Workflow;

use App\Http\Controllers\Controller;
use App\Models\DealWorkflow;
use App\Models\User;
use App\Models\WorkflowItem;
use App\Support\Tenancy\Tenant;
use Illuminate\Http\Response;

/**
 * The user's calendar as an iCalendar feed, for Google Calendar («URL ilə əlavə et»), Outlook, iPhone: the deadlines of
 * the steps they have, of the steps they are named for next, and of their checklist items — in every company of theirs.
 * Reached by the secret link alone (calendar apps send no session); a new link cancels the old.
 */
class CalendarFeedController extends Controller
{
    public function __invoke(string $token, Tenant $tenant): Response
    {
        $user = strlen($token) >= 40 ? User::where('calendar_token', $token)->where('is_active', true)->first() : null;
        abort_unless($user, 404);
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//TradeFlow//Layihe idareetmesi//AZ', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::esc('TradeFlow · '.$user->name), 'X-WR-TIMEZONE:Asia/Baku', 'REFRESH-INTERVAL;VALUE=DURATION:PT1H', 'X-PUBLISHED-TTL:PT1H'];
        $stamp = gmdate('Ymd\THis\Z');
        foreach ($user->companies()->get() as $company) {
            if (! $company->isUsable() || ! $user->canIn($company, 'projects.view')) {
                continue;
            }
            $tenant->runAs($company, function () use ($user, $company, $stamp, &$lines) {
                $cards = DealWorkflow::with(['deal', 'stage'])->whereNull('finished_at')
                    ->where(fn ($q) => $q->where('assignee_id', $user->id)->orWhere('next_assignee_id', $user->id))->get();
                foreach ($cards as $card) {
                    if (! $card->deal || ! $card->stage_due_at) {
                        continue;
                    }
                    $mine = $card->assignee_id === $user->id;
                    $due = $card->stage_due_at->copy()->timezone('Asia/Baku');
                    $url = route('workflow.index', ['open' => $company->id.'-'.$card->deal_id]);
                    array_push($lines, 'BEGIN:VEVENT', 'UID:wf-'.$card->id.'-'.$card->stage_id.'-'.$card->stage_entered_at->timestamp.'@tradeflow', 'DTSTAMP:'.$stamp,
                        'DTSTART;VALUE=DATE:'.$due->format('Ymd'), 'DTEND;VALUE=DATE:'.$due->copy()->addDay()->format('Ymd'),
                        'SUMMARY:'.self::esc(($mine ? '' : __('Növbəti: ')).$card->deal->code.' · '.$card->stage?->name),
                        'DESCRIPTION:'.self::esc($company->name.' · '.$card->deal->title.($card->isLate() ? ' · '.__('GECİKİR') : '')."\n".$url),
                        'URL:'.$url, 'BEGIN:VALARM', 'TRIGGER:-PT2H', 'ACTION:DISPLAY', 'DESCRIPTION:'.self::esc($card->deal->code), 'END:VALARM', 'END:VEVENT');
                }
                foreach (WorkflowItem::with('deal')->where('assignee_id', $user->id)->whereNull('done_at')->whereNotNull('due_date')->get() as $it) {
                    if (! $it->deal) {
                        continue;
                    }
                    $url = route('workflow.index', ['open' => $company->id.'-'.$it->deal_id]);
                    array_push($lines, 'BEGIN:VEVENT', 'UID:wfi-'.$it->id.'@tradeflow', 'DTSTAMP:'.$stamp,
                        'DTSTART;VALUE=DATE:'.$it->due_date->format('Ymd'), 'DTEND;VALUE=DATE:'.$it->due_date->copy()->addDay()->format('Ymd'),
                        'SUMMARY:'.self::esc($it->deal->code.' · '.$it->title), 'DESCRIPTION:'.self::esc($company->name."\n".$url), 'URL:'.$url, 'END:VEVENT');
                }
            });
        }
        $lines[] = 'END:VCALENDAR';
        $body = implode("\r\n", array_map([self::class, 'fold'], $lines))."\r\n";

        return response($body, 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'inline; filename="tradeflow.ics"',
            'Cache-Control' => 'private, max-age=900']);
    }

    private static function esc(string $s): string
    {
        return strtr($s, ['\\' => '\\\\', ';' => '\;', ',' => '\,', "\r" => '', "\n" => '\n']);
    }

    /** Lines over 75 octets are folded (RFC 5545), never inside a UTF-8 character. */
    private static function fold(string $line): string
    {
        $out = '';
        while (strlen($line) > 75) {
            $cut = 75;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $out .= substr($line, 0, $cut)."\r\n ";
            $line = substr($line, $cut);
        }

        return $out.$line;
    }
}
