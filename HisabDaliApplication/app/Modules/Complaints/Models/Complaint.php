<?php

namespace App\Modules\Complaints\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Support\Audit\Mask;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M20.01 One complaint; made and moved only by Complaints. It has no
 * business scope because the buyer and HisabDali open it with no business
 * open: the seller's pages ask with ofSeller(). Added by hand (batch 15).
 */
class Complaint extends Model
{
    use HasUuids;

    public const OPEN = 'open';

    /** The buyer said it is settled, or did not answer any more. */
    public const SOLVED = 'solved';

    /** HisabDali decided. */
    public const DECIDED = 'decided';

    public const BUYER = 'buyer';

    public const SELLER = 'seller';

    public const SUPPORT = 'support';

    public const SYSTEM = 'system';

    /** What a complaint about an order can be about, and one about something else. */
    public const ORDER_KINDS = ['not_come', 'wrong', 'damaged', 'less', 'money', 'manner', 'other_order'];

    public const OTHER_KINDS = ['account', 'fee', 'shop', 'ad', 'other'];

    public const KINDS = [...self::ORDER_KINDS, ...self::OTHER_KINDS];

    public const RESULTS = ['settled', 'seller_puts_right', 'by_return', 'not_shown', 'no_fault', 'other'];

    protected $table = 'complaints';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['waits_since' => 'datetime', 'opened_at' => 'datetime', 'due_by' => 'datetime', 'late_at' => 'datetime', 'support_since' => 'datetime', 'closed_at' => 'datetime', 'reopened' => 'integer'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function taker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ComplaintMessage::class)->orderBy('message_no');
    }

    public function scopeOfSeller(Builder $query, Business $business): Builder
    {
        return $query->where('business_id', $business->getKey());
    }

    /** By its number, the order's, the seller's name, or (four digits and more) the mobile. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $number = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($term)), '%_\\').'%';
        $digits = ltrim((string) preg_replace('/\D/', '', (string) BanglaInput::digits($term)), '0');

        return $query->where(function (Builder $q) use ($term, $number, $digits) {
            $q->whereRaw('lower(complaints.number) like ?', [$number])
                ->orWhereHas('order', fn (Builder $o) => $o->whereRaw('lower(seller_orders.number) like ?', [$number])->orWhereHas('shopOrder', fn (Builder $s) => $s->whereRaw('lower(number) like ?', [$number])))
                ->orWhereHas('business', fn (Builder $b) => $b->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($term), '%_\\').'%']));

            if (strlen($digits) >= 4) {
                $q->orWhere('person_mobile', 'like', '%'.$digits.'%');
            }
        });
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    /** Open longer than HisabDali promises. */
    public function isLate(): bool
    {
        return $this->isOpen() && $this->due_by->isPast();
    }

    public function kindLabel(?string $locale = null): string
    {
        return (string) __('complaint.kinds.'.$this->kind, [], $locale);
    }

    public function stateLabel(): string
    {
        return (string) __($this->isOpen() ? 'complaint.waits_on.'.$this->waits_on : 'complaint.states.'.$this->state);
    }

    public function maskedMobile(): string
    {
        return Mask::mobile($this->person_mobile);
    }

    public function auditType(): string
    {
        return 'complaint';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
