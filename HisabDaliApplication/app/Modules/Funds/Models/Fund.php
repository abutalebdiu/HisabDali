<?php

namespace App\Modules\Funds\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Funds\Support\Funds;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M48.05 A fund kept apart from the general one. Written by
 * App\Modules\Funds\Support only. Added by hand (batch 30).
 */
class Fund extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const BUILDING = 'building';

    public const ZAKAT = 'zakat';

    public const ORPHAN = 'orphan';

    /** The reserve fund of a building (M50.04, batch 31). */
    public const RESERVE = 'reserve';

    /** The lillah boarding of a madrasa: food and lodging of students who do not pay (M73.05, batch 43). */
    public const LILLAH = 'lillah';

    /** Money given for one purpose, kept apart by a club (M51.04, batch 32). */
    public const PURPOSE = 'purpose';

    public const OTHER = 'other';

    public const KINDS = [self::BUILDING, self::ZAKAT, self::ORPHAN, self::RESERVE, self::PURPOSE, self::LILLAH, self::OTHER];

    protected $table = 'funds';

    protected $guarded = ['id'];

    protected $attributes = ['closed' => false, 'active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return ['closed' => 'boolean', 'active' => 'boolean', 'target_paisa' => 'integer', 'sort' => 'integer', 'until_on' => 'date:Y-m-d'];
    }

    /** Who gave the money, when one donor gave it (batch 32). Shown only to whoever may see donors. */
    public function donor(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'donor_id')->withoutGlobalScope('business');
    }

    /** The last day of its purpose has passed. */
    public function isOver(string $today): bool
    {
        return $this->until_on !== null && $this->until_on->toDateString() < $today;
    }

    public function label(): string
    {
        return (string) $this->name;
    }

    public function kindLabel(): string
    {
        return (string) Funds::say('kinds.'.$this->kind);
    }

    public function auditType(): string
    {
        return 'fund';
    }

    public function auditLabel(): string
    {
        return $this->label();
    }
}
