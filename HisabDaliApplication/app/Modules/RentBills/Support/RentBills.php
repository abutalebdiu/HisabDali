<?php

namespace App\Modules\RentBills\Support;

use App\Models\Business;
use App\Modules\MessMoney\Support\Months;
use App\Modules\Properties\Support\Houses;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentBills\Models\RentBill;
use App\Modules\RentMoney\Support\RentBooks;
use App\Modules\RentMoney\Support\RentEntries;
use App\Modules\RentRepairs\Support\Repairs;
use App\Modules\Tenants\Models\RentTenancy;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M55.03 The only writer of rent_bills. Each bill has a voucher (rent_bill,
 * RentMoney\Support\RentEntries), and its sum is the sum of that voucher.
 * Nothing owed is kept: what a tenant owes comes from the books, and that sum
 * is laid over the bills here, so money pays the oldest one first. Nothing is
 * made by itself. The change log names unit and month, never a sum or a
 * person. Added by hand (batch 34).
 */
final class RentBills
{
    // ------------------------------------------------------------------ reading

    /** @return Builder<RentBill> */
    public static function query(Business $business): Builder
    {
        return RentBill::query()->withoutGlobalScope('business')->where('rent_bills.business_id', $business->getKey());
    }

    public static function find(Business $business, string $id): ?RentBill
    {
        return Str::isUuid($id) ? self::query($business)->with(['voucher', 'tenancy.party', 'tenancy.unit.house'])->find($id) : null;
    }

    /** Bills of a tenant that stand, the last one first. @return Collection<int, RentBill> */
    public static function of(RentTenancy $tenancy, ?int $most = null): Collection
    {
        return RentBill::query()->withoutGlobalScope('business')->where('tenancy_id', $tenancy->getKey())->live()->with('voucher')->orderByDesc('month')->orderByDesc('created_at')->when($most !== null, fn ($q) => $q->limit($most))->get();
    }

    /**
     * Months ('Y-m') without a bill up to that day, the oldest first. They
     * count from the month the tenant came or was written here, whichever is
     * later: what stood before is in the start of the account. A bill of an
     * earlier month moves that back.
     *
     * @return list<string>
     */
    public static function missing(RentTenancy $tenancy, string $until): array
    {
        $there = RentBill::query()->withoutGlobalScope('business')->where('tenancy_id', $tenancy->getKey())->live()->where('kind', RentBill::MONTH)->orderBy('month')->pluck('month')->all();

        return self::gaps($tenancy, $there, $until);
    }

    /**
     * Bills with something still to be paid, the oldest first. Money is laid
     * over them from the oldest one on; what is owed beyond them stood before
     * (see account()).
     *
     * @return list<array{bill: RentBill, month: string, paisa: int, left: int, day: string}>
     */
    public static function open(RentTenancy $tenancy): array
    {
        return self::account($tenancy)['open'];
    }

    /** @return array{due: int, before: int, open: list<array{bill: RentBill, month: string, paisa: int, left: int, day: string}>} due below 0 = paid ahead */
    public static function account(RentTenancy $tenancy): array
    {
        $bills = RentBill::query()->withoutGlobalScope('business')->whereIn('tenancy_id', RentTenancy::query()->withoutGlobalScope('business')->where('unit_id', $tenancy->unit_id)->where('party_id', $tenancy->party_id)->select('id'))->live()->with('voucher')->get();

        return self::laid(RentBooks::due($tenancy), $bills);
    }

    /** The accounts of everybody who owes or paid ahead. @return array<string, array{due: int, before: int, open: list<array<string, mixed>>}> by RentBooks::key() */
    public static function accounts(Business $business): array
    {
        $dues = RentBooks::dues($business);
        $bills = $dues === [] ? collect() : self::query($business)->live()->with('voucher')->join('rent_tenancies as t', 't.id', '=', 'rent_bills.tenancy_id')->whereIn('t.party_id', array_unique(array_map(fn ($k) => explode('|', $k)[0], array_keys($dues))))
            ->select('rent_bills.*', DB::raw("t.party_id || '|' || t.unit_id as account_key"))->get()->groupBy('account_key');

        return collect($dues)->map(fn (int $due, string $key) => self::laid($due, $bills[$key] ?? collect()))->all();
    }

    // ------------------------------------------------------------------ writing

    /**
     * One bill. A form sent twice (form_key) makes it once.
     *
     * @param  array<string, mixed>  $data  lines (Proposal::ready or ::filled), less, less_words, words, due_on, day, form_key
     *
     * @throws RentException month, month_later, not_here, there, reading_there, nothing
     */
    public static function make(RentTenancy $tenancy, string $month, array $data, string $userId, string $kind = RentBill::MONTH): RentBill
    {
        return DB::transaction(function () use ($tenancy, $month, $data, $userId, $kind) {
            [$business, $tenancy] = self::fresh($tenancy);
            $key = isset($data['form_key']) ? strtolower((string) $data['form_key']) : null;

            if ($key !== null && ($done = self::query($business)->where('form_key', $key)->first()) !== null) {
                return $done;
            }

            preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month) === 1 || throw self::no('month', [], 'month');
            $month > substr(RentSettings::today(), 0, 7) && throw self::no('month_later', [], 'month');

            if ($kind === RentBill::MONTH) {
                Proposal::lives($tenancy, $month) || throw self::no('not_here', ['month' => Months::label($month)], 'month');
                RentBill::query()->withoutGlobalScope('business')->where('tenancy_id', $tenancy->getKey())->where('month', $month)->where('kind', RentBill::MONTH)->live()->exists() && throw self::no('there', ['month' => Months::label($month)], 'month');
            }

            $lines = self::checked($tenancy, $data['lines'] ?? [], null);
            $id = (new RentBill)->newUniqueId();
            $voucher = RentEntries::bill($tenancy, self::forBooks($lines, $month), ['day' => $data['day'] ?? Proposal::day($month), 'meta' => ['rent_bill_id' => $id, 'month' => $month]], $userId);
            $bill = new RentBill;
            $bill->forceFill(['id' => $id, 'business_id' => $business->getKey(), 'tenancy_id' => $tenancy->getKey(), 'month' => $month, 'kind' => $kind, 'voucher_id' => $voucher->getKey(), 'due_on' => $data['due_on'] ?? $voucher->voucher_date->toDateString(), 'form_key' => $key, 'created_by' => $userId]);
            self::fill($bill, $lines, $data);
            $bill->save();
            self::mark($bill, $lines);
            self::log('made', $bill->setRelation('tenancy', $tenancy)->setRelation('voucher', $voucher));

            return $bill;
        });
    }

    /**
     * The bill made again with other lines. Once money lies on it a reason is
     * asked for; the old voucher stays in the history.
     *
     * @param  array<string, mixed>  $data  as make()
     *
     * @throws RentException undone, why, reading_there, nothing
     */
    public static function change(RentBill $bill, array $data, ?string $reason, string $userId): RentBill
    {
        return DB::transaction(function () use ($bill, $data, $reason, $userId) {
            [, $tenancy, $row] = self::row($bill);
            blank($reason) && self::paidOn($row) > 0 && throw self::no('why', [], 'reason');
            $lines = self::checked($tenancy, $data['lines'] ?? [], $row);
            $voucher = RentBillKeeper::again(fn () => RentEntries::rebill($row->voucher, $tenancy, self::forBooks($lines, $row->month), ['day' => $data['day'] ?? $row->voucher->voucher_date->toDateString(), 'meta' => ['rent_bill_id' => (string) $row->getKey(), 'month' => $row->month]], blank($reason) ? (string) __('rent_bills.reasons.again', [], 'bn') : $reason, $userId));
            $row->forceFill(['voucher_id' => $voucher->getKey(), 'due_on' => $data['due_on'] ?? $row->due_on->toDateString()]);
            self::fill($row, $lines, $data);
            $row->save();
            class_exists(Repairs::class) && Repairs::freed((string) $row->getKey(), array_values(array_filter(array_column($lines, 'repair'))));
            self::mark($row, $lines);
            self::log('changed', $row->setRelation('voucher', $voucher));

            return $row;
        });
    }

    /** Taken back; the month can be billed again (RentBillKeeper). @throws RentException undone */
    public static function undo(RentBill $bill, string $reason, string $userId): void
    {
        DB::transaction(function () use ($bill, $reason, $userId) {
            [, , $row] = self::row($bill);
            RentEntries::undo($row->voucher, $reason, $userId);
            self::log('undone', $row);
        });
    }

    /** For MeterReadings::delete(): does this reading stand on a bill? */
    public static function holdsReading(string $businessId, string $readingId): bool
    {
        return RentBill::query()->withoutGlobalScope('business')->where('business_id', $businessId)->live()->whereJsonContains('readings', $readingId)->exists();
    }

    /** How much of a bill is paid. */
    public static function paidOn(RentBill $bill): int
    {
        $open = collect(self::open($bill->tenancy))->first(fn (array $o) => $o['bill']->is($bill));

        return $bill->paisa() - (int) ($open['left'] ?? 0);
    }

    /**
     * The bill of this month with the rent of the whole month, for somebody who is about to move within it (batch 51).
     *
     * @return array{bill: RentBill, rent: int, day: int}|null rent of the month and of one day, in paisa
     */
    public static function wholeMonth(RentTenancy $tenancy): ?array
    {
        $month = substr(RentSettings::today(), 0, 7);
        $bill = RentBill::query()->withoutGlobalScope('business')->where('tenancy_id', $tenancy->getKey())->where('month', $month)->where('kind', RentBill::MONTH)->live()->first();
        $rent = $bill === null ? null : collect($bill->content()['lines'])->firstWhere('kind', 'rent');

        return $rent === null || isset($rent['days']) ? null : ['bill' => $bill, 'rent' => (int) $rent['paisa'], 'day' => (int) round($rent['paisa'] / CarbonImmutable::parse($month.'-01')->daysInMonth)];
    }

    /** What a line of a bill is called, in the language of the page or the paper. @param array<string, mixed> $line */
    public static function called(array $line, ?string $lang = null): string
    {
        return (string) ($line['words'] ?? __('rent_bills.lines.'.$line['kind'], [], $lang));
    }

    /** The owner's account is deleted and the business closed with it: words and sums of the bills, charges and messages go; the books stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');

        foreach (['rent_messages', 'rent_sms_yes', 'rent_bills', 'rent_charges'] as $table) {
            DB::table($table)->whereIn('business_id', clone $closed)->delete();
        }
    }

    // ------------------------------------------------------------------ steps

    /** @param list<string> $there months with a bill, the oldest first @return list<string> */
    private static function gaps(RentTenancy $tenancy, array $there, string $until): array
    {
        $first = max($tenancy->from_on->format('Y-m'), $tenancy->created_at?->timezone('Asia/Dhaka')->format('Y-m') ?? '');
        // Written after he left: the last month is still asked for.
        $last = min(substr($until, 0, 7), $tenancy->until_on?->format('Y-m') ?? '9999-12');
        $first = min(array_filter([$first, $tenancy->until_on === null ? null : $last, $there[0] ?? null]));
        $there = array_flip($there);
        $out = [];

        for ($day = CarbonImmutable::parse($first.'-01'); ($month = $day->format('Y-m')) <= $last; $day = $day->addMonth()) {
            isset($there[$month]) || $out[] = $month;
        }

        return $out;
    }

    /** What is owed belongs to the newest bills, since money paid the oldest first. @param Collection<int, RentBill> $bills @return array{due: int, before: int, open: list<array{bill: RentBill, month: string, paisa: int, left: int, day: string}>} */
    private static function laid(int $due, Collection $bills): array
    {
        $rest = max(0, $due);
        $open = [];

        foreach ($bills->sortByDesc(fn (RentBill $b) => [$b->due_on->toDateString(), $b->month, (string) $b->created_at]) as $bill) {
            if ($rest === 0) {
                break;
            }

            $left = min($rest, $bill->paisa());
            $rest -= $left;
            $left > 0 && array_unshift($open, ['bill' => $bill, 'month' => $bill->month, 'paisa' => $bill->paisa(), 'left' => $left, 'day' => $bill->due_on->toDateString()]);
        }

        return ['due' => $due, 'before' => $rest, 'open' => $open];
    }

    /** No reading is charged twice. @param list<array<string, mixed>> $lines @return list<array<string, mixed>> */
    private static function checked(RentTenancy $tenancy, array $lines, ?RentBill $own): array
    {
        $lines === [] && throw self::no('nothing', [], 'lines');

        foreach (array_filter(array_column($lines, 'reading')) as $reading) {
            RentBill::query()->withoutGlobalScope('business')->where('business_id', $tenancy->business_id)->live()->whereJsonContains('readings', $reading)->when($own !== null, fn ($q) => $q->whereKeyNot($own->getKey()))->when($tenancy->shared, fn ($q) => $q->where('tenancy_id', $tenancy->getKey()))->exists()
                && throw self::no('reading_there', [], 'lines');
        }

        return array_values($lines);
    }

    /** @param list<array<string, mixed>> $lines @return list<array{kind: string, paisa: int, words: string}> */
    private static function forBooks(array $lines, string $month): array
    {
        return array_map(fn (array $l) => ['kind' => (string) $l['kind'], 'paisa' => (int) $l['paisa'], 'words' => mb_substr(self::called($l, 'bn').', '.Months::label($month), 0, 200)], $lines);
    }

    /** @param list<array<string, mixed>> $lines @param array<string, mixed> $data */
    private static function fill(RentBill $bill, array $lines, array $data): void
    {
        $bill->data = Houses::pack(['lines' => $lines, 'less' => (int) ($data['less'] ?? 0) ?: null] + Houses::clean(['less_words' => $data['less_words'] ?? null, 'words' => $data['words'] ?? null]));
        $bill->readings = array_values(array_filter(array_column($lines, 'reading'))) ?: null;
    }

    /** @param list<array<string, mixed>> $lines */
    private static function mark(RentBill $bill, array $lines): void
    {
        $repairs = array_values(array_filter(array_column($lines, 'repair')));
        $repairs !== [] && class_exists(Repairs::class) && Repairs::billed($repairs, (string) $bill->getKey(), collect($lines)->whereNotNull('repair')->pluck('paisa', 'repair')->map(fn ($p) => (int) $p)->all());
    }

    /** @return array{0: Business, 1: RentTenancy} */
    private static function fresh(RentTenancy $tenancy): array
    {
        $business = Business::query()->findOrFail($tenancy->business_id);
        RentSettings::lock($business);

        return [$business, RentTenancy::query()->withoutGlobalScope('business')->with(['unit.house', 'party'])->whereKey($tenancy->getKey())->lockForUpdate()->firstOrFail()];
    }

    /** @return array{0: Business, 1: RentTenancy, 2: RentBill} */
    private static function row(RentBill $bill): array
    {
        [$business, $tenancy] = self::fresh($bill->tenancy);
        $row = RentBill::query()->withoutGlobalScope('business')->with('voucher')->whereKey($bill->getKey())->lockForUpdate()->firstOrFail();
        $row->isLive() || throw self::no('undone');

        return [$business, $tenancy, $row->setRelation('tenancy', $tenancy)];
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values = [], string $field = 'form'): RentException
    {
        return new RentException($reason, $values, $field, 'rent_bills');
    }

    private static function log(string $what, RentBill $bill): void
    {
        Audit::record('home.rent.bill.'.$what, $bill, summary: __('rent_bills.audit.'.$what, ['unit' => $bill->tenancy->unit?->fullLabel(), 'month' => Display::digits($bill->month)], 'bn'), meta: ['month' => $bill->month, 'kind' => $bill->kind, 'voucher_id' => (string) $bill->voucher_id], business: (string) $bill->business_id);
    }
}
