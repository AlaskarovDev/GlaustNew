<?php

namespace App\Http\Controllers;

use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\SupportTicket;
use App\Support\Ai\Assistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The AI assistant's chat (AJAX, 200 {ok, …}) and the tickets it opened. */
class AssistantController extends Controller
{
    public const EXT = 'png,jpg,jpeg,webp,gif,pdf,txt,csv';

    /** The user's last conversations, or one of them with its messages. */
    public function conversations(Request $request): JsonResponse
    {
        $list = AssistantConversation::where('user_id', $request->user()->id)->latest('updated_at')->limit(30)->get(['id', 'title', 'updated_at']);

        return response()->json(['ok' => true, 'ready' => Assistant::configured(),
            'conversations' => $list->map(fn ($c) => ['id' => $c->id, 'title' => $c->title ?: '—', 'at' => azdate($c->updated_at, true)])]);
    }

    public function show(Request $request, AssistantConversation $conversation): JsonResponse
    {
        abort_unless($conversation->user_id === $request->user()->id, 404);
        $msgs = AssistantMessage::where('conversation_id', $conversation->id)->orderBy('id')->get()
            ->reject->isToolTurn()->filter(fn ($m) => $m->text() !== '' || $m->files())->values();

        return response()->json(['ok' => true, 'id' => $conversation->id, 'messages' => $msgs->map(fn ($m) => $this->present($m))]);
    }

    /** Deletes one of the user's conversations with its files (a ticket made from it stays, it holds its own text). */
    public function destroy(Request $request, AssistantConversation $conversation): JsonResponse
    {
        abort_unless($conversation->user_id === $request->user()->id, 404);
        $this->forget($conversation);

        return response()->json(['ok' => true]);
    }

    /** Clears all of the user's conversations. */
    public function destroyAll(Request $request): JsonResponse
    {
        AssistantConversation::where('user_id', $request->user()->id)->get()->each(fn ($c) => $this->forget($c));

        return response()->json(['ok' => true]);
    }

    private function forget(AssistantConversation $c): void
    {
        Storage::disk('local')->deleteDirectory('assistant/'.$c->company_id.'/'.$c->id);
        AssistantMessage::where('conversation_id', $c->id)->delete();
        $c->delete();
    }

    public function send(Request $request, Assistant $assistant): JsonResponse
    {
        $v = validator($request->all(), [
            'conversation' => ['nullable', 'integer'],
            'text' => ['nullable', 'string', 'max:8000'],
            'files' => ['nullable', 'array', 'max:5'],
            'files.*' => ['file', 'max:10240', 'extensions:'.self::EXT],
            'page' => ['nullable', 'string', 'max:500'],
            'voice' => ['nullable', 'boolean'],
            'title' => ['nullable', 'string', 'max:300'],
        ], ['files.max' => __('Ən çox 5 fayl.'), 'files.*.max' => __('Hər fayl ən çox 10 MB.'), 'files.*.extensions' => __('Şəkil, PDF və ya mətn faylı göndərin.')]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'message' => $v->errors()->first()]);
        }
        $text = trim((string) $request->input('text'));
        $files = (array) $request->file('files', []);
        if ($text === '' && ! $files) {
            return response()->json(['ok' => false, 'message' => __('Sualınızı yazın və ya şəkil əlavə edin.')]);
        }
        if (! Assistant::configured()) {
            return response()->json(['ok' => false, 'message' => __('AI köməkçi üçün Claude API açarı lazımdır: Tənzimləmələr → AI.')]);
        }
        $user = $request->user();
        $conv = $request->integer('conversation')
            ? AssistantConversation::where('user_id', $user->id)->find($request->integer('conversation'))
            : null;
        $conv ??= AssistantConversation::create(['user_id' => $user->id]);

        try {
            @set_time_limit(180);
            $out = $assistant->ask($conv, $user, $text, $files, ['url' => (string) $request->input('page'), 'title' => (string) $request->input('title'), 'voice' => $request->boolean('voice')]);
        } catch (\RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage(), 'conversation' => $conv->id]);
        }

        return response()->json(['ok' => true, 'conversation' => $conv->id, 'message' => $this->present($out['message']),
            'ticket' => $out['ticket'] ? ['id' => $out['ticket']->id, 'emailed' => (bool) $out['ticket']->emailed_at] : null]);
    }

    /** Settings → «Müraciətlər»: what the assistant passed on to the developer. */
    public function tickets(): View
    {
        return view('settings.tickets', ['tickets' => SupportTicket::with('user')->latest('id')->paginate(30)]);
    }

    private function present(AssistantMessage $m): array
    {
        $text = $m->text();

        return ['id' => $m->id, 'role' => $m->role, 'files' => $m->files(), 'ticket' => $m->meta['ticket'] ?? null, 'voice' => (bool) ($m->meta['voice'] ?? false),
            'html' => $m->role === 'assistant' ? (string) Str::markdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false]) : nl2br(e($text))];
    }
}
