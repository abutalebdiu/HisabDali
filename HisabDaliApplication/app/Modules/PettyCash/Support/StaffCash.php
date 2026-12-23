<?php

namespace App\Modules\PettyCash\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M13.17 Staff cash (SRS R1 Part 7 §7.6): advances to staff (SV) and
 * their settlement (SS) on account 1130 স্টাফের হাতে অগ্রিম, and who holds
 * how much. Added by hand.
 *
 *     StaffCash::advance($business, ['party_id' => …, 'amount_paisa' => 200000, 'from_account_id' => …,
 *         'given_on' => '2027-01-10', 'purpose' => 'বাজার করা'], $userId);       // SV
 *     StaffCash::settle($sv, ['lines' => [['account_id' => …, 'amount_paisa' => 145000]],
 *         'returned_paisa' => 55000, 'extra_paisa' => 0, 'return_account_id' => …, 'settled_on' => …], $userId); // SS
 *     StaffCash::holdings();                                                    // per staff: what they still hold
 *
 * 1130 is in the shop, service and general chart templates from this
 * batch; ensureAdvanceAccount() adds it, the same way BusinessBooks makes
 * a template row, to a business set up before (and to farm books, whose
 * 46-row SRS chart is kept as it is).
 */
final class StaffCash
{
    /** The 1130 account of the business, made when missing. */
    public static function ensureAdvanceAccount(Business|string $business): Account
    {
        $businessId = $business instanceof Business ? (string) $business->getKey() : $business;
        $code = (string) PettySettings::get('advance_account');

        $found = Account::withoutGlobalScope('business')->where('business_id', $businessId)->where('code', $code)->first();

        if ($found) {
            return $found;
        }

        $template = Account::withoutGlobalScope('business')->where('business_id', $businessId)->whereNotNull('template_key')->value('template_key');
        $sort = (int) Account::withoutGlobalScope('business')->where('business_id', $businessId)->where('code', '1120')->value('sort');

        $account = new Account(['name_bn' => (string) PettySettings::get('advance_account_name_bn'), 'name_en' => (string) PettySettings::get('advance_account_name_en')]);
        $account->forceFill([
            'business_id' => $businessId,
            'code' => $code,
            'account_type' => 'asset',
            'subtype' => 'advance',
            'parent_id' => null,
            'normal_balance' => Account::normalBalanceFor('asset', 'advance'),
            'is_payment_account' => false,
            'is_category' => false,
            'is_system' => true,
            'requires_party' => true,
            'template_code' => $code,
            'template_key' => $template,
            'sort' => $sort > 0 ? $sort + 5 : 0,
        ])->save();

        return $account;
    }

    /** The party when it is an active party of the business with an open staff role (OI-178), else null. */
    public static function staffParty(string $businessId, string $partyId): ?Party
    {
        return Party::withoutGlobalScope('business')->where('business_id', $businessId)->whereKey($partyId)
            ->where('status', Party::ACTIVE)
            ->whereHas('roles', fn ($q) => $q->whereIn('role_key', (array) PettySettings::get('staff_roles')))
            ->first();
    }

    /** Staff who may get an advance, id => name (current business). @return array<string, string> */
    public static function staffOptions(): array
    {
        return Party::query()->where('status', Party::ACTIVE)
            ->whereHas('roles', fn ($q) => $q->whereIn('role_key', (array) PettySettings::get('staff_roles')))
            ->orderBy('name')->get(['id', 'name', 'mobile'])
            ->mapWithKeys(fn (Party $p) => [(string) $p->id => $p->name.($p->mobile ? ' · '.$p->mobile : '')])
            ->all();
    }

    /** What is still open on an advance (paisa): its amount less what posted settlements took off it. */
    public static function advanceOpen(Voucher $advance): int
    {
        if ($advance->status !== Voucher::POSTED) {
            return 0;
        }

        $settled = (int) Voucher::withoutGlobalScope('business')->where('business_id', $advance->business_id)
            ->where('voucher_type', 'staff_settlement')->where('status', Voucher::POSTED)->where('ref_voucher_id', $advance->getKey())
            ->sum(DB::raw('total_paisa - paid_paisa'));

        return max(0, (int) $advance->total_paisa - $settled);
    }

    /**
     * Posted advances with money still open, oldest first, each with
     * open_paisa set (current business, or one party).
     *
     * @return Collection<int, Voucher>
     */
    public static function openAdvances(?string $partyId = null): Collection
    {
        $advances = Voucher::query()->with('party')->where('voucher_type', 'staff_advance')->where('status', Voucher::POSTED)
            ->when($partyId, fn ($q) => $q->where('party_id', $partyId))
            ->orderBy('voucher_date')->orderBy('number')->get();

        $settled = Voucher::query()->where('voucher_type', 'staff_settlement')->where('status', Voucher::POSTED)
            ->whereIn('ref_voucher_id', $advances->pluck('id')->all())
            ->selectRaw('ref_voucher_id, SUM(total_paisa - paid_paisa) AS s')->groupBy('ref_voucher_id')->pluck('s', 'ref_voucher_id')->all();

        return $advances->each(fn (Voucher $v) => $v->setAttribute('open_paisa', max(0, (int) $v->total_paisa - (int) ($settled[$v->id] ?? 0))))
            ->filter(fn (Voucher $v) => $v->open_paisa > 0)->values();
    }

    /**
     * Per staff party, what they hold on 1130 now (the ledger), with their
     * open advances, largest first; only parties whose balance is not 0.
     *
     * @return list<array{party: Party, balance: int, advances: Collection<int, Voucher>, oldest: ?string}>
     */
    public static function holdings(?string $asOf = null): array
    {
        $account = Account::query()->where('code', (string) PettySettings::get('advance_account'))->first();

        if (! $account) {
            return [];
        }

        $balances = DB::table('ledger_lines')->where('business_id', $account->business_id)->where('account_id', $account->id)
            ->whereNotNull('party_id')->when($asOf, fn ($q) => $q->where('entry_date', '<=', $asOf))
            ->groupBy('party_id')->selectRaw('party_id, SUM(debit) - SUM(credit) AS b')
            ->havingRaw('SUM(debit) - SUM(credit) <> 0')->pluck('b', 'party_id')->all();

        if ($balances === []) {
            return [];
        }

        $parties = Party::query()->whereIn('id', array_keys($balances))->get()->keyBy('id');
        $advances = self::openAdvances()->groupBy('party_id');
        $rows = [];

        foreach ($balances as $partyId => $balance) {
            if (! $parties->has($partyId)) {
                continue;
            }

            $open = $advances->get($partyId, collect());
            $rows[] = [
                'party' => $parties->get($partyId),
                'balance' => (int) $balance,
                'advances' => $open,
                'oldest' => $open->first()?->voucher_date?->toDateString(),
            ];
        }

        usort($rows, fn ($a, $b) => [$b['balance'], $a['party']->name] <=> [$a['balance'], $b['party']->name]);

        return $rows;
    }

    /** Staff advance (SV); with operation_id and asset_id it is the road money of a trip (M39.04, batch 24). @param array{party_id: string, amount_paisa: int, from_account_id: string, given_on: string, purpose: string, client_uuid?: ?string, operation_id?: ?string, asset_id?: ?string} $data */
    public static function advance(Business $business, array $data, ?string $userId, string $origin = 'web'): Voucher
    {
        $account = self::ensureAdvanceAccount($business);

        $voucher = Vouchers::create($business, 'staff_advance', [
            'voucher_date' => $data['given_on'],
            'party_id' => $data['party_id'],
            'notes' => trim((string) $data['purpose']),
            'client_uuid' => $data['client_uuid'] ?? null,
            'operation_id' => $data['operation_id'] ?? null,
            'asset_id' => $data['asset_id'] ?? null,
        ], [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account->getKey(), 'amount_paisa' => (int) $data['amount_paisa'], 'side' => 'debit', 'party_id' => $data['party_id']],
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $data['from_account_id'], 'amount_paisa' => (int) $data['amount_paisa']],
        ], $userId, $origin);

        PettyBoxes::checkAlertFor((string) $data['from_account_id']);

        return $voucher;
    }

    /**
     * Settlement (SS) of one advance. lines: [account_id, amount_paisa,
     * note]; returned_paisa or extra_paisa with return_account_id; full
     * true = "পুরো হিসাব মিলেছে" (BR-M13.17-02: everything open must be
     * accounted for).
     *
     * @param  array{lines?: list<array{account_id: string, amount_paisa: int, note?: ?string}>, returned_paisa?: int, extra_paisa?: int, return_account_id?: ?string, settled_on: string, full?: bool, note?: ?string, client_uuid?: ?string}  $data
     *
     * @throws PettyException
     */
    public static function settle(Voucher $advance, array $data, ?string $userId, string $origin = 'web'): Voucher
    {
        return DB::transaction(function () use ($advance, $data, $userId, $origin) {
            $advance = Voucher::withoutGlobalScope('business')->whereKey($advance->getKey())->lockForUpdate()->firstOrFail();

            if ($advance->voucher_type !== 'staff_advance' || $advance->status !== Voucher::POSTED) {
                throw new PettyException('petty_cash.errors.advance_not_open', [], 'advance_id');
            }

            $open = self::advanceOpen($advance);

            if ($open <= 0) {
                throw new PettyException('petty_cash.errors.advance_not_open', [], 'advance_id');
            }

            $lines = array_values(array_filter((array) ($data['lines'] ?? []), fn ($l) => (int) ($l['amount_paisa'] ?? 0) > 0));
            $costs = array_sum(array_map(fn ($l) => (int) $l['amount_paisa'], $lines));
            $returned = (int) ($data['returned_paisa'] ?? 0);
            $extra = (int) ($data['extra_paisa'] ?? 0);
            $settled = $costs + $returned - $extra;
            $money = \App\Modules\Ledger\Support\Money::class;

            if ($lines === [] && $returned <= 0) {
                throw new PettyException('petty_cash.errors.nothing_to_settle', [], 'lines');
            }

            if (! empty($data['full']) && $settled !== $open) {
                throw new PettyException('petty_cash.errors.not_full', ['amount' => $money::show($open), 'given' => $money::show(max(0, $settled))], 'returned_amount');
            }

            if (($returned > 0 || $extra > 0) && empty($data['return_account_id'])) {
                throw new PettyException('petty_cash.errors.return_account', [], 'return_account_id');
            }

            $account = self::ensureAdvanceAccount((string) $advance->business_id);
            $rows = [];

            foreach ($lines as $line) {
                $rows[] = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $line['account_id'], 'amount_paisa' => (int) $line['amount_paisa'], 'side' => 'debit',
                    'description' => isset($line['note']) && trim((string) $line['note']) !== '' ? mb_substr(trim((string) $line['note']), 0, 200) : null];
            }

            if ($returned > 0) {
                $rows[] = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $data['return_account_id'], 'amount_paisa' => $returned, 'side' => 'debit'];
            }

            $rows[] = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account->getKey(), 'amount_paisa' => max(0, $settled), 'side' => 'credit', 'party_id' => $advance->party_id];

            if ($extra > 0) {
                $rows[] = ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $data['return_account_id'], 'amount_paisa' => $extra];
            }

            $business = Business::query()->findOrFail($advance->business_id);

            $voucher = Vouchers::create($business, 'staff_settlement', [
                'voucher_date' => $data['settled_on'],
                'party_id' => $advance->party_id,
                'ref_voucher_id' => $advance->getKey(),
                // Batch 24 (M39.04): what the road money of a trip was spent on is a cost of that trip and vehicle, from whatever page it is settled.
                'operation_id' => $advance->operation_id,
                'asset_id' => $advance->asset_id,
                'notes' => isset($data['note']) && trim((string) $data['note']) !== '' ? trim((string) $data['note']) : null,
                'meta' => ['settled_paisa' => $settled, 'costs_paisa' => $costs, 'returned_paisa' => $returned, 'extra_paisa' => $extra,
                    'open_before_paisa' => $open, 'full' => ! empty($data['full'])],
                'client_uuid' => $data['client_uuid'] ?? null,
            ], $rows, $userId, $origin);

            if (! empty($data['return_account_id'])) {
                PettyBoxes::checkAlertFor((string) $data['return_account_id']);
            }

            return $voucher;
        });
    }

    /** Settlements of an advance, newest first. @return Collection<int, Voucher> */
    public static function settlements(Voucher $advance): Collection
    {
        return Voucher::query()->where('voucher_type', 'staff_settlement')->where('ref_voucher_id', $advance->getKey())
            ->orderByDesc('voucher_date')->orderByDesc('number')->get();
    }
}
