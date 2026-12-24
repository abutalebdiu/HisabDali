<?php

namespace App\Modules\FlatCosts\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Flats\Support\Flats;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\MosqueCosts\Support\Costs;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;

/**
 * M50.03 The costs of a building: the short form behind the big buttons,
 * which writes an ordinary expense voucher (EX) through CategoryVouchers, and
 * what each flat's part of a month would be. The month by heading and the list
 * are those of the mosque (MosqueCosts\Support\Costs), read from the ledger.
 * Where the salary part (M79) is on, the pay of guards is written there and
 * nowhere else. Added by hand (batch 31).
 */
final class BuildingCosts
{
    /** Button => the headings it writes on; the first one the business has. "other" asks for the heading. */
    public const KINDS = [
        'guard' => ['5967'], 'cleaning' => ['5967'], 'lift' => ['5968'], 'generator' => ['5968'], 'electricity' => ['5110', '5290'], 'water' => ['5110', '5290'], 'repair' => ['5160', '5290'], 'other' => [],
    ];

    /** Headings of the expense form that a building gets when it first writes such a cost. */
    public const SYSTEM = ['5967', '5968', '5969'];

    /** Pay that comes from the salary part. */
    private const PAY = '5140';

    /**
     * @param  array<string, mixed>  $data  kind, paisa, day, account_id (cash, bank ...), fund_id, words, party_id, work_id, heading_id (kind other), form_key
     *
     * @throws FlatException|VoucherException pay, heading, party, work
     */
    public static function record(Business $business, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $kind = (string) $data['kind'];
            $no = fn (string $reason, string $field) => throw new FlatException($reason, [], $field, 'flat_costs');
            $kind === 'guard' && self::hasPay($business) && $no('pay', 'kind');
            $work = filled($data['work_id'] ?? null) ? (string) $data['work_id'] : null;
            $work === null || Works::takes($business, Works::BUILDING, $work) || $no('work', 'work_id');
            $party = filled($data['party_id'] ?? null) ? (string) $data['party_id'] : null;
            $party === null || array_key_exists($party, Costs::suppliers($business)) || $no('party', 'party_id');
            $heading = $kind === 'other'
                ? (array_key_exists((string) ($data['heading_id'] ?? ''), Costs::headings()) ? (string) $data['heading_id'] : null)
                : Costs::firstOf($business, self::KINDS[$kind], self::SYSTEM);

            return CategoryVouchers::record($business, 'expense', [
                'voucher_date' => $data['day'], 'party_id' => $party, 'operation_id' => $work, 'notes' => mb_substr(trim((string) ($data['words'] ?? '')), 0, 500), 'client_uuid' => $data['form_key'] ?? null, 'flat_cost' => $kind,
                'lines' => [['account_id' => $heading ?? $no('heading', 'heading_id'), 'amount_paisa' => (int) $data['paisa'], 'description' => $kind === 'other' ? null : (string) __('flat_costs.kinds.'.$kind, [], 'bn')]],
                'payments' => [['account_id' => (string) $data['account_id'], 'amount_paisa' => (int) $data['paisa']]],
            ] + (array_key_exists('fund_id', $data) ? ['fund_id' => $data['fund_id'] ?: null] : []), $userId);
        });
    }

    /** Only what was written on this page. @throws VoucherException */
    public static function undo(Voucher $voucher, string $why, string $userId): Voucher
    {
        abort_unless(self::isOwn($voucher), 404);
        VoucherAccess::assertMayTakeBack();

        return Vouchers::reverse($voucher, $why, $userId);
    }

    public static function isOwn(Voucher $voucher): bool
    {
        return $voucher->voucher_type === 'expense' && $voucher->metaValue('flat_cost') !== null;
    }

    /** Is the salary part on, so that the pay of guards and cleaners is written there? */
    public static function hasPay(Business $business): bool
    {
        return in_array('M79', $business->enabledModules(), true);
    }

    /** Pay of a month from the books, one sum without a name. */
    public static function pay(Business $business, string $from, string $until): int
    {
        return (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('a.code', self::PAY)->where('l.is_closing', false)
            ->whereBetween('l.entry_date', [$from, $until])->sum(DB::raw('l.debit - l.credit'));
    }

    /**
     * What every flat's part of the costs would be, to help setting the charge.
     * Costs of the general fund only: what the reserve paid is not asked again.
     *
     * @return array{sum: int, flats: int, equal: int, by_size: list<array{flat: Flat, paisa: int}>, no_size: int, sq_ft: int}
     */
    public static function share(Business $business, string $from, string $until): array
    {
        $sum = max(0, (int) DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('a.account_type', 'expense')->where('l.is_closing', false)->whereNull('l.fund_id')
            ->whereBetween('l.entry_date', [$from, $until])->sum(DB::raw('l.debit - l.credit')));
        $flats = Flats::active($business);
        $without = $flats->filter(fn (Flat $f) => ! $f->sq_ft)->count();
        $sizes = $without === 0 && $flats->isNotEmpty() ? FlatAsks::split($sum, $flats, 'size') : [];

        return ['sum' => $sum, 'flats' => $flats->count(), 'equal' => $flats->isEmpty() ? 0 : (FlatAsks::split($sum, $flats, 'equal')[(string) $flats->first()->getKey()] ?? 0),
            'by_size' => $sizes === [] ? [] : $flats->map(fn (Flat $f) => ['flat' => $f, 'paisa' => $sizes[(string) $f->getKey()]])->values()->all(), 'no_size' => $without, 'sq_ft' => (int) $flats->sum('sq_ft')];
    }
}
