<?php

namespace App\Modules\SchoolGifts\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M73.05 Money given to a school or madrasa: what the voucher cannot say of
 * it. Sum, day, giver and fund are the voucher's. Written by Support\Gifts
 * only. Added by hand (batch 43).
 */
class SchoolGift extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const GIFT = 'gift';

    public const ZAKAT = 'zakat';

    public const GRANT = 'grant';

    public const KINDS = [self::GIFT, self::ZAKAT, self::GRANT];

    protected $table = 'school_gifts';

    protected $fillable = [];

    protected $attributes = ['hide_name' => false];

    protected function casts(): array
    {
        return ['hide_name' => 'boolean'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function counts(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('school_gifts.kinds.'.$this->kind, [], $locale);
    }
}
