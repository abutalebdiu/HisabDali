<?php

namespace App\Modules\HomeSavings\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Operation;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\HomeSavings\Models\HomeSaving;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Operations\Support\Operations;
use App\Modules\Vouchers\Support\OpeningBalances;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M52.03 The only writer of home_savings: a DPS, FDR, savings certificate or
 * goal of a home, beside an operation of type home_saving. What was put away,
 * what it earned and what was kept back is every line of the ledger with that
 * operation; nothing of it is stored. Money goes in by pay() (voucher HJ) and
 * comes out by back() (voucher HO), always as the paper of the bank says:
 * the software works out no profit, no tax and no charge.
 *
 * For other parts: figures(). Added by hand (batch 32).
 */
final class Savings
{
    /** What is put away. */
    public const ACCOUNT = '1510';

    public const PROFIT = '4987';

    public const TAX = '5973';

    public const CHARGE = '5220';

    public const OPENING = '3030';

    /** Voucher types with the money of a saving. */
    public const VOUCHERS = ['home_saving', 'home_saving_back'];

    /** Ways money comes out: a part, all of it (at the end or early), the profit alone, renewed with or without the profit added. */
    public const WAYS = ['part', 'all', 'profit', 'renew'];

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    public static function query(Business $business): Builder
    {
        return HomeSaving::query()->withoutGlobalScope('business')->where('home_savings.business_id', $business->getKey())->with('operation');
    }

    /**
     * What stands in each saving on a day (today when null), from the ledger lines with its operation_id: held is what is put away in it,
     * profit what it earned so far before tax, tax what was kept back. Every saving that was not dropped, the finished ones too (held 0).
     *
     * @return list<array{saving: HomeSaving, kind: string, held: int, profit: int, tax: int}>
     */
    public static function figures(Business $business, ?string $asOf = null): array
    {
        $rows = self::query($business)->whereHas('operation', fn ($o) => $o->where('status', '!=', HomeSaving::CANCELLED))->orderBy('home_savings.until_on')->orderBy('home_savings.created_at')->get();
        $sums = self::sums((string) $business->getKey(), $rows->modelKeys(), $asOf);

        return $rows->map(fn (HomeSaving $s) => ['saving' => $s, 'kind' => (string) $s->kind] + $sums[(string) $s->getKey()])->values()->all();
    }

    /** @param list<string> $ids @return array<string, array{held: int, profit: int, tax: int}> paisa by saving, with one question */
    public static function sums(string $businessId, array $ids, ?string $asOf = null): array
    {
        $out = array_fill_keys($ids, ['held' => 0, 'profit' => 0, 'tax' => 0]);
        $rows = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->whereIn('l.operation_id', $ids)
            ->whereIn('a.code', [self::ACCOUNT, self::PROFIT, self::TAX])->where('l.is_closing', false)->where('l.entry_date', '<=', $asOf ?? self::today())
            ->groupBy('l.operation_id', 'a.code')->selectRaw('l.operation_id, a.code, sum(l.debit - l.credit) as paisa')->get();

        foreach ($rows as $row) {
            [$key, $sign] = [self::ACCOUNT => ['held', 1], self::PROFIT => ['profit', -1], self::TAX => ['tax', 1]][$row->code];
            $out[(string) $row->operation_id][$key] = $sign * (int) $row->paisa;
        }

        return $out;
    }

    public static function held(HomeSaving $saving, ?string $asOf = null): int
    {
        return self::sums((string) $saving->business_id, [(string) $saving->getKey()], $asOf)[(string) $saving->getKey()]['held'];
    }

    /** The first day an opening is written on: the end of last month, or the first day of the saving when that is later. */
    public static function openingDay(string $from): string
    {
        return min(self::today(), max($from, OpeningBalances::defaultDate()));
    }

    /**
     * @param  array<string, mixed>  $data  kind, from_on, until_on, pay_freq, pay_from and HomeSaving::CONTENT; for a new one form_key,
     *                                      already_paisa (was in it before HisabDali) with already_on, first_paisa (put in now) with first_on and account_id
     *
     * @throws HomeException until, pay_from, over
     */
    public static function save(Business $business, ?HomeSaving $saving, array $data, string $userId): HomeSaving
    {
        return DB::transaction(function () use ($business, $saving, $data, $userId) {
            if ($saving === null) {
                $business = Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();

                if (filled($data['form_key'] ?? null) && ($old = self::query($business)->where('form_key', $data['form_key'])->first()) !== null) {
                    return $old;
                }
            }

            $days = [];
            foreach (['from_on', 'until_on', 'pay_freq', 'pay_from'] as $key) {
                $days[$key] = filled($data[$key] ?? null) ? (string) $data[$key] : null;
            }
            $days['pay_from'] = $days['pay_freq'] === null ? null : $days['pay_from'];
            in_array($data['kind'], HomeSaving::DATED, true) && $days['until_on'] === null && throw new HomeException('until_needed', [], 'until_on');
            $days['until_on'] !== null && $days['until_on'] < $days['from_on'] && throw new HomeException('until', ['date' => self::day($days['from_on'])], 'until_on');
            $days['pay_freq'] !== null && $days['pay_from'] === null && throw new HomeException('pay_from', [], 'pay_from');
            $days['pay_from'] !== null && ($days['pay_from'] < $days['from_on'] || ($days['until_on'] !== null && $days['pay_from'] > $days['until_on'])) && throw new HomeException('pay_day', [], 'pay_from');
            $content = json_encode(array_filter(array_intersect_key($data, array_flip(HomeSaving::CONTENT)), fn ($v) => $v !== null && $v !== ''), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

            if ($saving !== null) {
                $row = self::lock($saving);
                $row->isActive() || throw new HomeException('over', ['state' => $row->stateLabel()]);
                $before = self::open($row);
                $words = $row->data !== $content;
                $row->forceFill($days + ['kind' => $data['kind'], 'data' => $content])->save();
                self::title($row);
                SavingDays::apply($row, $userId);
                $changes = Audit::compare($before, self::open($row));
                // That something private changed is told, never what.
                ($changes !== [] || $words) && Audit::record('home.personal.saving.updated', $row, summary: __('home_savings.audit.updated', ['name' => $row->auditLabel()], 'bn'), changes: $changes, business: $business);

                return $row;
            }

            $operation = Operations::create($business, Operation::HOME_SAVING, ['title' => (string) __('home_savings.kinds.'.$data['kind'], [], 'bn'), 'planned_start_on' => $days['from_on'], 'planned_end_on' => $days['until_on']], $userId);
            $row = (new HomeSaving)->forceFill($days + ['id' => $operation->getKey(), 'operation_id' => $operation->getKey(), 'business_id' => $business->getKey(), 'kind' => $data['kind'], 'data' => $content, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId]);
            $row->save();
            $row->setRelation('operation', $operation);
            Audit::record('home.personal.saving.created', $row, summary: __('home_savings.audit.created', ['name' => $row->auditLabel()], 'bn'), changes: Audit::compare([], self::open($row)), business: $business);

            if ((int) ($data['already_paisa'] ?? 0) > 0) {
                self::write($business, $row, 'home_saving', (string) (($data['already_on'] ?? null) ?: self::openingDay($days['from_on'])), ['way' => 'opening'], [self::line($business, self::ACCOUNT, 'debit', (int) $data['already_paisa'])], null, null, $userId);
            }

            if ((int) ($data['first_paisa'] ?? 0) > 0) {
                filled($data['account_id'] ?? null) || throw new HomeException('account', [], 'account_id');
                self::write($business, $row, 'home_saving', (string) (($data['first_on'] ?? null) ?: self::today()), ['way' => 'pay'],
                    [self::line($business, self::ACCOUNT, 'debit', (int) $data['first_paisa']), self::money((string) $data['account_id'], (int) $data['first_paisa'])], null, null, $userId);
            }

            SavingDays::apply($row, $userId);

            return $row;
        });
    }

    /**
     * Money goes in.
     *
     * @param  array<string, mixed>  $data  amount_paisa, day, account_id, for_day (which instalment it is, empty = none), words, form_key
     *
     * @throws HomeException over, before, written
     */
    public static function pay(HomeSaving $saving, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($saving, $data, $userId) {
            $row = self::lock($saving);
            $business = self::business($row);

            if (($old = self::sent($business, $data)) !== null) {
                return $old;
            }

            $row->isActive() || throw new HomeException('over', ['state' => $row->stateLabel()]);
            $data['day'] < $row->from_on->toDateString() && throw new HomeException('before', ['date' => Display::date($row->from_on)], 'day');
            $for = filled($data['for_day'] ?? null) ? (string) $data['for_day'] : null;

            if ($for !== null) {
                $open = SavingDays::open($row, self::today());
                in_array($for, [...$open['missing'], $open['next']], true) || throw new HomeException('written', [], 'for_day');
            }

            $amount = (int) $data['amount_paisa'];
            $voucher = self::write($business, $row, 'home_saving', (string) $data['day'], array_filter(['way' => 'pay', 'for_day' => $for]),
                [self::line($business, self::ACCOUNT, 'debit', $amount), self::money((string) $data['account_id'], $amount)], $data['words'] ?? null, $data['form_key'] ?? null, $userId);
            SavingDays::sync($row);

            return $voucher;
        });
    }

    /**
     * Money comes out, as the paper of the bank says. The profit may be left empty: then it is what came more than the principal.
     *
     * @param  array<string, mixed>  $data  way (WAYS), day, principal_paisa (part), profit_paisa, tax_paisa, charge_paisa, got_paisa, account_id, until_on (renew), words, form_key
     * @return Voucher|null null when it was renewed and no money moved
     *
     * @throws HomeException over, before, nothing, later, more, sums, profit, got, account, until_new
     */
    public static function back(HomeSaving $saving, array $data, string $userId): ?Voucher
    {
        return DB::transaction(function () use ($saving, $data, $userId) {
            $row = self::lock($saving);
            $business = self::business($row);

            if (($old = self::sent($business, $data)) !== null) {
                return $old;
            }

            $row->isActive() || throw new HomeException('over', ['state' => $row->stateLabel()]);
            $way = (string) $data['way'];
            $day = (string) $data['day'];
            $day < $row->from_on->toDateString() && throw new HomeException('before', ['date' => Display::date($row->from_on)], 'day');
            [$got, $tax, $charge] = array_map(fn (string $k) => (int) ($data[$k] ?? 0), ['got_paisa', 'tax_paisa', 'charge_paisa']);
            // What is there on that day, and still there now.
            $held = min(self::held($row, $day), self::held($row));
            $principal = ['part' => (int) ($data['principal_paisa'] ?? 0), 'all' => $held][$way] ?? 0;
            $held <= 0 && throw new HomeException('nothing');
            // Money put in after that day would be told as profit and stay behind in a finished saving.
            $way === 'all' && $held < self::held($row) && throw new HomeException('later', [], 'day');
            $way === 'part' && $principal <= 0 && throw new HomeException('principal', [], 'principal');
            $principal > $held && throw new HomeException('more', ['held' => Money::show($held)], 'principal');
            $typed = filled($data['profit_paisa'] ?? null) ? (int) $data['profit_paisa'] : null;
            $profit = $typed ?? max(0, $got + $tax + $charge - $principal);
            $added = $way === 'renew' ? $profit - $tax - $charge - $got : 0;
            $until = filled($data['until_on'] ?? null) ? (string) $data['until_on'] : null;

            if ($way === 'renew') {
                ($until === null || $until <= $day) && throw new HomeException('until_new', [], 'until_on');
                $added < 0 && throw new HomeException('sums_renew', ['profit' => Money::show($profit), 'out' => Money::show($got + $tax + $charge)], 'profit');
            } else {
                $way === 'profit' && ($got <= 0 || $profit <= 0) && throw new HomeException('got', [], 'got');
                $principal + $profit !== $got + $tax + $charge && throw new HomeException($typed === null ? 'less' : 'sums', [
                    'in' => Money::show($principal + $profit), 'out' => Money::show($got + $tax + $charge), 'diff' => Money::show(abs($principal + $profit - $got - $tax - $charge)),
                ], $typed === null ? 'charge' : 'got');
            }

            $got > 0 && blank($data['account_id'] ?? null) && throw new HomeException('account', [], 'account_id');
            $lines = array_values(array_filter([
                $principal > 0 ? self::line($business, self::ACCOUNT, 'credit', $principal) : null,
                $profit > 0 ? self::line($business, self::PROFIT, 'credit', $profit) : null,
                $tax > 0 ? self::line($business, self::TAX, 'debit', $tax) : null,
                $charge > 0 ? self::line($business, self::CHARGE, 'debit', $charge) : null,
                $added > 0 ? self::line($business, self::ACCOUNT, 'debit', $added) : null,
                $got > 0 ? self::money((string) $data['account_id'], $got) : null,
            ]));
            $before = $row->until_on?->toDateString();
            $meta = ['way' => $way] + ($way === 'all' && $before !== null && $day < $before ? ['early' => true] : []) + ($way === 'renew' ? ['until_before' => $before, 'until_after' => $until] : []);
            $voucher = $lines === [] ? null : self::write($business, $row, 'home_saving_back', $day, $meta, $lines, $data['words'] ?? null, $data['form_key'] ?? null, $userId);

            if ($way === 'renew') {
                self::until($row, $until, $userId);
            } elseif ($way === 'all') {
                Operations::transition($row->operation, HomeSaving::COMPLETED, $day, null, true);
                SavingDays::apply($row, $userId);
            }

            return $voucher;
        });
    }

    /** One entry is taken back. @throws HomeException|\App\Modules\Vouchers\Support\VoucherException */
    public static function undo(HomeSaving $saving, Voucher $voucher, string $reason, string $userId): Voucher
    {
        abort_unless(in_array($voucher->voucher_type, self::VOUCHERS, true) && (string) $voucher->operation_id === (string) $saving->getKey(), 404);
        VoucherAccess::assertMayTakeBack();

        return DB::transaction(function () use ($saving, $voucher, $reason, $userId) {
            self::lock($saving);

            return Vouchers::reverse($voucher, $reason, $userId);
        });
    }

    /**
     * Dropped (a goal given up, a paper written by mistake) or finished without money in it; and going on again.
     *
     * @throws HomeException full, step
     */
    public static function move(HomeSaving $saving, string $to, string $userId): HomeSaving
    {
        return DB::transaction(function () use ($saving, $to, $userId) {
            $row = self::lock($saving);
            $row->state() === $to && throw new HomeException('step');
            $to !== HomeSaving::ACTIVE && self::held($row) !== 0 && throw new HomeException('full', ['held' => Money::show(self::held($row))]);
            ($to === HomeSaving::ACTIVE) === $row->isActive() && throw new HomeException('step');
            Operations::transition($row->operation, $to, null, null, true);
            SavingDays::apply($row, $userId);

            return $row;
        });
    }

    /** Called by the keeper once a voucher was taken back, from here or from the page of vouchers. */
    public static function wasUndone(Voucher $voucher): void
    {
        $row = HomeSaving::query()->withoutGlobalScope('business')->whereKey($voucher->operation_id)->lockForUpdate()->first()?->load('operation');

        if ($row === null) {
            return;
        }

        // It was cashed in, and now it was not; or a part is back in one that was finished or dropped: money never stands in one that does not run.
        if (! $row->isActive() && ($voucher->metaValue('way') === 'all' || self::held($row) !== 0)) {
            Operations::transition($row->operation, HomeSaving::ACTIVE, null, null, true);
        }

        if ($voucher->metaValue('way') === 'renew' && $row->until_on?->toDateString() === $voucher->metaValue('until_after')) {
            $row->forceFill(['until_on' => $voucher->metaValue('until_before')])->save();
            $row->operation->forceFill(['planned_end_on' => $row->until_on])->save();
        }

        SavingDays::apply($row, $voucher->reversed_by);
    }

    /** Every entry of a saving, the newest first. */
    public static function entries(HomeSaving $saving): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $saving->business_id)->where('operation_id', $saving->getKey())
            ->whereIn('voucher_type', self::VOUCHERS)->with('lines.account')->orderByDesc('voucher_date')->orderByDesc('created_at');
    }

    /**
     * A goal: how much is missing, and how much a month until its day, counting this month.
     *
     * @return array{target: int, missing: int, months: ?int, monthly: ?int}|null null when no sum is aimed at
     */
    public static function goal(HomeSaving $saving, int $held, string $today): ?array
    {
        $target = (int) $saving->said('target_paisa');

        if ($target <= 0) {
            return null;
        }

        $missing = max(0, $target - $held);
        $until = $saving->until_on?->toDateString();
        $months = $until === null || $until <= $today ? null
            : max(1, ((int) substr($until, 0, 4) - (int) substr($today, 0, 4)) * 12 + (int) substr($until, 5, 2) - (int) substr($today, 5, 2));

        return ['target' => $target, 'missing' => $missing, 'months' => $months, 'monthly' => $months === null || $missing === 0 ? null : intdiv($missing + $months * 100 - 1, $months * 100) * 100];
    }

    /** The account of an owner is deleted: the row stays beside its entries in the closed book, without a word about it. */
    public static function forget(string $userId): void
    {
        DB::table('home_savings')->whereIn('business_id', Business::query()->where('owner_id', $userId)->where('status', 'closed')->select('id'))->update(['data_enc' => null, 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ steps

    private static function lock(HomeSaving $saving): HomeSaving
    {
        return HomeSaving::query()->withoutGlobalScope('business')->whereKey($saving->getKey())->lockForUpdate()->firstOrFail()->load('operation');
    }

    private static function business(HomeSaving $row): Business
    {
        return Business::query()->findOrFail($row->business_id);
    }

    /** The voucher of a form that was sent before. */
    private static function sent(Business $business, array $data): ?Voucher
    {
        return blank($data['form_key'] ?? null) ? null
            : Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower((string) $data['form_key']))->first();
    }

    private static function until(HomeSaving $row, string $until, string $userId): void
    {
        // The form was sent twice: nothing changes again.
        if ($row->until_on?->toDateString() === $until) {
            return;
        }

        $before = self::open($row);
        $row->forceFill(['until_on' => $until])->save();
        $row->operation->forceFill(['planned_end_on' => $until])->save();
        SavingDays::apply($row, $userId);
        Audit::record('home.personal.saving.renewed', $row, summary: __('home_savings.audit.renewed', ['name' => $row->auditLabel()], 'bn'), changes: Audit::compare($before, self::open($row)), business: $row->business_id);
    }

    /** The operation shows only the kind: its title is no place for a name. */
    private static function title(HomeSaving $row): void
    {
        $row->operation->forceFill(['title' => $row->kindLabel('bn'), 'planned_end_on' => $row->until_on])->save();
    }

    /** What the change log may hold. @return array<string, mixed> */
    private static function open(HomeSaving $row): array
    {
        return ['kind' => $row->kind, 'from_on' => $row->from_on?->toDateString(), 'until_on' => $row->until_on?->toDateString(), 'pay_freq' => $row->pay_freq, 'pay_from' => $row->pay_from?->toDateString()];
    }

    /** @param array<string, mixed> $meta @param list<array<string, mixed>> $lines */
    private static function write(Business $business, HomeSaving $row, string $type, string $day, array $meta, array $lines, ?string $words, ?string $key, string $userId): Voucher
    {
        return Vouchers::create($business, $type, ['voucher_date' => $day, 'operation_id' => $row->operation_id, 'notes' => $words, 'meta' => $meta, 'client_uuid' => $key], $lines, $userId);
    }

    /** @return array<string, mixed> */
    private static function line(Business $business, string $code, string $side, int $paisa): array
    {
        $account = $code === self::CHARGE ? Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->firstOrFail() : SystemAccounts::ensure($business, $code);

        return ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) $account->getKey(), 'side' => $side, 'amount_paisa' => $paisa];
    }

    /** @return array<string, mixed> */
    private static function money(string $accountId, int $paisa): array
    {
        return ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $accountId, 'amount_paisa' => $paisa];
    }

    private static function day(string $day): string
    {
        return Display::date(CarbonImmutable::parse($day));
    }
}
