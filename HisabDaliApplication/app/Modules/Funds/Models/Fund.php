<?php

namespace App\Modules\Funds\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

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

    public const OTHER = 'other';

    public const KINDS = [self::BUILDING, self::ZAKAT, self::ORPHAN, self::RESERVE, self::OTHER];

    protected $table = 'funds';

    protected $guarded = ['id'];

    protected $attributes = ['closed' => false, 'active' => true, 'sort' => 0];

    protected function casts(): array
    {
        return ['closed' => 'boolean', 'active' => 'boolean', 'target_paisa' => 'integer', 'sort' => 'integer'];
    }

    public function label(): string
    {
        return (string) $this->name;
    }

    public function kindLabel(): string
    {
        return (string) __('funds.kinds.'.$this->kind);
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
