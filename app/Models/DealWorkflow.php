<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Trade's card on the Layihə idarəetməsi board: where it is, who has it, who is next, by when. */
class DealWorkflow extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'stage_entered_at' => 'datetime', 'stage_due_at' => 'datetime', 'started_at' => 'datetime',
            'finished_at' => 'datetime', 'manual_stage' => 'boolean', 'position' => 'integer'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(WorkflowStage::class, 'stage_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function nextAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'next_assignee_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(WorkflowItem::class, 'deal_id', 'deal_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(WorkflowEvent::class, 'deal_id', 'deal_id');
    }

    public function isFinished(): bool
    {
        return $this->finished_at !== null;
    }

    public function isLate(): bool
    {
        return ! $this->isFinished() && $this->stage_due_at !== null && $this->stage_due_at->isPast();
    }

    /** Share of the stage's time used (0–100+), null without a limit. */
    public function slaUsed(): ?int
    {
        if ($this->stage_due_at === null || $this->isFinished()) {
            return null;
        }
        $total = max(1, $this->stage_entered_at->diffInMinutes($this->stage_due_at));

        return (int) round($this->stage_entered_at->diffInMinutes(now()) / $total * 100);
    }
}
