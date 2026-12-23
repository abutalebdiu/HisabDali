<?php

namespace App\Modules\Depreciation\Models;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** M33.05 An asset whose cost stands in the books; what it cost and has lost is read from the ledger. Written only by Books, Disposals and DepreciationKeeper. Added by hand (batch 25). */
class AssetBook extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ACTIVE = 'active';

    public const GONE = 'gone';

    public const CANCELLED = 'cancelled';

    public const TAGGED = 'tagged';

    public const UNTAGGED = 'untagged';

    public const NOW = 'now';

    public const BEFORE = 'before';

    public const WAYS = [self::TAGGED, self::UNTAGGED, self::NOW, self::BEFORE];

    protected $table = 'asset_books';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['bought_on' => 'date:Y-m-d', 'used_from' => 'date:Y-m-d', 'cancelled_at' => 'datetime'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The rule in force. Load "terms" first for lists. */
    public function term(): ?DepreciationTerm
    {
        return $this->terms->firstWhere('dropped_at', null);
    }

    /** Newest first, those taken back too. */
    public function terms(): HasMany
    {
        return $this->hasMany(DepreciationTerm::class, 'asset_book_id')->withoutGlobalScope('business')->orderByDesc('version');
    }

    /** What was posted and stands. */
    public function lines(): HasMany
    {
        return $this->hasMany(DepreciationLine::class, 'asset_book_id')->withoutGlobalScope('business')->whereNull('undone_at');
    }

    public function disposal(): HasOne
    {
        return $this->hasOne(AssetDisposal::class, 'asset_book_id')->withoutGlobalScope('business')->whereNull('undone_at');
    }

    public function isActive(): bool
    {
        return $this->state === self::ACTIVE;
    }
}
