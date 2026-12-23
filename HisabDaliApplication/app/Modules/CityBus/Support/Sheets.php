<?php

namespace App\Modules\CityBus\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CityBus\Models\BusCost;
use App\Modules\CityBus\Models\BusRound;
use App\Modules\CityBus\Models\BusRoute;
use App\Modules\CityBus\Models\BusShare;
use App\Modules\CityBus\Models\BusSheet;
use App\Modules\CityBus\Models\BusTicket;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Models\VehicleDuty;
use App\Modules\Drivers\Support\Duties;
use App\Modules\Drivers\Support\DutyMath;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\FuelLogs\Support\Fills;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Trips\Support\TripPeople;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M40.03 The only writer of bus_sheets, bus_rounds, bus_tickets and
 * bus_costs. A sheet is a draft until its money is counted (close); then one
 * bus_day voucher holds the tickets, the costs out of the day's cash, the
 * money that came and what did not add up:
 *
 *   short   the conductor owes it (1100), or it is let off with a reason (4960)
 *   over    more than expected is income of the tickets, or goes to what the
 *           conductor owes; costs above the tickets were paid by him (the
 *           business owes it) or out of an account
 *
 * A closed day is opened again (its voucher reversed) until its income was
 * shared among the owners. Lock order: the bus (its asset row), the sheet,
 * the voucher. Added by hand (batch 26).
 */
final class Sheets
{
    /**
     * A new sheet, or the one of this form when it is sent twice.
     *
     * @param  array<string, mixed>  $data  key, asset_id, day, shift, and as fill()
     *
     * @throws BusException and those of Trips, Vouchers, Posting, FuelLogs
     */
    public static function write(Business $business, array $data, string $userId): BusSheet
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $asset = self::bus($business, (string) $data['asset_id']);
            $again = BusSheet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', strtolower($data['key']))->first();

            if ($again !== null) {
                return $again;
            }

            BusSettings::mustBeOpen($business, $data['day']);
            self::free($asset, $data['day'], $data['shift']);
            $sheet = new BusSheet;
            $sheet->forceFill(['business_id' => $business->getKey(), 'asset_id' => $asset->getKey(), 'day' => $data['day'], 'shift' => $data['shift'], 'form_key' => strtolower($data['key']), 'created_by' => $userId])->setRelation('asset', $asset);
            self::fill($business, $sheet, $data);
            Audit::record('transport.city_bus.sheet.created', $sheet, summary: self::said('created', $sheet), business: $business);
            ($data['close'] ?? false) && self::post($business, $sheet, $data, $userId);

            return $sheet;
        });
    }

    /**
     * The day's sums of a draft; with "close" the day is closed at once.
     *
     * @param  array<string, mixed>  $data  as fill()
     */
    public static function change(BusSheet $sheet, array $data, string $userId): BusSheet
    {
        return self::held($sheet, function (BusSheet $row, Business $business) use ($data, $userId) {
            if ($row->state === BusSheet::CLOSED && ($data['close'] ?? false)) {
                return $row; // pressed twice
            }

            self::draft($business, $row);
            self::fill($business, $row, $data);
            ($data['close'] ?? false) && self::post($business, $row, $data, $userId);

            return $row;
        });
    }

    /** The bus did not run on that day, and why. @param array{key: string, asset_id: string, day: string, shift: string, stood_reason: string, note: ?string} $data */
    public static function stood(Business $business, array $data, string $userId): BusSheet
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $asset = self::bus($business, $data['asset_id']);
            $again = BusSheet::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', strtolower($data['key']))->first();

            if ($again !== null) {
                return $again;
            }

            BusSettings::mustBeOpen($business, $data['day']);
            self::free($asset, $data['day'], $data['shift']);
            $sheet = new BusSheet;
            $sheet->forceFill(['business_id' => $business->getKey(), 'asset_id' => $asset->getKey(), 'day' => $data['day'], 'shift' => $data['shift'], 'state' => BusSheet::STOOD, 'stood_reason' => $data['stood_reason'], 'note' => $data['note'] ?? null,
                'form_key' => strtolower($data['key']), 'created_by' => $userId])->save();
            $sheet->setRelation('asset', $asset);
            Audit::record('transport.city_bus.sheet.stood', $sheet, summary: self::said('stood', $sheet), meta: ['reason' => $data['stood_reason']], business: $business);

            return $sheet;
        });
    }

    /** A closed day is opened to be changed: its voucher is reversed. @throws BusException state, shared */
    public static function reopen(BusSheet $sheet, string $reason, string $userId): void
    {
        self::held($sheet, function (BusSheet $row) use ($reason, $userId) {
            if ($row->state !== BusSheet::CLOSED || $row->voucher === null) {
                throw new BusException('state', [], 'reason');
            }

            // BusKeeper refuses when it was shared, and makes the sheet a draft again.
            Vouchers::reverse($row->voucher, $reason, $userId);
            $row->refresh();
        });
    }

    /** A draft, or a day the bus stood, is taken away: it never touched the books. @throws BusException state */
    public static function drop(BusSheet $sheet): void
    {
        self::held($sheet, function (BusSheet $row, Business $business) {
            if ($row->state === BusSheet::CLOSED) {
                throw new BusException('state');
            }

            Audit::record('transport.city_bus.sheet.dropped', $row, summary: self::said('dropped', $row), business: $business);
            $row->delete();
        });
    }

    /**
     * A round with the tickets sold on it.
     *
     * @param  array{key: string, route_id: ?string, out_at: ?string, in_at: ?string, note: ?string, fares: list<array{name: ?string, paisa: int, count: int}>, sum: int, count: ?int}  $data
     *
     * @throws BusException state, rounds_max, route
     */
    public static function round(BusSheet $sheet, array $data): BusRound
    {
        return self::held($sheet, function (BusSheet $row, Business $business) use ($data) {
            $again = BusRound::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', strtolower($data['key']))->first();

            if ($again !== null) {
                return $again;
            }

            self::draft($business, $row);

            if ($row->rounds->count() >= (int) BusSettings::get('rounds_max')) {
                throw new BusException('rounds_max', [], 'round');
            }

            $route = $data['route_id'] === null ? null : (BusRoute::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->find($data['route_id']) ?? throw new BusException('route', [], 'route_id'));
            $round = new BusRound;
            $round->forceFill(['business_id' => $business->getKey(), 'bus_sheet_id' => $row->getKey(), 'position' => 1 + (int) $row->rounds->max('position'), 'bus_route_id' => $route?->getKey(), 'out_at' => $data['out_at'], 'in_at' => $data['in_at'], 'note' => $data['note'], 'form_key' => strtolower($data['key'])])->save();

            foreach ($data['fares'] as $fare) {
                self::ticket($row, $round, ['kind' => BusTicket::FARE, 'name' => $fare['name'], 'fare_paisa' => $fare['paisa'], 'count' => $fare['count'], 'amount_paisa' => $fare['count'] * $fare['paisa']]);
            }

            if ($data['sum'] > 0) {
                self::ticket($row, $round, ['kind' => BusTicket::SUM, 'count' => $data['count'], 'amount_paisa' => $data['sum']]);
            }

            BusCosts::follow($row);

            return $round;
        });
    }

    /** @throws BusException state */
    public static function dropRound(BusSheet $sheet, BusRound $round): void
    {
        self::held($sheet, function (BusSheet $row, Business $business) use ($round) {
            self::draft($business, $row);
            $row->rounds()->whereKey($round->getKey())->first()?->delete();
            BusCosts::follow($row);
        });
    }

    /**
     * Tickets torn from a book: first and last number, less what came back.
     *
     * @param  array{key: string, round_id: ?string, name: ?string, fare: int, series: ?string, first: int, last: int, returned: int}  $data
     *
     * @throws BusException state, book, book_long, book_back, book_sold
     */
    public static function book(BusSheet $sheet, array $data): BusTicket
    {
        return self::held($sheet, function (BusSheet $row, Business $business) use ($data) {
            $again = BusTicket::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', strtolower($data['key']))->first();

            if ($again !== null) {
                return $again;
            }

            self::draft($business, $row);
            $series = $data['series'] === null ? null : mb_strtoupper($data['series']);
            $many = $data['last'] - $data['first'] + 1;

            match (true) {
                $many < 1 => throw new BusException('book', [], 'last_no'),
                $many > (int) BusSettings::get('book_max') => throw new BusException('book_long', ['count' => Display::number((int) BusSettings::get('book_max'))], 'last_no'),
                $data['returned'] > $many => throw new BusException('book_back', [], 'returned'),
                default => null,
            };

            // Two buses at once: one after the other for the ticket books of a business.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['city_bus.book.'.$business->getKey()]);
            $sold = BusTicket::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', BusTicket::BOOK)->where('fare_paisa', $data['fare'])
                ->where(fn ($q) => $series === null ? $q->whereNull('series') : $q->where('series', $series))->where('first_no', '<=', $data['last'] - $data['returned'])
                // Given back unused, a ticket is sold on another day: only what is left of a stretch counts, and those are its first ones.
                ->whereRaw('last_no - returned >= ?', [$data['first']])->with('sheet.asset')->orderBy('created_at')->first();

            if ($sold !== null) {
                throw new BusException('book_sold', ['first' => Display::digits((string) $sold->first_no), 'last' => Display::digits((string) ($sold->last_no - $sold->returned)), 'where' => $sold->sheet->auditLabel()], 'first_no');
            }

            $round = $data['round_id'] === null ? null : ($row->rounds->firstWhere('id', $data['round_id']) ?? throw new BusException('round', [], 'round_id'));
            $sum = SheetMath::book($data['first'], $data['last'], $data['returned'], $data['fare']);
            $ticket = self::ticket($row, $round, ['kind' => BusTicket::BOOK, 'name' => $data['name'], 'fare_paisa' => $data['fare'], 'series' => $series, 'first_no' => $data['first'], 'last_no' => $data['last'], 'returned' => $data['returned'],
                'count' => $sum['count'], 'amount_paisa' => $sum['amount'], 'form_key' => strtolower($data['key'])]);
            BusCosts::follow($row);

            return $ticket;
        });
    }

    /** @throws BusException state */
    public static function dropTicket(BusSheet $sheet, BusTicket $ticket): void
    {
        self::held($sheet, function (BusSheet $row, Business $business) use ($ticket) {
            self::draft($business, $row);
            $row->tickets()->whereKey($ticket->getKey())->first()?->delete();
            BusCosts::follow($row);
        });
    }

    /** The money of that day was shared among the owners. */
    public static function shared(string $assetId, string $day): ?BusShare
    {
        return BusShare::query()->withoutGlobalScope('business')->standing()->where('asset_id', $assetId)->where('from_on', '<=', $day)->where('to_on', '>=', $day)->first();
    }

    /** The bus of a sheet, locked. */
    public static function lock(string $assetId): Asset
    {
        return Asset::query()->withoutGlobalScope('business')->whereKey($assetId)->lockForUpdate()->firstOrFail();
    }

    // ------------------------------------------------------------------ steps

    /**
     * Crew, the one sum of the day, costs and cash.
     *
     * @param  array<string, mixed>  $data  driver_id (auto, null, id), conductor and helper (party_id, name, mobile), rounds, sum, count (tickets), costs (BusCosts::rows), fuel_fill_id, handed (null = not counted yet), account_id, short_to, over_to, diff_reason, note
     */
    private static function fill(Business $business, BusSheet $row, array $data): void
    {
        // Another business's account must not even stand on a draft.
        if (($data['account_id'] ?? null) !== null && ! MoneyAccounts::query($business)->whereKey($data['account_id'])->exists()) {
            throw new BusException('account', [], 'account_id');
        }

        $row->forceFill([
            'driver_id' => self::driver($business, $row, $data['driver_id'] ?? null), 'conductor_id' => self::crew($business, (array) ($data['conductor'] ?? []), 'conductor_id'), 'helper_id' => self::crew($business, (array) ($data['helper'] ?? []), 'helper_id'),
            'rounds_typed' => $data['rounds'] ?? null, 'handed_paisa' => $data['handed'] ?? null, 'account_id' => $data['account_id'] ?? null, 'short_to' => $data['short_to'] ?? BusSheet::CONDUCTOR, 'over_to' => $data['over_to'] ?? BusSheet::INCOME,
            'diff_reason' => $data['diff_reason'] ?? null, 'note' => $data['note'] ?? null,
        ])->save();

        $row->tickets()->where('kind', BusTicket::SUM)->whereNull('bus_round_id')->delete();

        if (($data['sum'] ?? 0) > 0) {
            self::ticket($row, null, ['kind' => BusTicket::SUM, 'count' => $data['count'] ?? null, 'amount_paisa' => $data['sum']]);
        }

        $row->costs()->delete();
        $fill = $data['fuel_fill_id'] ?? null;

        if ($fill !== null) {
            $found = Str::isUuid($fill) ? FuelFill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('asset_id', $row->asset_id)->where('filled_on', $row->day->toDateString())->with('voucher')->find($fill) : null;
            $found?->mayLink() || throw new BusException('fill', [], 'fuel_fill_id');
        }

        foreach (BusCosts::rows((array) ($data['costs'] ?? []), $fill) as $cost) {
            (new BusCost)->forceFill($cost + ['business_id' => $business->getKey(), 'bus_sheet_id' => $row->getKey()])->save();
        }

        BusCosts::follow($row);
    }

    /** Into the books. @throws BusException empty, handed, account, diff, conductor_needed, diff_reason, fuel_double, shared */
    private static function post(Business $business, BusSheet $row, array $data, string $userId): void
    {
        $day = $row->day->toDateString();
        $sum = SheetMath::of($row);

        if (self::shared((string) $row->asset_id, $day) !== null) {
            throw new BusException('shared', [], 'day');
        }
        if ($sum['tickets'] === 0 && $sum['costs'] === 0) {
            throw new BusException('empty', [], 'sum');
        }
        if ($sum['handed'] === null) {
            throw new BusException('handed', ['amount' => Money::signed($sum['expected'])], 'handed');
        }

        $fuel = SheetMath::cost($row, 'fuel');

        if ($fuel !== null && $fuel->fuel_fill_id === null && ! ($data['fuel_ok'] ?? false) && ($there = BusCosts::elsewhere($row)) !== []) {
            throw new BusException('fuel_double', ['what' => implode('; ', $there)], 'fuel_ok');
        }

        $diff = (int) $sum['diff'];
        $party = $row->cashParty();

        if ($diff !== 0 && ! ($data['diff_ok'] ?? false)) {
            throw new BusException($diff < 0 ? 'diff_short' : ($sum['expected'] < 0 ? 'diff_costs' : 'diff_over'), ['amount' => Money::show($diff), 'expected' => Money::signed($sum['expected'])], 'diff_ok');
        }

        $lines = array_values(BusCosts::lines($business, $row));
        $account = fn (string $code) => (string) SystemAccounts::ensure($business, $code)->getKey();
        $add = function (string $side, string $accountId, int $amount, string $word, ?string $who = null) use (&$lines, $row) {
            $amount > 0 && $lines[] = ['line_kind' => 'account', 'side' => $side, 'account_id' => $accountId, 'amount_paisa' => $amount, 'description' => __('city_bus.lines.'.$word, [], 'bn'), 'party_id' => $who, 'asset_id' => $who === null ? (string) $row->asset_id : null];
        };
        $needsAccount = $sum['handed'] > 0 || ($sum['expected'] < 0 && $row->over_to !== BusSheet::CONDUCTOR);

        if ($needsAccount && $row->account_id === null) {
            throw new BusException('account', [], 'account_id');
        }

        $add('credit', $account(BusSettings::INCOME), $sum['tickets'], 'tickets');
        $add('debit', (string) $row->account_id, $sum['handed'], 'cash');
        $who = null;

        if ($diff < 0 && $row->short_to === BusSheet::LET_OFF) {
            if (mb_strlen(trim((string) $row->diff_reason)) < (int) BusSettings::get('reason_min')) {
                throw new BusException('diff_reason', [], 'diff_reason');
            }

            $add('debit', $account(BusSettings::LET_OFF), -$diff, 'let_off');
        } elseif ($diff < 0) {
            $who = $party ?? throw new BusException('conductor_needed', [], 'conductor_id');
            $add('debit', $account(BusSettings::DUE), -$diff, 'short', $who);
        } elseif ($diff > 0 && $row->over_to === BusSheet::CONDUCTOR) {
            $who = $party ?? throw new BusException('conductor_needed', [], 'conductor_id');
            $add('credit', $account(BusSettings::DUE), $diff, $sum['expected'] < 0 ? 'own_money' : 'over_due', $who);
        } elseif ($diff > 0) {
            // Costs above the tickets were paid out of the account; what came above what was expected is income.
            $out = min($diff, max(0, -$sum['expected']));
            $add('credit', (string) $row->account_id, $out, 'added');
            $add('credit', $account(BusSettings::INCOME), $diff - $out, 'over');
        }

        $voucher = Vouchers::create($business, 'bus_day', [
            'voucher_date' => $day, 'asset_id' => (string) $row->asset_id, 'party_id' => $who,
            'notes' => mb_substr(Vehicles::label($row->asset).($row->shift === 'full' ? '' : ', '.__('city_bus.shifts.'.$row->shift, [], 'bn')).(blank($row->diff_reason) || $diff === 0 ? '' : ', '.$row->diff_reason), 0, 200), 'meta' => ['bus_sheet_id' => (string) $row->getKey()],
        ], $lines, $userId);

        $row->forceFill(['state' => BusSheet::CLOSED, 'voucher_id' => $voucher->getKey(), 'diff_paisa' => $diff, 'closed_at' => now(), 'closed_by' => $userId])->save();
        $row->setRelation('voucher', $voucher);

        if ($fuel?->fuel_fill_id !== null) {
            $fill = FuelFill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['asset', 'voucher'])->findOrFail($fuel->fuel_fill_id);
            $line = $voucher->lines->first(fn ($l) => ($l->meta['cost'] ?? null) === 'fuel');
            Fills::link($fill, (string) $line?->getKey(), $userId);
        }

        Audit::record('transport.city_bus.sheet.closed', $row, summary: self::said('closed', $row), meta: ['tickets_paisa' => $sum['tickets'], 'costs_paisa' => $sum['costs'], 'handed_paisa' => $sum['handed'], 'diff_paisa' => $diff, 'voucher' => $voucher->number], business: $business);
    }

    /** @param array<string, mixed> $values */
    private static function ticket(BusSheet $row, ?BusRound $round, array $values): BusTicket
    {
        $ticket = new BusTicket;
        $ticket->forceFill($values + ['business_id' => $row->business_id, 'bus_sheet_id' => $row->getKey(), 'bus_round_id' => $round?->getKey()])->save();

        return $ticket;
    }

    private static function held(BusSheet $sheet, Closure $do): mixed
    {
        return DB::transaction(function () use ($sheet, $do) {
            $asset = Readings::lock($sheet->asset);
            $row = BusSheet::query()->withoutGlobalScope('business')->whereKey($sheet->getKey())->lockForUpdate()->with(['driver', 'rounds', 'tickets', 'costs', 'voucher'])->firstOrFail()->setRelation('asset', $asset);

            return $do($row, Business::query()->findOrFail($row->business_id));
        });
    }

    /** @throws BusException state, and those of a day that is over */
    private static function draft(Business $business, BusSheet $row): void
    {
        $row->isDraft() || throw new BusException('state');
        BusSettings::mustBeOpen($business, $row->day->toDateString());
    }

    /** @throws BusException vehicle, closed */
    private static function bus(Business $business, string $id): Asset
    {
        $asset = Str::isUuid($id) ? Asset::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->ofType(Vehicles::TYPE)->whereKey($id)->lockForUpdate()->first() : null;
        $asset ?? throw new BusException('vehicle', [], 'asset_id');

        return $asset->isActive() ? $asset : throw new BusException('gone', ['bus' => Vehicles::label($asset)], 'asset_id');
    }

    /** One sheet for a bus in a shift; a whole day is both shifts. @throws BusException taken */
    private static function free(Asset $asset, string $day, string $shift): void
    {
        $other = BusSheet::query()->withoutGlobalScope('business')->where('asset_id', $asset->getKey())->where('day', $day)->get()->first(fn (BusSheet $s) => DutyMath::sameShift($s->shift, $shift));

        if ($other !== null) {
            throw new BusException('taken', ['bus' => Vehicles::label($asset), 'day' => Display::date($other->day), 'shift' => __('city_bus.shifts.'.$other->shift)], 'day');
        }
        if (self::shared((string) $asset->getKey(), $day) !== null) {
            throw new BusException('shared', [], 'day');
        }
    }

    /** auto: the driver on duty in that shift. */
    private static function driver(Business $business, BusSheet $row, ?string $id): ?string
    {
        if ($id === 'auto') {
            return self::onDuty((string) $business->getKey(), (string) $row->asset_id, $row->day->toDateString(), $row->shift);
        }

        if ($id === null) {
            return null;
        }

        return Str::isUuid($id) && Driver::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($id)->exists() ? $id : throw new BusException('driver', [], 'driver_id');
    }

    public static function onDuty(string $businessId, string $assetId, string $day, string $shift): ?string
    {
        $duties = Duties::on($businessId, $day)->filter(fn (VehicleDuty $d) => (string) $d->asset_id === $assetId && DutyMath::sameShift($d->shift, $shift))->values();

        // Two shifts on one sheet of the whole day: nobody can say which of the two.
        return $duties->pluck('driver_id')->unique()->count() === 1 ? (string) $duties->first()->driver_id : null;
    }

    /** @param array{party_id?: ?string, name?: ?string, mobile?: ?string} $who */
    private static function crew(Business $business, array $who, string $field): ?string
    {
        if (blank($who['party_id'] ?? null) && blank($who['name'] ?? null) && blank($who['mobile'] ?? null)) {
            return null;
        }

        $party = (string) ($who['party_id'] ?? '');

        // Who drives, or works here under another role, stays what he is.
        if (Str::isUuid($party) && ($known = BusPeople::one((string) $business->getKey(), $party)) !== null) {
            return $known;
        }

        return (string) TripPeople::find($business, $who, 'worker', $field)->getKey();
    }

    private static function said(string $what, BusSheet $row): string
    {
        return (string) __('city_bus.audit.'.$what, ['sheet' => $row->auditLabel()], 'bn');
    }
}
