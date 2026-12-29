<?php

namespace App\Modules\HotelGuests\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\HotelGuests\Models\HotelGuest;
use App\Modules\HotelRooms\Models\HotelRoom;
use App\Modules\HotelRooms\Support\HotelException;
use App\Modules\HotelStays\Models\HotelStay;
use App\Modules\HotelStays\Support\Stays;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M69.03 The only writer of hotel_guests: who came with a stay, from where,
 * which paper was looked at (never its number: that is GuestPapers, behind
 * PaperGate), form D of a foreign guest, who left before the others.
 *
 *  - checkIn() writes the guests and calls Stays::checkIn() in one step;
 *    undoCheckIn() takes both back on the same day while nothing is billed.
 *  - A guest left with the check-out of the stay, or alone before it (out_at).
 *  - Guests of a stay that is called off before it began are deleted (gone(),
 *    at once when Stays::cancel() calls it, else by the nightly job).
 *  - The change log never has a name, a place or a number.
 *  - Locks: Stays::lock() first, then the guests.
 *
 * Added by hand (batch 41).
 */
final class Guests
{
    // -------------------------------------------------------------- writing

    /**
     * The guests are here. Two presses: once.
     *
     * @param  array{adults: int, children: int, fits?: bool, day?: ?string, guests: list<array<string, mixed>>}  $data  guests: rows as clean() reads them, the first is the first guest; id of a row written before
     *
     * @throws GuestException|HotelException
     */
    public static function checkIn(HotelStay $stay, array $data, string $userId): HotelStay
    {
        return DB::transaction(function () use ($stay, $data, $userId) {
            $row = Stays::lock($stay);

            if ($row->state === HotelStay::IN) {
                return $row;
            }

            $row->state === HotelStay::BOOKED || throw self::state($row);
            $rows = array_values($data['guests']);
            filled($rows[0]['name'] ?? null) || throw new GuestException('first', [], 'guests.0.name');
            $people = (int) $data['adults'] + (int) $data['children'];

            if ((int) $data['adults'] !== $row->adults || (int) $data['children'] !== $row->children) {
                // Says itself when more came than the rooms hold.
                $row = Stays::change($row, ['adults' => (int) $data['adults'], 'children' => (int) $data['children'], 'fits' => ! empty($data['fits'])], $userId);
            }

            $before = self::query((string) $row->business_id)->where('stay_id', $row->getKey())->lockForUpdate()->get()->keyBy(fn (HotelGuest $g) => (string) $g->getKey());
            $kept = [];

            foreach ($rows as $i => $one) {
                $guest = $before[(string) ($one['id'] ?? '')] ?? ($i === 0 ? $before->first(fn (HotelGuest $g) => $g->is_first) : null);
                $guest = self::put($row, $guest, $one, $i === 0, $userId, "guests.$i.");
                $kept[] = (string) $guest->getKey();
            }

            // Rows written before and not on this form stay as they are: they come too.
            $written = self::query((string) $row->business_id)->where('stay_id', $row->getKey())->count();
            $written > $people && throw new GuestException('less', ['written' => Display::number($written)], 'adults', 'hotel_desk');
            $row = Stays::checkIn($row, $userId, $data['day'] ?? null);
            self::query((string) $row->business_id)->where('stay_id', $row->getKey())->update(['in_at' => self::at($data['day'] ?? null), 'updated_at' => now()]);
            Audit::record('service.hotel.guest.checked_in', $row, summary: __('hotel_desk.audit.in', [], 'bn'), meta: ['guests' => $written], business: (string) $row->business_id);

            return $row;
        });
    }

    /** Pressed by mistake: the same day, while nothing is billed. The guests stay written, their papers go. @throws GuestException|HotelException */
    public static function undoCheckIn(HotelStay $stay, string $userId): HotelStay
    {
        return DB::transaction(function () use ($stay, $userId) {
            $row = Stays::lock($stay);
            self::isBilled($row) && throw new GuestException('undo_billed', [], 'form', 'hotel_desk');
            $row = Stays::undoCheckIn($row, $userId);
            $guests = self::query((string) $row->business_id)->where('stay_id', $row->getKey())->lockForUpdate()->get();
            $guests->each(fn (HotelGuest $g) => GuestPapers::clear($g, 'undone'));
            self::query((string) $row->business_id)->where('stay_id', $row->getKey())->update(['in_at' => null, 'out_at' => null, 'form_d_on' => null, 'form_d_by' => null, 'form_d_told_at' => null, 'updated_at' => now()]);
            Audit::record('service.hotel.guest.check_in_undone', $row, summary: __('hotel_desk.audit.undone', [], 'bn'), business: (string) $row->business_id);

            return $row;
        });
    }

    /** One guest more: before they come, while they are in the house, or later when it was forgotten. @param array<string, mixed> $data @throws GuestException */
    public static function add(HotelStay $stay, array $data, string $userId): HotelGuest
    {
        return DB::transaction(function () use ($stay, $data, $userId) {
            $row = Stays::lock($stay);
            $row->isOff() && throw self::state($row);
            $first = ! self::query((string) $row->business_id)->where('stay_id', $row->getKey())->where('is_first', true)->exists();
            $guest = self::put($row, null, $data, $first, $userId);
            // The first one came with the check-in, one more of a running stay now; after they left nobody comes later than the stay itself.
            $row->state === HotelStay::BOOKED || $guest->forceFill(['in_at' => $first || $row->state === HotelStay::OUT ? CarbonImmutable::parse($row->checked_in_at)->utc() : now()])->save();
            self::log('added', $guest);

            return $guest;
        });
    }

    /** What was written is put right, also after they left. @param array<string, mixed> $data @throws GuestException */
    public static function change(HotelGuest $guest, array $data, string $userId): HotelGuest
    {
        return DB::transaction(function () use ($guest, $data, $userId) {
            $stay = Stays::lock($guest->stay);
            $stay->isOff() && throw self::state($stay);
            $row = self::put($stay, self::locked($guest), $data, null, $userId);
            self::log('changed', $row);

            return $row;
        });
    }

    /** Written by mistake: the row goes, while the stay is running. @throws GuestException */
    public static function remove(HotelGuest $guest): void
    {
        DB::transaction(function () use ($guest) {
            $stay = Stays::lock($guest->stay);
            $row = self::locked($guest);
            $row->is_first && throw new GuestException('is_first');
            $stay->isOpen() || throw new GuestException('gone');
            self::log('removed', $row);
            GuestPapers::forget([(string) $row->getKey()]);
            $row->delete();
        });
    }

    /** One of them left before the others, or ($here) has not after all. @throws GuestException */
    public static function left(HotelGuest $guest, bool $here = false): HotelGuest
    {
        return DB::transaction(function () use ($guest, $here) {
            $stay = Stays::lock($guest->stay);
            $stay->state === HotelStay::IN || throw self::state($stay);
            $row = self::locked($guest);
            $row->in_at !== null || throw new GuestException('not_here');

            if (($row->out_at === null) === $here) {
                return $row;
            }

            $here || self::query((string) $row->business_id)->where('stay_id', $stay->getKey())->whereNull('out_at')->whereNotNull('in_at')->whereKeyNot($row->getKey())->exists() || throw new GuestException('last');
            $row->forceFill(['out_at' => $here ? null : now()])->save();
            self::log($here ? 'back' : 'left', $row);

            return $row;
        });
    }

    /** Form D of a foreign guest was sent on that day; null takes the mark back. The software sends nothing. @throws GuestException */
    public static function formD(HotelGuest $guest, ?string $day, string $userId): HotelGuest
    {
        return DB::transaction(function () use ($guest, $day, $userId) {
            $row = self::locked($guest);
            $row->foreign || throw new GuestException('not_foreign');
            $row->in_at !== null || throw new GuestException('not_here');

            if ($day !== null && ($day > GuestSettings::today() || $day < $row->in_at->setTimezone('Asia/Dhaka')->toDateString())) {
                throw new GuestException('form_day', [], 'form_d_on');
            }

            $row->forceFill(['form_d_on' => $day, 'form_d_by' => $day === null ? null : $userId])->save();
            self::log($day === null ? 'form_d_undone' : 'form_d', $row);

            return $row;
        });
    }

    /** The stay was called off or nobody came: what was written of its guests goes, papers too. */
    public static function gone(HotelStay $stay): void
    {
        if (! $stay->isOff()) {
            return;
        }

        $ids = self::query((string) $stay->business_id)->where('stay_id', $stay->getKey())->pluck('id')->map(fn ($id) => (string) $id)->all();
        GuestPapers::forget($ids);
        $ids === [] || HotelGuest::query()->withoutGlobalScope('business')->whereKey($ids)->delete();
    }

    /** The owner deletes the account: guests of the closed hotels go, with papers and files. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        GuestPapers::forget(DB::table('hotel_guests')->whereIn('business_id', clone $closed)->pluck('id')->map(fn ($id) => (string) $id)->all());
        DB::table('hotel_guests')->whereIn('business_id', clone $closed)->delete();
    }

    // -------------------------------------------------------------- reading

    /** @return Collection<int, HotelGuest> of a stay, the first guest first */
    public static function of(HotelStay $stay): Collection
    {
        return self::query((string) $stay->business_id)->where('stay_id', $stay->getKey())->with(['party', 'room', 'paper'])->orderByDesc('is_first')->orderBy('created_at')->orderBy('id')->get()->each(fn (HotelGuest $g) => $g->setRelation('stay', $stay));
    }

    /**
     * Who was here on a day in between, both counted: came by then and had not left before. By room, then by when they came.
     *
     * @return Collection<int, HotelGuest>
     */
    public static function here(Business $business, string $from, string $to): Collection
    {
        $start = CarbonImmutable::parse($from, 'Asia/Dhaka')->startOfDay()->utc();
        $end = CarbonImmutable::parse($to, 'Asia/Dhaka')->addDay()->startOfDay()->utc();
        $guests = self::query((string) $business->getKey())->join('hotel_stays', 'hotel_stays.id', '=', 'hotel_guests.stay_id')->select('hotel_guests.*')
            ->where('hotel_guests.in_at', '<', $end)->where(fn ($q) => $q->where('hotel_guests.out_at', '>=', $start)
            ->orWhere(fn ($w) => $w->whereNull('hotel_guests.out_at')->where(fn ($s) => $s->whereNull('hotel_stays.left_on')->orWhere('hotel_stays.left_on', '>=', $from))))
            ->with(['party', 'room', 'paper', 'stay.operation', 'stay.nights.room.type'])->get();

        return $guests->sort(fn (HotelGuest $a, HotelGuest $b) => strnatcasecmp(self::room($a), self::room($b)) ?: [$a->in_at, ! $a->is_first, $a->created_at] <=> [$b->in_at, ! $b->is_first, $b->created_at])->values();
    }

    /** By name within a list; read after it is decrypted, never asked of the database. @param Collection<int, HotelGuest> $guests @return Collection<int, HotelGuest> */
    public static function named(Collection $guests, string $words): Collection
    {
        $words = mb_strtolower(trim($words));

        return $words === '' ? $guests : $guests->filter(fn (HotelGuest $g) => str_contains(mb_strtolower($g->name()), $words))->values();
    }

    /** "১০৪", or all rooms of the stay when nobody said which. */
    public static function room(HotelGuest $guest): string
    {
        return $guest->room !== null ? $guest->room->label() : (string) $guest->stay?->roomsLabel();
    }

    /** "18-12-2026 21:30" in Dhaka, in the digits of the page. */
    public static function time(?CarbonInterface $at): string
    {
        return $at === null ? '' : Display::digits($at->copy()->setTimezone('Asia/Dhaka')->format('d-m-Y H:i'));
    }

    /** Bills, also food that was written on the room. Taken back ones do not count. */
    public static function isBilled(HotelStay $stay): bool
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $stay->business_id)->where('operation_id', $stay->getKey())->where('voucher_type', 'sale')->where('status', Voucher::POSTED)->exists();
    }

    /** @return Builder<HotelGuest> */
    public static function query(string $businessId): Builder
    {
        return HotelGuest::query()->withoutGlobalScope('business')->where('hotel_guests.business_id', $businessId);
    }

    // --------------------------------------------------------------- inside

    /** Writes one row. @param array<string, mixed> $data @param bool|null $first null = as it is @throws GuestException */
    private static function put(HotelStay $stay, ?HotelGuest $guest, array $data, ?bool $first, string $userId, string $at = ''): HotelGuest
    {
        $text = fn (string $k) => trim((string) ($data[$k] ?? ''));
        mb_strlen($text('name')) >= 2 || throw new GuestException('name', [], $at.'name');

        if ($guest === null) {
            $most = (int) GuestSettings::get('guests_max');
            self::query((string) $stay->business_id)->where('stay_id', $stay->getKey())->count() < $most || throw new GuestException('many', ['n' => Display::number($most)], $at.'name');
            $guest = (new HotelGuest)->forceFill(['business_id' => $stay->business_id, 'stay_id' => $stay->getKey(), 'created_by' => $userId]);
        }

        $guest->is_first = $first ?? $guest->is_first;
        $foreign = ($data['nationality'] ?? 'bd') === 'other';
        $foreign && $text('country') === '' && throw new GuestException('country', [], $at.'country');
        $room = $text('room_id') ?: null;
        $room === null || $stay->rooms()->contains(fn (HotelRoom $r) => (string) $r->getKey() === $room) || throw new GuestException('room', [], $at.'room_id');
        // The one who booked is a customer of the hotel already: the name is not kept twice.
        $booker = $guest->is_first && mb_strtolower($text('name')) === mb_strtolower(trim((string) $stay->party?->name));
        $words = array_filter(['name' => $booker ? '' : $text('name'), 'from' => $text('from'), 'to' => $text('to'), 'relation' => $guest->is_first ? '' : $text('relation'), 'country' => $foreign ? $text('country') : ''], fn (string $v) => $v !== '');
        $kind = in_array($data['seen_kind'] ?? null, HotelGuest::PAPERS, true) ? $data['seen_kind'] : null;
        $guest->forceFill([
            'party_id' => $booker ? $stay->party_id : null, 'room_id' => $room, 'age_group' => ($data['age_group'] ?? '') === 'child' ? 'child' : 'adult', 'why' => in_array($data['why'] ?? null, HotelGuest::WHY, true) ? $data['why'] : null,
            'foreign' => $foreign, 'seen_kind' => $kind, 'seen_same' => $kind !== null && ! empty($data['seen_same']), 'signed' => ! empty($data['signed']),
        ] + ($foreign ? [] : ['form_d_on' => null, 'form_d_by' => null]));
        $guest->data = $words === [] ? null : (string) json_encode($words, JSON_UNESCAPED_UNICODE);
        $guest->setRelation('party', $booker ? $stay->party : null)->save();

        return $guest;
    }

    private static function locked(HotelGuest $guest): HotelGuest
    {
        return self::query((string) $guest->business_id)->whereKey($guest->getKey())->lockForUpdate()->firstOrFail();
    }

    private static function state(HotelStay $stay): GuestException
    {
        return new GuestException('state', ['state' => $stay->stateLabel()]);
    }

    /** Now, or the same hour on the earlier day they came; in UTC, as times stand in the table. */
    private static function at(?string $day): CarbonImmutable
    {
        $now = CarbonImmutable::now('Asia/Dhaka');

        return ($day === null || $day === $now->toDateString() ? $now : CarbonImmutable::parse($day.' '.$now->format('H:i'), 'Asia/Dhaka'))->utc();
    }

    private static function log(string $what, HotelGuest $guest): void
    {
        Audit::record('service.hotel.guest.'.$what, $guest, summary: __('hotel_guests.audit.'.$what, [], 'bn'), business: (string) $guest->business_id);
    }
}
