<?php

namespace App\Modules\BrickSeasons\Models;

/** M72.01 Raw bricks of the field: made (+), lost (-), or the difference to what somebody counted (+ or -). Added by hand (batch 42). */
class BrickRaw extends BrickStep
{
    public const MADE = 'made';

    public const LOST = 'lost';

    public const COUNT = 'count';

    /** Why raw bricks were lost; the words are lang brick_seasons.why. */
    public const WHY = ['rain', 'broken', 'other'];

    protected $table = 'brick_raws';

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'qty' => 'integer', 'counted' => 'integer', 'contract' => 'boolean', 'undone_at' => 'datetime'];
    }

    public static function source(): string
    {
        return 'brick_raw';
    }

    public function auditType(): string
    {
        return 'brick_raw';
    }
}
