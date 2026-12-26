<?php

namespace App\Modules\UsedPhones\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\Serials\Models\SerialUnit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * M63.04 One used phone of the shop, beside its item (quantity 1). Generated
 * by "php artisan hisab:crud used_phones", changed by hand (batch 38): only
 * Support\UsedBook writes it; its IMEI stands with Serials, its price wanted
 * with the item, its cost and its sale in the vouchers.
 */
class UsedPhone extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const GRADES = ['good', 'fair', 'parts'];

    protected $table = 'used_phones';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['bought_on' => 'date:Y-m-d', 'neir_on' => 'date:Y-m-d', 'has_box' => 'boolean', 'has_charger' => 'boolean', 'has_bill' => 'boolean', 'warranty_days' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    /** The purchase it came with. */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** Who sold it to the shop. */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function paper(): HasOne
    {
        return $this->hasOne(UsedPhonePaper::class)->withoutGlobalScope('business');
    }

    public function exchange(): HasOne
    {
        return $this->hasOne(UsedPhoneExchange::class)->withoutGlobalScope('business');
    }

    /** Its IMEI. */
    public function unit(): HasOne
    {
        return $this->hasOne(SerialUnit::class, 'item_id', 'item_id')->withoutGlobalScope('business')->latest();
    }

    /** "Samsung A54" */
    public function label(): string
    {
        return trim($this->brand.' '.$this->model);
    }

    /** The buying was taken back. */
    public function isUndone(): bool
    {
        return $this->voucher === null || $this->voucher->status !== Voucher::POSTED;
    }

    /** "…৪৫৬৭" */
    public function lastFour(): string
    {
        return $this->unit === null ? '' : '…'.Display::digits(substr((string) $this->unit->number, -4));
    }

    /** Text search over brand, model and note. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $query->whereRaw("lower(concat_ws(' ', used_phones.brand, used_phones.model, used_phones.note)) like ?", [$like]);
    }

    public function auditType(): string
    {
        return 'used_phone';
    }

    public function auditLabel(): string
    {
        return $this->label();
    }
}
