<?php

namespace App\Modules\ClubGifts\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M51.01, M51.02 Money given to a club: what the voucher cannot say of it.
 * Sum, day, giver and project are the voucher's. Written by Support\Gifts
 * only. Added by hand (batch 31).
 */
class ClubGift extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DONATION = 'donation';

    public const SUBSCRIPTION = 'subscription';

    public const ADMISSION = 'admission';

    public const GRANT = 'grant';

    public const FOREIGN = 'foreign';

    /** Kinds of the ordinary form; money from abroad has a page of its own. */
    public const GIVEN = [self::DONATION, self::SUBSCRIPTION, self::ADMISSION, self::GRANT];

    /** Where each kind stands in the books. */
    public const ACCOUNTS = [self::DONATION => '4971', self::SUBSCRIPTION => '4972', self::ADMISSION => '4977', self::GRANT => '4983', self::FOREIGN => '4984'];

    /** Written only as a gift from abroad (Support\Foreign), never in a journal by hand. */
    public const FOREIGN_ACCOUNT = '4984';

    protected $table = 'club_gifts';

    protected $fillable = [];

    protected $attributes = ['hide_name' => false];

    protected function casts(): array
    {
        return ['hide_name' => 'boolean', 'approval_on' => 'date:Y-m-d'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(ClubGrant::class)->withoutGlobalScope('business');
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
        return (string) __('club_gifts.kinds.'.$this->kind, [], $locale);
    }
}
