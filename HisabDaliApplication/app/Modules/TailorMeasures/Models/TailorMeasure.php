<?php

namespace App\Modules\TailorMeasures\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M62.02 One measuring of a person for one kind of clothes. figures is
 * encrypted and hidden: it never goes into an audit line, a notice, an SMS or
 * an export. Written only by App\Modules\TailorMeasures\Support\Measures.
 * Added by hand (batch 37).
 */
class TailorMeasure extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected $hidden = ['figures'];

    protected function casts(): array
    {
        return ['figures' => 'encrypted:array', 'measured_on' => 'date:Y-m-d'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function garment(): BelongsTo
    {
        return $this->belongsTo(TailorGarment::class, 'garment_id')->withoutGlobalScope('business');
    }

    /** "নিজে" or "ছেলে". */
    public function who(): string
    {
        return self::whoText((string) $this->for_whom);
    }

    public static function whoText(?string $who): string
    {
        return filled($who) ? (string) $who : (string) __('tailor_measures.self');
    }
}
