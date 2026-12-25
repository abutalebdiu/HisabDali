<?php

namespace App\Modules\RentTaxes\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Properties\Models\RentHouse;
use App\Support\Display;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M55.06 Holding tax, land tax or another yearly paper of a house, in one to
 * four parts. Office, number and words are encrypted (content()). Generated
 * by "php artisan hisab:crud rent_taxes", then edited by hand (batch 34);
 * written by Support\Taxes only.
 */
class RentTax extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    public const KINDS = ['holding', 'land', 'licence', 'insurance', 'other'];

    /** Parts of a year at most. */
    public const PARTS = 4;

    /** Keys of the encrypted part. */
    public const HIDDEN = ['office', 'number', 'words'];

    protected $table = 'rent_taxes';

    protected $guarded = ['*'];

    protected $attributes = ['kind' => 'holding'];

    public function house(): BelongsTo
    {
        return $this->belongsTo(RentHouse::class, 'house_id', 'asset_id')->withoutGlobalScope('business');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(RentTaxPart::class, 'tax_id')->withoutGlobalScope('business')->orderBy('no');
    }

    /** @return array{office: ?string, number: ?string, words: ?string} */
    public function content(): array
    {
        return array_intersect_key((array) json_decode((string) $this->data, true), array_flip(self::HIDDEN)) + array_fill_keys(self::HIDDEN, null);
    }

    public function kindLabel(): string
    {
        return (string) __('rent_taxes.options.kind.'.$this->kind);
    }

    /** "হোল্ডিং ট্যাক্স, ২০২৬-২৭". */
    public function label(): string
    {
        return $this->kindLabel().', '.Display::digits((string) $this->year);
    }

    public function auditType(): string
    {
        return 'rent_tax';
    }

    public function auditLabel(): string
    {
        return $this->label();
    }
}
