<?php

namespace App\Http\Controllers;

use App\Jobs\AnalyzeMail;
use App\Models\Deal;
use App\Models\DealWorkflow;
use App\Models\MailAccount;
use App\Models\MailMessage;
use App\Rules\TenantExists;
use App\Support\Mail\MailboxSync;
use App\Support\Mail\MailError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The user's own mailbox: connect it, read the letters with Claude's reading, the pop-ups of new ones. */
class MailboxController extends Controller
{
    public function index(Request $request): View
    {
        $account = MailAccount::mine();
        $q = trim((string) $request->query('q'));
        $filter = (string) $request->query('filter', 'all');
        $messages = $account ? MailMessage::with('deal:id,code,title')->where('user_id', $request->user()->id)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('subject', 'like', "%{$q}%")->orWhere('from_email', 'like', "%{$q}%")
                ->orWhere('from_name', 'like', "%{$q}%")->orWhere('body', 'like', "%{$q}%")))
            ->when($filter === 'unread', fn ($w) => $w->whereNull('read_at'))
            ->when($filter === 'deal', fn ($w) => $w->whereNotNull('deal_id'))
            ->when($filter === 'urgent', fn ($w) => $w->where('urgency', 'high'))
            ->when($filter !== 'noise', fn ($w) => $w->where(fn ($x) => $x->whereNull('category')->orWhere('category', '!=', 'newsletter')))
            ->when($filter === 'noise', fn ($w) => $w->where('category', 'newsletter'))
            ->orderByDesc('sent_at')->orderByDesc('id')->paginate(30)->withQueryString() : null;

        return view('mail.index', ['account' => $account, 'messages' => $messages, 'q' => $q, 'filter' => $filter,
            'unread' => $account ? MailMessage::where('user_id', $request->user()->id)->whereNull('read_at')->count() : 0]);
    }

    public function show(Request $request, MailMessage $message): View
    {
        $this->own($request, $message);
        if (! $message->read_at || ! $message->notified_at) {
            $message->forceFill(['read_at' => $message->read_at ?? now(), 'notified_at' => $message->notified_at ?? now()])->save();
        }
        $canDeals = $request->user()->can('projects.view');

        return view('mail.show', ['m' => $message->load('deal.project', 'counterparty'), 'canDeals' => $canDeals,
            'card' => $canDeals && $message->deal_id ? DealWorkflow::with('stage', 'assignee')->where('deal_id', $message->deal_id)->first() : null,
            'deals' => $canDeals ? Deal::latest('updated_at')->limit(300)->get(['id', 'code', 'title']) : collect()]);
    }

    public function attachment(Request $request, MailMessage $message, int $index): StreamedResponse
    {
        $this->own($request, $message);
        $f = ($message->attachments ?? [])[$index] ?? null;
        abort_unless($f && $f['path'] && Storage::disk('local')->exists($f['path']), 404);

        return Storage::disk('local')->download($f['path'], $f['name'], ['Content-Type' => 'application/octet-stream']);
    }

    /** The Trade the letter belongs to, set by hand (Claude's guess is not applied over it again). */
    public function deal(Request $request, MailMessage $message): RedirectResponse
    {
        $this->own($request, $message);
        abort_unless($request->user()->can('projects.view'), 403);
        $data = $request->validate(['deal_id' => ['nullable', 'integer', TenantExists::in('deals')]]);
        $message->forceFill(['deal_id' => $data['deal_id'] ?? null, 'deal_by_hand' => true])->save();

        return back()->with('success', __('Məktubun layihəsi yadda saxlanıldı.'));
    }

    public function analyze(Request $request, MailMessage $message): RedirectResponse
    {
        $this->own($request, $message);
        $message->forceFill(['status' => 'pending', 'error' => null])->save();
        AnalyzeMail::dispatch($message->id, $message->company_id);

        return back()->with('success', __('Məktub yenidən analizə göndərildi — bir dəqiqəyə hazır olacaq.'));
    }

    public function sync(Request $request, MailboxSync $sync): RedirectResponse
    {
        $account = MailAccount::mine();
        abort_unless($account, 404);
        @set_time_limit(90);
        try {
            $n = $sync->run($account, 10);
        } catch (MailError $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $n ? __(':n yeni məktub gəldi.', ['n' => $n]) : __('Yeni məktub yoxdur.'));
    }

    public function account(): View
    {
        return view('mail.account', ['account' => MailAccount::mine()]);
    }

    public function connect(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
            'password' => [MailAccount::mine() ? 'nullable' : 'required', 'string', 'max:500'],
            'host' => ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'encryption' => ['nullable', 'in:ssl,tls'],
            'username' => ['nullable', 'string', 'max:190'],
            'smtp_host' => ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'smtp_port' => ['nullable', 'integer', 'between:1,65535'],
            'smtp_encryption' => ['nullable', 'in:ssl,tls'],
        ], [], ['password' => __('Parol'), 'smtp_host' => __('SMTP server'), 'smtp_port' => __('SMTP port')]);
        $old = MailAccount::mine();
        $a = $old ?? new MailAccount(['user_id' => $request->user()->id]);
        $email = mb_strtolower(trim($data['email']));
        $changed = ! $old || $old->email !== $email;
        $a->fill(['email' => $email, 'username' => trim($data['username'] ?? '') ?: $email, 'port' => $data['port'] ?? 993,
            'encryption' => $data['encryption'] ?? 'ssl', 'folder' => 'INBOX', 'active' => true,
            // where documents are sent from: empty — found from the IMAP server
            'smtp_host' => filled($data['smtp_host'] ?? null) ? mb_strtolower($data['smtp_host']) : null, 'smtp_port' => $data['smtp_port'] ?? null, 'smtp_encryption' => $data['smtp_encryption'] ?? null]);
        if (filled($data['password'] ?? null)) {
            $a->password = $data['password'];
        }
        $hosts = filled($data['host'] ?? null) ? [mb_strtolower($data['host'])] : MailboxSync::guess($email);
        @set_time_limit(90);
        $error = null;
        foreach ($hosts as $h) {
            $a->host = $h;
            try {
                MailboxSync::check($a);
                $error = null;
                break;
            } catch (MailError $e) {
                $error = $e;
                if ($e->kind === 'auth') {
                    break;   // the server is right, the password is not
                }
            }
        }
        if ($error) {
            return back()->withInput($request->except('password'))->with('error', $error->getMessage().' '.$this->hint($email, $error->kind));
        }
        if ($changed && $old) {   // another mailbox: start over
            MailboxSync::disconnect($old);
            $a = new MailAccount($a->only(['user_id', 'email', 'username', 'port', 'encryption', 'folder', 'active', 'host', 'smtp_host', 'smtp_port', 'smtp_encryption']) + ['password' => $a->password]);
        }
        $a->forceFill(['last_error' => null, 'failures' => 0])->save();
        try {
            app(MailboxSync::class)->run($a, MailboxSync::FIRST);
        } catch (MailError) {
            // shown on the page; the schedule tries again
        }

        return redirect()->route('mail.index')->with('success', __('Poçt qutusu qoşuldu: yeni məktublar bir neçə dəqiqədən bir gələcək və AI onları oxuyacaq.'));
    }

    public function disconnect(): RedirectResponse
    {
        $a = MailAccount::mine();
        if ($a) {
            MailboxSync::disconnect($a);
        }

        return redirect()->route('mail.account')->with('success', __('Poçt qutusu ayrıldı, onun məktubları sistemdən silindi.'));
    }

    /** New letters not shown yet (the pop-ups). */
    public function popups(Request $request): JsonResponse
    {
        $user = $request->user();
        $canDeals = $user->can('projects.view');
        $list = MailMessage::with('deal:id,code,title')->where('user_id', $user->id)->whereNull('notified_at')
            ->whereIn('status', ['done', 'failed', 'skipped'])->where('created_at', '>=', now()->subDays(3))
            ->where(fn ($x) => $x->whereNull('category')->orWhere('category', '!=', 'newsletter'))
            ->latest('id')->limit(4)->get();
        $cards = $canDeals ? DealWorkflow::with('stage:id,name,color', 'assignee:id,name')->whereIn('deal_id', $list->pluck('deal_id')->filter())->get()->keyBy('deal_id') : collect();

        return response()->json(['ok' => true, 'items' => $list->map(fn (MailMessage $m) => [
            'id' => $m->id, 'from' => $m->sender(), 'email' => $m->from_email, 'subject' => $m->subject ?: __('(mövzusuz)'),
            'at' => $m->sent_at?->diffForHumans(), 'summary' => $m->summary() ?: Str::limit(preg_replace('/\s+/', ' ', (string) $m->body), 220),
            'sender' => $m->analysis['sender'] ?? '', 'status' => $canDeals ? ($m->analysis['status'] ?? '') : '', 'action' => $m->analysis['action'] ?? '',
            'urgent' => $m->urgency === 'high', 'category' => $m->category ? __(MailMessage::CATEGORIES[$m->category][0]) : null,
            'deal' => $canDeals && $m->deal ? ['code' => $m->deal->code, 'title' => $m->deal->title, 'url' => route('deals.show', $m->deal_id),
                'stage' => $cards->get($m->deal_id)?->stage ? __((string) $cards->get($m->deal_id)->stage->name) : null, 'assignee' => $cards->get($m->deal_id)?->assignee?->name] : null,
            'url' => route('mail.show', $m), 'files' => count($m->attachments ?? []),
        ])->values()]);
    }

    public function dismiss(Request $request, MailMessage $message): JsonResponse
    {
        $this->own($request, $message);
        $message->forceFill(['notified_at' => now()])->save();

        return response()->json(['ok' => true]);
    }

    public function dismissAll(Request $request): JsonResponse
    {
        MailMessage::where('user_id', $request->user()->id)->whereNull('notified_at')->update(['notified_at' => now()]);

        return response()->json(['ok' => true]);
    }

    private function own(Request $request, MailMessage $m): void
    {
        abort_unless($m->user_id === $request->user()->id, 404);
    }

    private function hint(string $email, string $kind): string
    {
        $domain = Str::after($email, '@');
        if ($kind !== 'auth') {
            return __('Server ünvanını «Ətraflı ayarlar»da yoxlayın (adətən mail.domen.az, port 993, SSL).');
        }

        return match (true) {
            in_array($domain, ['gmail.com', 'googlemail.com'], true) => __('Gmail üçün adi parol yox, «Tətbiq parolu» lazımdır: Google hesabı → Təhlükəsizlik → 2 addımlı doğrulama → Tətbiq parolları.'),
            in_array($domain, ['yandex.ru', 'yandex.com', 'ya.ru', 'yandex.az', 'mail.ru', 'bk.ru', 'list.ru', 'inbox.ru'], true) => __('Bu poçt üçün hesab ayarlarında «tətbiq parolu» yaradın və onu daxil edin.'),
            in_array($domain, ['outlook.com', 'hotmail.com', 'live.com'], true) => __('Outlook adi parolla IMAP-a icazə verməyə bilər: hesabda «tətbiq parolu» yaradın.'),
            default => __('Poçtun parolunu yoxlayın; iki addımlı doğrulama varsa, tətbiq parolu lazımdır.'),
        };
    }
}
