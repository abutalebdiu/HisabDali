<?php

namespace App\Modules\MosqueDonations\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M48.02 One gift of money: what the voucher cannot say of it. Sum, day,
 * giver, fund and project are the voucher's. Written by Support\Donations
 * only. Added by hand (batch 30).
 */
class MosqueDonation extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const GIFT = 'gift';

    public const SUBSCRIPTION = 'subscription';

    public const ZAKAT = 'zakat';

    public const FITRA = 'fitra';

    public const ORPHAN = 'orphan';

    public const OTHER = 'other';

    public const BOX = 'box';

    /** Kinds somebody gives, in the order of the form; a box has a form of its own. */
    public const GIVEN = [self::GIFT, self::SUBSCRIPTION, self::ZAKAT, self::FITRA, self::ORPHAN, self::OTHER];

    /** Where each kind stands in the books. */
    public const ACCOUNTS = [self::GIFT => '4971', self::ORPHAN => '4971', self::OTHER => '4971', self::SUBSCRIPTION => '4972', self::BOX => '4973', self::ZAKAT => '4974', self::FITRA => '4974'];

    protected $table = 'mosque_donations';

    protected $fillable = [];

    protected $attributes = ['hide_name' => false];

    protected function casts(): array
    {
        return ['hide_name' => 'boolean', 'counted_by' => 'array', 'notes' => 'array'];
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

    /** "দান", "যাকাত", or the mosque's own word. */
    public function kindLabel(?string $locale = null): string
    {
        return $this->kind === self::OTHER && filled($this->kind_words) ? (string) $this->kind_words : (string) __('mosque_donations.kinds.'.$this->kind, [], $locale);
    }
}
