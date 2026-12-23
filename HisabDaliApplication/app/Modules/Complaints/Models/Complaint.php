<?php

namespace App\Modules\Complaints\Models;

use App\Models\Business;
use App\Models\User;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Support\Audit\Mask;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Lang;

/**
 * M20.01 One complaint; made and moved only by Complaints. It has no
 * business scope because the buyer and HisabDali open it with no business
 * open: the seller's pages ask with ofSeller().
 *
 * Batch 23 (M81.15): it can be about a booking of a service; the provider
 * then stands in the seller's place, and by_side says who of the two made it
 * (a provider may write to HisabDali about a buyer). user_id and person_* are
 * the buyer in both cases. Added by hand (batch 15).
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

    /** About a service: what a buyer says of the provider, and what a provider says of the buyer (M81.15, batch 23). */
    public const SERVICE_KINDS = ['no_show', 'came_late', 'bad_work', 'overcharged', 'damage', 'manner', 'other_service'];

    /** M81.13 (batch 24): a free visit under the warranty that was refused or did not happen; made by the system, nobody picks it. */
    public const WARRANTY = 'warranty';

    public const PROVIDER_KINDS = ['not_home', 'not_paid', 'buyer_manner', 'other_buyer'];

    public const KINDS = [...self::ORDER_KINDS, ...self::OTHER_KINDS];

    /** What the admin's list can be asked for. */
    public const ABOUT = ['order', 'service', 'other'];

    public const RESULTS = ['settled', 'seller_puts_right', 'by_return', 'not_shown', 'no_fault', 'other'];

    /** For a service; a sum for the buyer is decided apart (ServiceWarranty\Support\Compensations, M81.13). */
    public const SERVICE_RESULTS = ['settled', 'provider_fault', 'buyer_fault', 'not_shown', 'other'];

    protected $table = 'complaints';

    protected $guarded = ['*'];

    protected $attributes = ['by_side' => self::BUYER];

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

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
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

    /** @param string $about one of ABOUT */
    public function scopeAbout(Builder $query, string $about): Builder
    {
        return match ($about) {
            'order' => $query->whereNotNull('complaints.seller_order_id'),
            'service' => $query->whereNotNull('complaints.service_booking_id'),
            default => $query->whereNull('complaints.seller_order_id')->whereNull('complaints.service_booking_id'),
        };
    }

    /** By its number, the order's or the booking's, the seller's name, or (four digits and more) the mobile. */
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
                ->orWhereHas('booking', fn (Builder $b) => $b->whereRaw('lower(service_bookings.number) like ?', [$number]))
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
        return $this->says('kinds.'.$this->kind, [], $locale);
    }

    public function stateLabel(): string
    {
        return $this->says($this->isOpen() ? 'waits_on.'.$this->waits_on : 'states.'.$this->state);
    }

    public function isService(): bool
    {
        return $this->service_booking_id !== null;
    }

    /** Whose complaint it is: only they say that it is settled, or open it again. */
    public function isBy(string $side): bool
    {
        return $this->by_side === $side;
    }

    /** Words about this one: for a service "সেবাদাতা" and "বুকিং" instead of "বিক্রেতা" and "অর্ডার" (lang complaint_service), else lang complaint. @param array<string, string> $fill */
    public function says(string $key, array $fill = [], ?string $locale = null): string
    {
        return self::wordsFor($this->isService(), $key, $fill, $locale);
    }

    /** @param array<string, string> $fill */
    public static function wordsFor(bool $service, string $key, array $fill = [], ?string $locale = null): string
    {
        return (string) __($service && Lang::has('complaint_service.'.$key, $locale) ? 'complaint_service.'.$key : 'complaint.'.$key, $fill, $locale);
    }

    /** The results an admin can pick for this one. @return array<string, string> */
    public function resultWords(): array
    {
        return collect($this->isService() ? self::SERVICE_RESULTS : self::RESULTS)->mapWithKeys(fn (string $r) => [$r => $this->says('results.'.$r)])->all();
    }

    /** Kinds of a group with their words, for a select. @param list<string> $kinds @return array<string, string> */
    public static function kindWords(array $kinds, bool $service = false): array
    {
        return collect($kinds)->mapWithKeys(fn (string $k) => [$k => self::wordsFor($service, 'kinds.'.$k)])->all();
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
