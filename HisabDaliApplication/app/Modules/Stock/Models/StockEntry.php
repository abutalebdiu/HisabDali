<?php

namespace App\Modules\Stock\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Support\Sync\HasClientId;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M09.01 opening stock (OB) and M09.02 manual movement (SA) entries. The
 * stand-in for vouchers of type opening_balance and stock_adjustment until
 * M13.12 builds the shared vouchers table (see the migration). Written only
 * by OpeningStock and Adjustments; never edited after posting, only
 * reversed (FR-M09.01-11, FR-M09.02-10).
 */
class StockEntry extends Model
{
    use BelongsToBusiness;
    use HasClientId;
    use HasUuids;

    public const OPENING = 'opening';

    public const ADJUSTMENT = 'adjustment';

    public const KINDS = ['transfer', 'adjust_in', 'adjust_out', 'damage', 'count'];

    public const POSTED = 'posted';

    public const REVERSED = 'reversed';

    protected $table = 'stock_entries';

    protected $guarded = ['id'];

    protected $attributes = [
        'status' => self::POSTED,
        'flags' => '[]',
        'total_paisa' => 0,
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'reversed_on' => 'date',
            'reversed_at' => 'datetime',
            'flags' => 'array',
            'total_paisa' => 'integer',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockEntryLine::class)->orderBy('line_no');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function isReversed(): bool
    {
        return $this->status === self::REVERSED;
    }

    public function hasFlag(string $flag): bool
    {
        return in_array($flag, $this->flags ?? [], true);
    }

    /** The key of the reverse permission of this entry type (M09.01 §7, M09.02 §7). */
    public function reversePermission(): string
    {
        return 'core.inventory.stock.reverse';
    }

    /** What the entry is, in words: "শুরুর মজুদ", "নষ্ট বা হারানো" ... */
    public function kindLabel(): string
    {
        return $this->entry_type === self::OPENING ? __('stock.opening.title') : __('stock.kinds.'.$this->kind);
    }
}
