<?php

namespace App\Modules\ServiceMembers\Models;

use App\Models\User;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceMembers\Support\MemberSettings;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * M81.16 One membership of HisabDali's services, of a person or an office:
 * open → paid | cancelled. Made and changed only by
 * App\Modules\ServiceMembers\Support\MemberOrders; never bound to a route: the
 * buyer's pages ask MemberOrders::mine(). Added by hand (batch 48).
 */
class ServiceMembership extends Model
{
    use HasUuids;

    public const OPEN = 'open';

    public const PAID = 'paid';

    public const CANCELLED = 'cancelled';

    /** Money that has to be given back, and that was. */
    public const DUE = 'due';

    public const DONE = 'done';

    protected $table = 'service_memberships';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::OPEN];

    protected function casts(): array
    {
        return ['total_paisa' => 'integer', 'months' => 'integer', 'no_fee' => 'boolean', 'provider_off' => 'boolean', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime', 'starts_on' => 'immutable_date:Y-m-d', 'ends_on' => 'immutable_date:Y-m-d',
            'ended_on' => 'immutable_date:Y-m-d', 'told_end_at' => 'datetime', 'back_months' => 'integer', 'back_paisa' => 'integer', 'back_at' => 'datetime', 'back_done_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function backBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'back_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(MembershipPayment::class, 'membership_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Those of one owner: the office, or the person without an office. */
    public function scopeOwnedBy(Builder $query, string $userId, ?string $officeId): Builder
    {
        return $officeId !== null ? $query->where('service_office_id', $officeId) : $query->where('user_id', $userId)->whereNull('service_office_id');
    }

    /** Paid, and this day (Y-m-d in Bangladesh) is one of its days. */
    public function scopeOn(Builder $query, string $day): Builder
    {
        return $query->where('state', self::PAID)->where('starts_on', '<=', $day)->whereRaw('coalesce(ended_on, ends_on) >= ?', [$day]);
    }

    /** By its number, a transaction ID, or the name of the person. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = mb_strtolower(trim((string) BanglaInput::digits((string) $term)));

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(service_memberships.number) like ?', [$like])
            ->orWhereHas('payments', fn (Builder $p) => $p->whereRaw('lower(txn_id) like ?', [$like]))
            ->orWhereHas('user', fn (Builder $u) => $u->whereRaw('lower(name) like ?', [$like])));
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    public function isPaid(): bool
    {
        return $this->state === self::PAID;
    }

    public function waiting(): ?MembershipPayment
    {
        return $this->payments->firstWhere('status', MembershipPayment::PENDING);
    }

    /** Takes payment details now: open and nothing is being checked. */
    public function canPay(): bool
    {
        return $this->isOpen() && $this->waiting() === null;
    }

    public function approved(): ?MembershipPayment
    {
        return $this->payments->firstWhere('status', MembershipPayment::APPROVED);
    }

    /** The last day it counts. */
    public function lastDay(): ?CarbonImmutable
    {
        return $this->ended_on ?? $this->ends_on;
    }

    /** Where it stands, as a word of service_members.stages. */
    public function stage(): string
    {
        $today = Carbon::now('Asia/Dhaka')->toDateString();

        return match (true) {
            $this->state === self::CANCELLED => 'cancelled',
            $this->isOpen() => $this->waiting() === null ? 'open' : 'checking',
            $this->lastDay()->toDateString() < $today || $this->lastDay()->lt($this->starts_on) => 'over',
            $this->starts_on->toDateString() > $today => 'ahead',
            default => 'running',
        };
    }

    public function totalText(): string
    {
        return Money::show((int) $this->total_paisa);
    }

    /** "১২ মাসের সদস্যপদ" in the language of the page. */
    public function what(): string
    {
        return (string) __('service_members.what', ['months' => Display::number($this->months)]);
    }

    /** What it gives, as words of service_members.gives. @return list<string> */
    public function gives(): array
    {
        return array_values(array_filter([$this->no_fee ? 'no_fee' : null, $this->provider_off ? 'provider_off' : null]));
    }

    /** The last day it waits for its money. */
    public function cancelsAt(): Carbon
    {
        return $this->created_at->copy()->addDays((int) MemberSettings::get('order_days'));
    }

    /** A moment as its day in Bangladesh, or a date as it is. */
    public static function day(?\DateTimeInterface $at): string
    {
        return match (true) {
            $at === null => '',
            $at instanceof CarbonImmutable => Display::date($at),
            default => Display::date(Carbon::instance($at)->timezone('Asia/Dhaka')),
        };
    }

    public function auditType(): string
    {
        return 'service_membership';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
