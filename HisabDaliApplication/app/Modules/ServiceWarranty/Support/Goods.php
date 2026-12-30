<?php

namespace App\Modules\ServiceWarranty\Support;

use App\Models\User;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\ComplaintException;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\Complaints\Support\ServiceComplaints;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceBookings\Support\BookingNotices;
use App\Modules\ServiceBookings\Support\BookingPhotos;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceWarranty\Models\GoodsLine;
use App\Modules\ServiceWarranty\Models\GoodsList;
use App\Modules\ServiceWarranty\Models\WarrantyPhoto;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * M81.13 The list of goods of a house move or of a costly device: the only
 * place that writes service_goods_lists and their lines.
 *
 * - From the provider's yes until the work begins either side writes things
 *   on it. Every change takes back both agreements and raises the version;
 *   an agreement names the version that was on the page.
 * - Both agree: the buyer on the own page, one of the provider's people with
 *   a name. From then on the list never changes. When the work begins it is
 *   kept whether the buyer gave the start code, which stands for the same
 *   list. It is an agreement in the app, no digital signature under the law;
 *   the paper has two lines to sign by hand.
 * - Where the kind of service or the option asks for it (goods_list) the work
 *   does not begin without it.
 * - At the end the buyer says of each thing whether it arrived, once; what is
 *   missing or broken can become a complaint.
 *
 * Another provider means another list: the things are copied, the
 * agreements are not. Under the lock of the booking. Added by hand (batch 24).
 */
final class Goods
{
    /** Things can be written while the provider has the job and has not begun. */
    public const OPEN = [ServiceBooking::CONFIRMED, ServiceBooking::ON_THE_WAY];

    /** Does this service ask for a list? Never a free visit under a warranty. */
    public static function needed(ServiceBooking $booking): bool
    {
        return ! Visits::isFree($booking) && (bool) ($booking->option?->goods_list ?? $booking->item?->category?->goods_list);
    }

    /** The list between the buyer and the provider that has the job now (or had it last), with its things. */
    public static function of(ServiceBooking $booking): ?GoodsList
    {
        $ask = BookingAsk::query()->where('service_booking_id', $booking->getKey())->orderByDesc('asked_at')->orderByDesc('id')->value('id');

        return $ask === null ? null : GoodsList::query()->where('service_booking_ask_id', $ask)->with('lines')->first();
    }

    public static function mayWrite(ServiceBooking $booking, ?GoodsList $list): bool
    {
        return in_array($booking->state, self::OPEN, true) && $list?->isAgreed() !== true;
    }

    /** Before the work begins; called by Jobs::start under the lock of the booking. @throws BookingException */
    public static function mustBeAgreed(ServiceBooking $booking): void
    {
        if (self::needed($booking) && self::of($booking)?->isAgreed() !== true) {
            throw self::no('needed', field: 'job');
        }
    }

    /** The work began: what was agreed is what goes on the lorry. @param bool $code the buyer gave the start code */
    public static function begun(ServiceBooking $booking, bool $code): void
    {
        $list = self::of($booking);

        if ($list?->isAgreed() && $list->started_at === null) {
            $list->forceFill(['started_at' => now(), 'start_code' => $code])->save();
        }
    }

    // -------------------------------------------------------------- the two write it

    /**
     * More things. @param list<array{name: string, quantity: int, state?: string, note?: ?string, value_paisa?: ?int}> $lines @param UploadedFile|null $photo of the first of them @param string|null $businessId the provider writes; null = the buyer
     *
     * @throws BookingException
     */
    public static function add(User $by, string $number, array $lines, ?UploadedFile $photo = null, ?string $businessId = null): GoodsList
    {
        $paths = $photo === null ? [] : BookingPhotos::store([$photo]);
        $made = false;

        try {
            return self::change($by, $number, $businessId, function (GoodsList $list, string $side) use ($lines, $paths, &$made) {
                $lines !== [] || throw self::no('goods_empty');
                $list->lines()->count() + count($lines) <= ($most = WarrantyRules::get('goods_lines')) || throw self::no('goods_many', ['count' => Display::number($most)]);
                $place = (int) $list->lines()->max('position');

                foreach (array_values($lines) as $i => $line) {
                    (new GoodsLine)->forceFill([
                        'service_goods_list_id' => $list->getKey(), 'position' => ++$place, 'name' => mb_substr($line['name'], 0, 100), 'quantity' => max(1, $line['quantity']), 'state' => $line['state'] ?? 'good',
                        'note' => blank($line['note'] ?? null) ? null : mb_substr((string) $line['note'], 0, 200), 'value_paisa' => $side === 'buyer' ? ($line['value_paisa'] ?? null) : null, 'photo_path' => $i === 0 ? ($paths[0] ?? null) : null, 'side' => $side,
                    ])->save();
                }

                return $made = true;
            });
        } finally {
            $made || BookingPhotos::remove($paths);
        }
    }

    /** Off the list again, whoever wrote it: both agree to the whole of it anyway. @throws BookingException */
    public static function remove(User $by, string $number, string $lineId, ?string $businessId = null): GoodsList
    {
        return self::change($by, $number, $businessId, function (GoodsList $list) use ($lineId) {
            $line = $list->lines()->whereKey($lineId)->first();

            if ($line === null) {
                // The button was pressed twice: nothing changes, also not who agreed.
                return false;
            }

            $line->delete();
            self::dropPictures([$line->photo_path]);

            return true;
        });
    }

    /** One side agrees to the list as the page showed it; with the other's yes it is fixed. @param int $version what the page showed @param string|null $person who agrees for the provider @throws BookingException */
    public static function agree(User $by, string $number, int $version, ?string $businessId = null, ?string $person = null): GoodsList
    {
        return self::under($by, $number, $businessId, function (ServiceBooking $booking, string $side) use ($by, $version, $businessId, $person) {
            $list = self::of($booking) ?? throw self::no('goods_empty');

            if ($list->isAgreed()) {
                return $list;
            }

            in_array($booking->state, self::OPEN, true) || throw self::no('goods_shut');
            $list->lines->isEmpty() && throw self::no('goods_empty');
            $list->version === $version || throw self::no('goods_changed');
            $list->forceFill($side === 'buyer' ? ['buyer_agreed_at' => $list->buyer_agreed_at ?? now()] : ['provider_agreed_at' => now(), 'provider_by' => $by->getKey(), 'provider_person' => mb_substr((string) $person, 0, 100)]);
            $both = $list->buyer_agreed_at !== null && $list->provider_agreed_at !== null;
            $both && $list->forceFill(['state' => GoodsList::AGREED, 'agreed_at' => now()]);
            $list->save();
            Bookings::step($booking, 'goods_'.($side === 'buyer' ? 'buyer' : 'provider'), $side, $booking->provider_name, (string) $by->getKey());
            Audit::record('commerce.service.goods.agreed', $booking, summary: __('service_warranty.audit.goods_'.$side, ['number' => $booking->number, 'count' => Display::number($list->lines->count())], 'bn'), meta: ['version' => $list->version, 'things' => $list->lines->count(), 'both' => $both], business: $businessId ?? false);
            self::tell($booking, $list, $side === 'buyer' ? 'provider' : 'buyer', $both ? 'both' : 'agreed');

            return $list;
        });
    }

    // -------------------------------------------------------------- the end

    /** The buyer can look the things over from the start of the work until complaints are over, once. */
    public static function mayCheck(ServiceBooking $booking, ?GoodsList $list): bool
    {
        return $list?->isAgreed() === true && $list->checked_at === null && in_array($booking->state, [ServiceBooking::STARTED, ServiceBooking::DONE], true)
            && ServiceComplaints::until($booking)?->isPast() !== true;
    }

    /** @param array<string, array{result: string, note?: ?string}> $results by the id of the line; every line needs one @throws BookingException */
    public static function check(User $by, string $number, array $results): GoodsList
    {
        return self::under($by, $number, null, function (ServiceBooking $booking) use ($by, $results) {
            $list = self::of($booking);

            if ($list?->checked_at !== null) {
                return $list;
            }

            self::mayCheck($booking, $list) || throw self::no('goods_check_shut', field: 'results');

            foreach ($list->lines as $line) {
                $said = $results[(string) $line->getKey()] ?? null;
                in_array($said['result'] ?? null, GoodsLine::RESULTS, true) || throw self::no('goods_each', field: 'results');
                $line->forceFill(['result' => $said['result'], 'result_note' => blank($said['note'] ?? null) ? null : mb_substr((string) $said['note'], 0, 200)])->save();
            }

            $list->forceFill(['checked_at' => now()])->save();
            Bookings::step($booking, 'goods_checked', 'buyer', null, (string) $by->getKey());
            $bad = $list->lines->where('result', '!=', GoodsLine::ARRIVED)->count();
            self::tell($booking, $list, 'provider', $bad > 0 ? 'bad' : 'fine', ['count' => fn () => Display::number($bad)]);

            return $list;
        });
    }

    /** A complaint about what is missing or broken, with those lines in it. @throws BookingException|ComplaintException */
    public static function complain(User $by, string $number, ?string $words): Complaint
    {
        $booking = ServiceBooking::query()->findOrFail(Bookings::own($by, $number));
        $list = self::of($booking);
        $bad = $list?->lines->whereIn('result', ['missing', 'broken']) ?? collect();
        $bad->isEmpty() && throw self::no('goods_none_bad', field: 'results');

        if ($list->complaint_id !== null) {
            // The button was pressed twice.
            return Complaint::query()->findOrFail($list->complaint_id);
        }

        $lines = $bad->map(fn (GoodsLine $l) => '- '.__('service_warranty.goods.in_complaint', ['name' => $l->name, 'count' => Display::number($l->quantity), 'result' => __('service_warranty.goods.results.'.$l->result)]).($l->result_note === null ? '' : ' ('.$l->result_note.')')
            .($l->value_paisa === null ? '' : ', '.__('service_warranty.goods.worth', ['amount' => Money::show($l->value_paisa)])))->join("\n");
        $complaint = Complaints::openForService($booking, 'damage', mb_substr(trim(__('service_warranty.goods.complaint_head')."\n".$lines."\n".trim((string) $words)), 0, 4000), [], (string) $by->getKey(), $list->business_id === null ? null : (string) $list->business_id);
        $list->forceFill(['complaint_id' => $complaint->getKey()])->save();

        return $complaint;
    }

    /** M01.05 The buyer's account is deleted, called by Bookings::forget: pictures, words and values go; the things and the agreement stay for the provider. @param Builder|\Illuminate\Database\Eloquent\Builder $bookings a query for their ids */
    public static function forget(Builder|\Illuminate\Database\Eloquent\Builder $bookings): void
    {
        $lines = fn () => GoodsLine::query()->whereIn('service_goods_list_id', GoodsList::query()->whereIn('service_booking_id', $bookings)->select('id'));
        $paths = $lines()->whereNotNull('photo_path')->distinct()->pluck('photo_path')->all();
        $lines()->update(['photo_path' => null, 'note' => null, 'result_note' => null, 'value_paisa' => null]);
        DB::afterCommit(fn () => BookingPhotos::remove($paths));
    }

    /** The nightly job: pictures of claims and of goods go some months later, like those of the bookings. @return int pictures */
    public static function purge(): int
    {
        $before = now()->subMonthsNoOverflow(max(1, (int) BookingRules::get('photos_months')));
        $gone = 0;
        WarrantyPhoto::query()->where('created_at', '<', $before)->whereNotIn('service_warranty_claim_id', \App\Modules\DataRetention\Support\Holds::held(DB::table('service_warranty_claims'), 'service_bookings', 'business_id', ['user_id'])->select('id'))->chunkById(200, function ($photos) use (&$gone) {
            BookingPhotos::remove($photos->pluck('file_path')->all());
            $gone += WarrantyPhoto::query()->whereKey($photos->modelKeys())->delete();
        });
        GoodsLine::query()->whereNotNull('photo_path')->where('created_at', '<', $before)->whereNotIn('service_goods_list_id', DB::table('service_goods_lists')->whereIn('service_booking_id', \App\Modules\DataRetention\Support\Holds::held(DB::table('service_bookings'), 'service_bookings', 'business_id', ['user_id'])->select('id'))->select('id'))->chunkById(200, function ($lines) use (&$gone) {
            $gone += GoodsLine::query()->whereKey($lines->modelKeys())->update(['photo_path' => null]);
            self::dropPictures($lines->pluck('photo_path')->all());
        });

        return $gone;
    }

    // -------------------------------------------------------------- inside

    /** @param Closure(GoodsList, string): bool $do did it change the list? */
    private static function change(User $by, string $number, ?string $businessId, Closure $do): GoodsList
    {
        return self::under($by, $number, $businessId, function (ServiceBooking $booking, string $side) use ($do) {
            in_array($booking->state, self::OPEN, true) || throw self::no('goods_shut');
            $list = self::of($booking) ?? self::fresh($booking);
            $list->isAgreed() && throw self::no('goods_fixed');
            if (! $do($list, $side)) {
                return $list;
            }

            // Whoever had agreed did so to another list.
            $list->forceFill(['version' => $list->version + 1, 'buyer_agreed_at' => null, 'provider_agreed_at' => null, 'provider_by' => null, 'provider_person' => null])->save();

            return $list->load('lines');
        });
    }

    /** A new list for the provider that has the job now, with the things of the last one. */
    private static function fresh(ServiceBooking $booking): GoodsList
    {
        $last = GoodsList::query()->where('service_booking_id', $booking->getKey())->orderByDesc('created_at')->orderByDesc('id')->with('lines')->first();
        $ask = BookingAsk::query()->where('service_booking_id', $booking->getKey())->orderByDesc('asked_at')->orderByDesc('id')->firstOrFail();
        $list = (new GoodsList)->forceFill(['service_booking_id' => $booking->getKey(), 'service_booking_ask_id' => $ask->getKey(), 'business_id' => $booking->business_id, 'state' => GoodsList::DRAFT, 'version' => 1]);
        $list->save();

        foreach ($last?->lines ?? [] as $line) {
            (new GoodsLine)->forceFill($line->only(['position', 'name', 'quantity', 'state', 'note', 'value_paisa', 'photo_path', 'side']) + ['service_goods_list_id' => $list->getKey()])->save();
        }

        return $list;
    }

    /** With the booking locked, for its buyer or for the business that has it. @template T @param Closure(ServiceBooking, string): T $do @return T */
    private static function under(User $by, string $number, ?string $businessId, Closure $do): mixed
    {
        return DB::transaction(function () use ($by, $number, $businessId, $do) {
            $booking = Bookings::lock($businessId === null ? Bookings::own($by, $number) : Bookings::asked($businessId, $number));

            if ($businessId !== null && (string) $booking->business_id !== $businessId) {
                throw new BookingException('moved_on');
            }

            return $do($booking, $businessId === null ? 'buyer' : 'provider');
        });
    }

    /** A copied list may show the same picture. @param list<string|null> $paths */
    private static function dropPictures(array $paths): void
    {
        $paths = array_values(array_filter($paths));
        DB::afterCommit(fn () => BookingPhotos::remove(array_values(array_diff($paths, GoodsLine::query()->whereIn('photo_path', $paths)->pluck('photo_path')->all()))));
    }

    /** @param array<string, callable(): string> $fill */
    private static function tell(ServiceBooking $booking, GoodsList $list, string $who, string $key, array $fill = []): void
    {
        $once = $list->getKey().$key.$list->version;
        DB::afterCommit(fn () => $who === 'provider' ? BookingNotices::provider($booking, 'service_warranty.notice.provider.goods_'.$key, (string) $booking->business_id, $once, $fill) : BookingNotices::buyer($booking, 'service_warranty.notice.buyer.goods_'.$key, $once, $fill));
    }

    /** @param array<string, string> $values */
    private static function no(string $word, array $values = [], string $field = 'goods'): BookingException
    {
        return new BookingException('service_warranty.errors.'.$word, $values, $field);
    }
}
