<?php

namespace App\Modules\Depreciation\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M33.05 An asset sold, given up or lost. Written only by Disposals and DepreciationKeeper. Added by hand (batch 25). */
class AssetDisposal extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SOLD = 'sold';

    public const GIVEN_UP = 'given_up';

    public const LOST = 'lost';

    public const KINDS = [self::SOLD, self::GIVEN_UP, self::LOST];

    protected $table = 'asset_disposals';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['gone_on' => 'date:Y-m-d', 'price_paisa' => 'integer', 'received_paisa' => 'integer', 'cost_paisa' => 'integer', 'depreciation_paisa' => 'integer', 'gain_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(AssetBook::class, 'asset_book_id')->withoutGlobalScope('business');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }
}
