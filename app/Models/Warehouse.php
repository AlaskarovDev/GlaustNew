<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** An Anbar of the company. */
class Warehouse extends Model
{
    use Auditable, BelongsToCompany, SoftDeletes;

    public const TYPES = ['main' => 'Əsas anbar', 'regional' => 'Regional anbar', 'transit' => 'Tranzit (yolda)', 'customs' => 'Gömrük anbarı', 'quarantine' => 'Karantin'];

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function label(): string
    {
        return $this->code.' · '.$this->name;
    }

    public function auditLabel(): string
    {
        return 'Anbar '.$this->label();
    }
}
