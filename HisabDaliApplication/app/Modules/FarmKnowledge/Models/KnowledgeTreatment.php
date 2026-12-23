<?php

namespace App\Modules\FarmKnowledge\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M27.03 One treatment of an entry: active ingredient, dose, days to wait, safety. Never a brand. Added by hand (batch 25). */
class KnowledgeTreatment extends Model
{
    use HasUuids;

    public const UNITS = ['ml', 'gram', 'kg', 'litre', 'piece'];

    /** What the dose is for, by subject. */
    public const PER = [
        'crop' => ['litre_water', 'decimal', 'bigha', 'acre', 'hectare', 'kg_seed'],
        'animal' => ['kg_weight', 'animal', 'litre_water', 'kg_feed'],
        'fish' => ['decimal', 'decimal_foot', 'kg_feed', 'kg_weight', 'litre_water'],
    ];

    /** Land the spray water is told for. */
    public const AREAS = ['decimal', 'bigha', 'acre', 'hectare'];

    /** Days to wait that must be filled for a medicine, by subject. */
    public const WAITS = ['crop' => ['wait_harvest'], 'animal' => ['wait_milk', 'wait_meat', 'wait_eggs'], 'fish' => ['wait_harvest']];

    protected $table = 'farm_knowledge_treatments';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'is_medicine' => 'boolean', 'registered' => 'boolean', 'sort' => 'integer', 'times_max' => 'integer', 'gap_days' => 'integer',
            'dose_from' => 'decimal:4', 'dose_to' => 'decimal:4', 'water_litre' => 'decimal:4',
            'wait_harvest' => 'integer', 'wait_milk' => 'integer', 'wait_meat' => 'integer', 'wait_eggs' => 'integer',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(KnowledgeEntry::class, 'entry_id');
    }

    /** A dose is told only for what is registered in the country. */
    public function hasDose(): bool
    {
        return $this->registered !== false && $this->dose_from !== null && $this->dose_unit !== null && $this->dose_per !== null;
    }
}
