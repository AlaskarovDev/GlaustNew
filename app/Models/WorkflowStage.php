<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A column of the Layihə idarəetməsi board: a step of a Trade, with its time limit, its default doer and its checklist. */
class WorkflowStage extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    public const COLORS = ['slate', 'blue', 'violet', 'teal', 'amber', 'rose', 'green', 'saffron'];

    /** Full class names (Tailwind reads them from here): the column's dot, its top line, its badge. */
    public const DOT = ['slate' => 'bg-slate-400', 'blue' => 'bg-blue-500', 'violet' => 'bg-violet-500', 'teal' => 'bg-teal-500',
        'amber' => 'bg-amber-500', 'rose' => 'bg-rose-500', 'green' => 'bg-success', 'saffron' => 'bg-saffron'];

    public const BADGE = ['slate' => 'badge-slate', 'blue' => 'badge-blue', 'violet' => 'badge-violet', 'teal' => 'badge-teal',
        'amber' => 'badge-amber', 'rose' => 'badge-rose', 'green' => 'badge-green', 'saffron' => 'badge-amber'];

    public const COLOR_LABELS = ['slate' => 'Boz', 'blue' => 'Göy', 'violet' => 'Bənövşəyi', 'teal' => 'Firuzəyi', 'amber' => 'Kəhrəba',
        'rose' => 'Qırmızı', 'green' => 'Yaşıl', 'saffron' => 'Narıncı'];

    protected function casts(): array
    {
        return ['checklist' => 'array', 'is_final' => 'boolean', 'sla_days' => 'integer', 'wip_limit' => 'integer', 'position' => 'integer'];
    }

    public function defaultAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'default_assignee_id');
    }

    public function cards(): HasMany
    {
        return $this->hasMany(DealWorkflow::class, 'stage_id');
    }

    /** What the stage is matched by across companies (the board of all companies puts the same steps in one column). */
    public function matchKey(): string
    {
        return $this->key ?: 'name:'.mb_strtolower(trim($this->name));
    }
}
