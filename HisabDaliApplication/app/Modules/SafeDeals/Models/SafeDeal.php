<?php

namespace App\Modules\SafeDeals\Models;

use App\Models\User;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\Classifieds\Models\Ad;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * M80.18 One safe deal about an ad. Written only by Support\SafeDeals,
 * SafeDealTroubles and SafeDealMoney, never bound to a route.
 *
 *     asked ─▶ agreed ─▶ paid ─┬─(code)───────────────▶ looking ─▶ done
 *       │         │        │   └─▶ sent ─(got it)─────────▲  │
 *       └────────▶ off ◀───┘        │                        ▼
 *                  ▲                └────────────────▶ trouble ─▶ done, or returning ─▶ off / done
 *                  └──────────────────────────────────────┘
 *
 * Added by hand (batch 48).
 */
class SafeDeal extends Model
{
    use HasUuids;

    public const ASKED = 'asked';

    public const AGREED = 'agreed';

    public const PAID = 'paid';

    public const SENT = 'sent';

    public const LOOKING = 'looking';

    public const TROUBLE = 'trouble';

    public const RETURNING = 'returning';

    public const DONE = 'done';

    public const OFF = 'off';

    public const STATES = [self::ASKED, self::AGREED, self::PAID, self::SENT, self::LOOKING, self::TROUBLE, self::RETURNING, self::DONE, self::OFF];

    /** The ad is taken by this deal. */
    public const TAKING = [self::AGREED, self::PAID, self::SENT, self::LOOKING, self::TROUBLE, self::RETURNING];

    /** The buyer's money lies at the company. */
    public const WITH_MONEY = [self::PAID, self::SENT, self::LOOKING, self::TROUBLE, self::RETURNING];

    /** No money came yet: it can end at once. */
    public const NO_MONEY = [self::ASKED, self::AGREED];

    public const OVER = [self::DONE, self::OFF];

    public const PERSON = 'person';

    public const COURIER = 'courier';

    public const WAYS = [self::PERSON, self::COURIER];

    public const BUYER = 'buyer';

    public const SELLER = 'seller';

    protected $table = 'safe_deals';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::ASKED, 'fee_bp' => 0, 'fee_paisa' => 0, 'code_tries' => 0];

    /** The code is for the buyer's own page alone. */
    protected $hidden = ['code'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'fee_bp' => 'integer', 'fee_paisa' => 'integer', 'pay_paisa' => 'integer', 'code' => 'encrypted', 'code_tries' => 'integer']
            + array_fill_keys(['answer_by', 'agreed_at', 'pay_by', 'paid_at', 'hand_by', 'sent_at', 'got_at', 'look_until', 'reminded_at', 'return_by', 'ended_at', 'stuck_at'], 'datetime');
    }

    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(AdChat::class, 'ad_chat_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(SafeDealStep::class)->orderBy('no');
    }

    public function troubles(): HasMany
    {
        return $this->hasMany(SafeDealTrouble::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /** The disagreement that is not settled yet. */
    public function trouble(): ?SafeDealTrouble
    {
        return $this->troubles->first(fn (SafeDealTrouble $t) => $t->state !== SafeDealTrouble::FINAL);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(SafeDealPhoto::class)->orderBy('created_at')->orderBy('id');
    }

    public function hold(): HasOne
    {
        return $this->hasOne(SafeDealHold::class);
    }

    public function payout(): HasOne
    {
        return $this->hasOne(SafeDealPayout::class);
    }

    public function scopeOfPerson(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('safe_deals.buyer_id', $user->getKey())->orWhere('safe_deals.seller_id', $user->getKey()));
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->whereNotIn('safe_deals.state', self::OVER);
    }

    /** By its number, the ad's, or a name; for the admin. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = mb_strtolower(trim((string) BanglaInput::digits((string) $term)));

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(safe_deals.number) like ?', [$like])->orWhereRaw('lower(ad_number) like ?', [$like])->orWhereRaw('lower(ad_title) like ?', [$like]));
    }

    public function sideOf(User $user): string
    {
        return (string) $this->seller_id === (string) $user->getKey() ? self::SELLER : self::BUYER;
    }

    public static function other(string $side): string
    {
        return $side === self::BUYER ? self::SELLER : self::BUYER;
    }

    public function personOf(string $side): ?string
    {
        $id = $side === self::BUYER ? $this->buyer_id : $this->seller_id;

        return $id === null ? null : (string) $id;
    }

    public function nameOf(string $side): string
    {
        $user = $side === self::BUYER ? $this->buyer : $this->seller;

        return (string) ($user?->name ?? __('safe_deals.gone_person'));
    }

    /** Is this person one of the two? Nobody decides about or pays his own deal. */
    public function isOf(?string $userId): bool
    {
        return $userId !== null && in_array($userId, [(string) $this->buyer_id, (string) $this->seller_id], true);
    }

    public function isOver(): bool
    {
        return in_array($this->state, self::OVER, true);
    }

    /** What the seller gets when nothing goes back. */
    public function sellerPaisa(): int
    {
        return $this->price_paisa - ($this->fee_by === self::SELLER ? $this->fee_paisa : 0);
    }

    public function stateLabel(): string
    {
        return (string) __('safe_deals.states.'.$this->state);
    }

    public function auditType(): string
    {
        return 'safe_deal';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
