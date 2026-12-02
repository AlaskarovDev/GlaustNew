<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Maliyyət dağıtımı: costs of bringing goods in (freight, customs…) spread over receipt lines, raising their cost. */
class CostAllocation extends Model
{
    use Auditable, BelongsToCompany;

    public const METHODS = ['value' => 'Dəyərə görə', 'qty' => 'Miqdara görə', 'weight' => 'Çəkiyə görə', 'equal' => 'Bərabər'];

    public const KINDS = ['freight' => 'Daşınma (navlun)', 'customs' => 'Gömrük rüsumu', 'insurance' => 'Sığorta', 'broker' => 'Broker / deklarant',
        'bank' => 'Bank xərci', 'storage' => 'Saxlama', 'other' => 'Digər'];

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'cancelled_at' => 'datetime', 'total_azn' => 'decimal:2'];
    }

    public function costs(): HasMany
    {
        return $this->hasMany(CostAllocationCost::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CostAllocationLine::class);
    }

    public function auditLabel(): string
    {
        return 'Maliyyət dağıtımı '.$this->doc_no;
    }
}
