<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** One turn of a conversation, as the API's content blocks (files referenced by their stored path). */
class AssistantMessage extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['content' => 'array', 'meta' => 'array', 'created_at' => 'datetime'];
    }

    /** The words of the turn (no tool calls, no files). */
    public function text(): string
    {
        return trim(collect($this->content)->where('type', 'text')->pluck('text')->implode("\n\n"));
    }

    /** The files sent with the turn: [{name, kind}]. */
    public function files(): array
    {
        return collect($this->content)->whereIn('type', ['image', 'document'])->map(fn ($b) => ['name' => $b['name'] ?? '', 'kind' => $b['type']])->values()->all();
    }

    /** A turn that only carries tool results — not shown in the chat. */
    public function isToolTurn(): bool
    {
        return collect($this->content)->every(fn ($b) => in_array($b['type'] ?? '', ['tool_result', 'tool_use'], true));
    }
}
