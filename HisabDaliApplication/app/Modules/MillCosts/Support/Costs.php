<?php

namespace App\Modules\MillCosts\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\ColdRooms\Models\ColdRoom;
use App\Modules\HomeMoney\Support\HomeMoneyException;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\MillRuns\Models\MillRun;
use App\Modules\MillRuns\Support\MillKinds;
use App\Modules\MosqueCosts\Support\Costs as Headings;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * M61.05 What a rice mill and a cold storage cost: electricity, labour,
 * repairs, fuel, sacks and the rest. Each is one ordinary expense (EX)
 * through CategoryVouchers, paid at once or owed to somebody, with
 * vouchers.meta "mill_cost" saying which button it was and whether it is for
 * the mill, the storage or both (optionally a room or a run). Every sum is
 * read from the ledger, so what is taken back on another page is out of it
 * here too, and nothing has to be kept in step. Added by hand (batch 37).
 */
final class Costs
{
    /** Button => the headings it writes on, the first one the business has; "other" asks for the heading. */
    public const KINDS = ['power' => ['5110', '5290'], 'labour' => ['5140', '5290'], 'repair' => ['5160', '5290'], 'fuel' => ['5180', '5290'], 'sacks' => ['5956', '5290'], 'other' => []];

    /** Headings a mill gets when it first writes such a cost. */
    private const SYSTEM = ['5956'];

    public const BOTH = 'both';

    /** Why something is taken back; the words are lang mill_costs.reasons. */
    public const WHY = ['wrong', 'twice', 'returned'];

    /** For whom a cost can be: the mill, the storage, or both when the business does both. @return list<string> */
    public static function parts(Business $business): array
    {
        $parts = MillKinds::of($business);

        return count($parts) > 1 ? [...$parts, self::BOTH] : $parts;
    }

    /**
     * One cost. $data: kind, part, paisa, day, pay (now or owed), account_id (now), who (name; needed when owed), heading_id (kind other), room, run, words, form_key.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws MillCostException part, heading, account, who, room, run, photo and those of Vouchers
     */
    public static function write(Business $business, array $data, string $userId, ?UploadedFile $photo = null): Voucher
    {
        try {
            $path = Receipts::keep($photo, (string) $business->getKey());
        } catch (HomeMoneyException) {
            throw new MillCostException('photo', 'photo');
        }

        try {
            return DB::transaction(function () use ($business, $data, $userId, $path) {
                self::lock($business);
                $voucher = CategoryVouchers::record($business, 'expense', self::input($business, $data), $userId);
                $voucher->wasRecentlyCreated ? Receipts::attach($voucher, $path, $userId) : Receipts::drop($path);

                return $voucher;
            });
        } catch (Throwable $e) {
            Receipts::drop($path);

            throw $e;
        }
    }

    /**
     * The same bill as last month, written for today: same button, place,
     * person, sum and way of paying.
     *
     * @throws MillCostException again, already
     */
    public static function again(Business $business, Voucher $old, string $formKey, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $old, $formKey, $userId) {
            self::lock($business);
            $sent = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower($formKey))->first();

            if ($sent !== null) {
                return $sent;
            }

            $mark = (array) $old->metaValue('mill_cost');
            $old->isPosted() || throw new MillCostException('again');
            self::lastMonth($business)->contains(fn (Voucher $v) => $v->is($old)) || throw new MillCostException('already');
            $line = $old->lines->firstWhere('line_kind', VoucherLine::ACCOUNT);
            $pay = $old->lines->firstWhere('line_kind', VoucherLine::PAYMENT);

            return CategoryVouchers::record($business, 'expense', [
                'voucher_date' => self::today(), 'party_id' => $old->party_id, 'notes' => (string) $old->notes, 'mill_cost' => array_diff_key($mark, ['run' => 1]), 'client_uuid' => strtolower($formKey),
                'lines' => [['account_id' => (string) $line->account_id, 'amount_paisa' => (int) $old->total_paisa, 'description' => $line->description]],
                'payments' => $pay === null ? [] : [['account_id' => (string) $pay->account_id, 'amount_paisa' => (int) $pay->amount_paisa]],
            ], $userId);
        });
    }

    /** Bills of last month that this month does not have yet: one of the same button, place, heading and person. @return Collection<int, Voucher> */
    public static function lastMonth(Business $business, int $most = 12): Collection
    {
        $first = CarbonImmutable::parse(self::today())->startOfMonth();
        $key = fn (Voucher $v) => implode('|', [data_get($v->meta, 'mill_cost.kind'), data_get($v->meta, 'mill_cost.part'), (string) data_get($v->meta, 'mill_cost.room'), (string) $v->party_id, (string) $v->lines->firstWhere('line_kind', VoucherLine::ACCOUNT)?->account_id]);
        $have = self::list($business, $first->toDateString(), $first->endOfMonth()->toDateString())->get()->map($key)->flip();

        // Wood, a repair or a day of labour is no bill of every month; electricity and the like of one person is.
        return self::list($business, $first->subMonth()->toDateString(), $first->subDay()->toDateString())->get()->filter(fn (Voucher $v) => data_get($v->meta, 'mill_cost.kind') !== 'repair' && ! $have->has($key($v)) && self::isPlain($v))->unique($key)->take($most)->values();
    }

    /** @throws MillCostException not_yours, gone and those of Vouchers */
    public static function undo(Voucher $voucher, string $why, string $userId): void
    {
        DB::transaction(function () use ($voucher, $why, $userId) {
            $row = Voucher::query()->withoutGlobalScope('business')->whereKey($voucher->getKey())->lockForUpdate()->firstOrFail();
            $row->isPosted() || throw new MillCostException('gone');
            self::mayUndo($row, $userId) || throw new MillCostException('not_yours');
            Vouchers::reverse($row, (string) __('mill_costs.reasons.'.$why, [], 'bn'), $userId);
        });
    }

    /** The own entry of today, or whoever may take back entries at all. */
    public static function mayUndo(Voucher $voucher, ?string $userId): bool
    {
        if (! $voucher->isPosted() || ! Access::allows('agri.rice_mill.cost.record') || (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner())) {
            return false;
        }

        return Access::allows('core.ledger.voucher.reverse') || ((string) $voucher->created_by === $userId && $voucher->created_at?->copy()->timezone('Asia/Dhaka')->toDateString() === self::today());
    }

    /** One written on this page, or 404. */
    public static function find(Business $business, string $id): Voucher
    {
        Str::isUuid($id) || abort(404);

        return self::query($business)->with(['lines.account', 'party'])->find($id) ?? abort(404);
    }

    /** What stands, the newest first. @return Builder<Voucher> */
    public static function list(Business $business, string $from, string $to, ?string $part = null, ?string $kind = null): Builder
    {
        return self::query($business)->where('status', Voucher::POSTED)->whereBetween('voucher_date', [$from, $to])->when($part, fn ($q) => $q->where('meta->mill_cost->part', $part))->when($kind, fn ($q) => $q->where('meta->mill_cost->kind', $kind))
            ->with(['lines.account', 'party'])->orderByDesc('voucher_date')->orderByDesc('created_at')->orderBy('id');
    }

    /**
     * Sums between two days, from the ledger. "elsewhere": what stands on the
     * headings of costs but was written on another page (wages of the staff
     * pages, the page of expenses); with it "all" is what the ledger has on
     * these headings.
     *
     * @return array{kinds: array<string, array<string, int>>, parts: array<string, int>, months: array<string, array<string, int>>, written: int, elsewhere: int, all: int}
     */
    public static function figures(Business $business, string $from, string $to): array
    {
        $rows = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->where('l.business_id', $business->getKey())->where('a.account_type', 'expense')->where('a.is_category', true)->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $to])
            ->selectRaw("v.meta->'mill_cost'->>'kind' as kind, v.meta->'mill_cost'->>'part' as part, to_char(l.entry_date, 'YYYY-MM') as month, sum(l.debit - l.credit) as paisa")->groupByRaw('1, 2, 3')->get();
        $out = ['kinds' => [], 'parts' => [], 'months' => [], 'written' => 0, 'elsewhere' => 0, 'all' => 0];

        foreach ($rows as $r) {
            $paisa = (int) $r->paisa;
            $out['all'] += $paisa;

            if ($r->kind === null) {
                $out['elsewhere'] += $paisa;

                continue;
            }

            $out['written'] += $paisa;
            $out['kinds'][$r->kind][$r->part] = ($out['kinds'][$r->kind][$r->part] ?? 0) + $paisa;
            $out['parts'][$r->part] = ($out['parts'][$r->part] ?? 0) + $paisa;
            $out['months'][$r->month][$r->part] = ($out['months'][$r->month][$r->part] ?? 0) + $paisa;
        }

        $out['kinds'] = array_filter(array_replace(array_intersect_key(array_fill_keys(array_keys(self::KINDS), []), $out['kinds']), $out['kinds']), fn (array $k) => array_filter($k) !== []);
        krsort($out['months']);

        return $out;
    }

    /** What was written for one part ("mill", "storage" or "both") between two days, in paisa. */
    public static function of(Business $business, string $part, string $from, string $to): int
    {
        return self::figures($business, $from, $to)['parts'][$part] ?? 0;
    }

    /**
     * Cost of a kilo milled and of a sack taken in, from what was written for
     * that part alone; null when nothing was milled, taken in or written.
     *
     * @param  array<string, int>  $parts
     * @return array{kilo: ?int, kilos: int, sack: ?int, sacks: int} paisa; kilos in thousandths
     */
    public static function each(Business $business, array $parts, string $from, string $to): array
    {
        $figures = 'App\\Modules\\MillRuns\\Support\\MillFigures';
        $lots = 'App\\Modules\\ColdLots\\Support\\ColdLots';
        $kilos = MillKinds::does($business, MillKinds::MILL) && class_exists($figures) ? (int) $figures::milled($business, $from, $to)['paddy'] : 0;
        $sacks = MillKinds::does($business, MillKinds::STORAGE) && class_exists($lots) ? (int) $lots::stored($business, $from, $to) : 0;
        $mill = $parts[MillKinds::MILL] ?? 0;
        $storage = $parts[MillKinds::STORAGE] ?? 0;

        return ['kilo' => $kilos > 0 && $mill > 0 ? (int) round($mill * 1000 / $kilos) : null, 'kilos' => $kilos, 'sack' => $sacks > 0 && $storage > 0 ? (int) round($storage / $sacks) : null, 'sacks' => $sacks];
    }

    /** "মিল · ঘর ২" of an entry. */
    public static function place(Voucher $voucher, array $rooms = []): string
    {
        $mark = (array) $voucher->metaValue('mill_cost');

        return implode(' · ', array_filter([(string) __('mill_costs.parts.'.($mark['part'] ?? self::BOTH)), $rooms[(string) ($mark['room'] ?? '')] ?? null]));
    }

    /** Rooms of the storage to choose from. @return array<string, string> */
    public static function rooms(Business $business): array
    {
        return MillKinds::does($business, MillKinds::STORAGE) && class_exists(ColdRoom::class) ? ColdRoom::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => (string) $n])->all() : [];
    }

    /** The last millings to choose from. @return array<string, string> */
    public static function runs(Business $business, int $most = 10): array
    {
        return MillKinds::does($business, MillKinds::MILL) ? MillRun::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', MillRun::DONE)->with('operation')->orderByDesc('day')->orderByDesc('created_at')->limit($most)->get()
            ->mapWithKeys(fn (MillRun $r) => [(string) $r->getKey() => implode(' · ', array_filter([Display::date($r->day), (string) __('mill_costs.run_kinds.'.$r->kind), $r->operation?->code]))])->all() : [];
    }

    /** Names to choose from when writing whom it is paid or owed to; nothing for who may not see people. @return list<string> */
    public static function names(Business $business): array
    {
        return Access::allows('core.party.party.view') ? array_values(array_unique(Headings::suppliers($business))) : [];
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    // ------------------------------------------------------------------ inside

    /** @return Builder<Voucher> */
    private static function query(Business $business): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'expense')->whereNotNull('meta->mill_cost->kind');
    }

    /** One heading, and paid in full at once or owed in full. */
    private static function isPlain(Voucher $voucher): bool
    {
        $lines = $voucher->lines->countBy('line_kind');

        return ($lines[VoucherLine::ACCOUNT] ?? 0) === 1 && ($lines[VoucherLine::PAYMENT] ?? 0) <= 1 && in_array((int) $voucher->paid_paisa, [0, (int) $voucher->total_paisa], true);
    }

    /** What CategoryVouchers takes. @param array<string, mixed> $data @return array<string, mixed> */
    private static function input(Business $business, array $data): array
    {
        $kind = (string) $data['kind'];
        $part = (string) $data['part'];
        in_array($part, self::parts($business), true) || throw new MillCostException('part', 'part');
        $heading = $kind === 'other' ? (array_key_exists((string) ($data['heading_id'] ?? ''), CategoryVouchers::categoryOptions('expense')) ? (string) $data['heading_id'] : null) : Headings::firstOf($business, self::KINDS[$kind] ?? [], self::SYSTEM);
        $heading !== null || throw new MillCostException('heading', 'heading_id');
        $now = $data['pay'] === 'now';
        ! $now || array_key_exists((string) ($data['account_id'] ?? ''), MoneyAccounts::options()) || throw new MillCostException('account', 'account_id');
        $party = self::party($business, $data['who'] ?? null);
        $now || $party !== null || throw new MillCostException('who', 'who');
        $mark = ['kind' => $kind, 'part' => $part];

        foreach (['room' => self::rooms(...), 'run' => self::runs(...)] as $key => $known) {
            if (filled($data[$key] ?? null)) {
                array_key_exists((string) $data[$key], $known($business)) || throw new MillCostException($key, $key);
                $mark[$key] = (string) $data[$key];
            }
        }

        return [
            'voucher_date' => $data['day'], 'party_id' => $party, 'notes' => Str::squish((string) ($data['words'] ?? '')), 'mill_cost' => $mark, 'client_uuid' => strtolower((string) $data['form_key']),
            'lines' => [['account_id' => $heading, 'amount_paisa' => (int) $data['paisa'], 'description' => $kind === 'other' ? null : (string) __('mill_costs.kinds.'.$kind, [], 'bn')]],
            'payments' => $now ? [['account_id' => (string) $data['account_id'], 'amount_paisa' => (int) $data['paisa']]] : [],
        ];
    }

    /** The shop, office or workman: somebody of exactly this name is not made twice. */
    private static function party(Business $business, ?string $name): ?string
    {
        $name = Str::squish((string) $name);

        if ($name === '') {
            return null;
        }

        $same = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->with('roles')->orderBy('created_at')->get()
            ->first(fn (Party $p) => in_array(Suppliers::ROLE, $p->roleKeys(), true));

        return (string) ($same ?? Suppliers::quickAdd($business, $name))->getKey();
    }

    private static function lock(Business $business): void
    {
        Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
    }
}
