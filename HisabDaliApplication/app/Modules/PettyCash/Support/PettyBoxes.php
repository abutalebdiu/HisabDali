<?php

namespace App\Modules\PettyCash\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Audience;
use App\Modules\Notifications\Support\Notify;
use App\Modules\PettyCash\Models\PettyCashBox;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * M13.17 Petty cash boxes (SRS R1 Part 7 §7.6). A box is a cash payment
 * account of its own (Cashbook MoneyAccounts: subtype cash under 1010, in
 * the own-account range 1011–1019) plus a petty_cash_settings row: who
 * keeps it, the fixed amount, the alert level. Added by hand.
 *
 *     PettyBoxes::create($business, ['name' => 'খুচরা খরচের ক্যাশ', 'custodian_member_id' => …,
 *         'float_paisa' => 500000, 'low_alert_paisa' => null], $userId);    // alert = 20% of the float
 *     PettyBoxes::topUp($box, ['from_account_id' => …, 'amount_paisa' => …, 'date' => …], $userId); // TR voucher
 *     PettyBoxes::runAlerts();                                             // daily job (routes/console.php)
 *
 * The low-cash alert (BR-M13.17-03, MSG-M13.17-01) goes out once per dip:
 * low_alerted_at is stamped when the balance falls below the alert level
 * and cleared when it is back at or above it. Batch 50: it reaches the
 * keeper and the owner in the app (Notify, petty_cash.low), at once when a
 * voucher took the money (LowWatcher), else from the daily job.
 */
final class PettyBoxes
{
    /** @param array{name: string, custodian_member_id: string, float_paisa: int, low_alert_paisa: ?int} $data @throws PettyException */
    public static function create(Business $business, array $data, ?string $userId): PettyCashBox
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $name = trim((string) $data['name']);

            if (MoneyAccounts::nameTaken($business, $name)) {
                throw new PettyException('petty_cash.errors.name_taken', [], 'name');
            }

            $account = MoneyAccounts::create($business, 'cash', $name, null, null, $userId);

            if ($account === null) {
                throw new PettyException('petty_cash.errors.no_room', ['max' => MoneyAccounts::maxFor('cash')], 'name');
            }

            $box = new PettyCashBox;
            $box->forceFill([
                'business_id' => $business->getKey(),
                'account_id' => $account->getKey(),
                'custodian_member_id' => $data['custodian_member_id'],
                'float_amount_paisa' => (int) $data['float_paisa'],
                'low_alert_paisa' => $data['low_alert_paisa'] ?? PettySettings::defaultAlert((int) $data['float_paisa']),
                'version' => 1,
                'created_by' => $userId,
            ])->save();

            $box->setRelation('account', $account);

            Audit::record('core.ledger.petty.created', $box,
                summary: __('petty_cash.audit.created', ['name' => $name, 'amount' => Money::show($box->float_amount_paisa)], 'bn'),
                changes: ['after' => self::snapshot($box)], business: $business);

            return $box;
        });
    }

    /** @param array{name: string, custodian_member_id: string, float_paisa: int, low_alert_paisa: ?int} $data @throws PettyException */
    public static function update(PettyCashBox $box, array $data, ?string $userId): PettyCashBox
    {
        return DB::transaction(function () use ($box, $data) {
            $box = PettyCashBox::withoutGlobalScope('business')->whereKey($box->getKey())->lockForUpdate()->firstOrFail();
            $before = self::snapshot($box);
            $name = trim((string) $data['name']);

            if (MoneyAccounts::nameTaken((string) $box->business_id, $name, (string) $box->account_id)) {
                throw new PettyException('petty_cash.errors.name_taken', [], 'name');
            }

            if ($box->account && $box->account->name_bn !== $name) {
                MoneyAccounts::update($box->account, $name, null, null, false);
            }

            $box->forceFill([
                'custodian_member_id' => $data['custodian_member_id'],
                'float_amount_paisa' => (int) $data['float_paisa'],
                'low_alert_paisa' => $data['low_alert_paisa'] ?? PettySettings::defaultAlert((int) $data['float_paisa']),
                'version' => $box->version + 1,
            ])->save();

            Audit::record('core.ledger.petty.updated', $box,
                summary: __('petty_cash.audit.updated', ['name' => $name], 'bn'),
                changes: ['before' => $before, 'after' => self::snapshot($box->refresh())], business: (string) $box->business_id);

            self::checkAlert($box);

            return $box;
        });
    }

    /**
     * Top the box up (an account_transfer voucher, TR): from another
     * payment account into the box. MSG-M13.17-03 when it is already at
     * its fixed amount; the from-account must hold the amount (online).
     *
     * @param  array{from_account_id: string, amount_paisa: int, date: string, note?: ?string, client_uuid?: ?string}  $data
     *
     * @throws PettyException
     */
    public static function topUp(PettyCashBox $box, array $data, ?string $userId, string $origin = 'web'): Voucher
    {
        if ($box->shortfall() <= 0) {
            throw new PettyException('petty_cash.msg.already_full', [], 'amount');
        }

        if ((string) $data['from_account_id'] === (string) $box->account_id) {
            throw new PettyException('petty_cash.errors.same_account', [], 'from_account_id');
        }

        $from = Account::withoutGlobalScope('business')->where('business_id', $box->business_id)->find($data['from_account_id']);
        $amount = (int) $data['amount_paisa'];

        if (! $from || $from->balance() < $amount) {
            throw new PettyException('petty_cash.errors.from_balance', ['amount' => Money::show(max(0, (int) $from?->balance()))], 'amount');
        }

        $business = Business::query()->findOrFail($box->business_id);

        $voucher = Vouchers::create($business, 'account_transfer', [
            'voucher_date' => $data['date'],
            'notes' => isset($data['note']) && trim((string) $data['note']) !== '' ? trim((string) $data['note']) : __('petty_cash.memo.top_up', ['name' => $box->name()], 'bn'),
            'meta' => ['petty_cash_box_id' => (string) $box->getKey()],
            'client_uuid' => $data['client_uuid'] ?? null,
        ], [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $box->account_id, 'amount_paisa' => $amount],
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $from->getKey(), 'amount_paisa' => $amount],
        ], $userId, $origin);

        self::checkAlert($box->refresh());
        self::checkAlertFor((string) $from->getKey());

        return $voucher;
    }

    /**
     * BR-M13.17-03: stamp and send the one alert when the box falls below
     * its alert level; clear the stamp when it is back. True when an alert
     * went out now.
     */
    public static function checkAlert(PettyCashBox $box, ?int $balance = null): bool
    {
        $balance ??= $box->balance();

        if ($box->isLow($balance)) {
            if ($box->low_alerted_at !== null) {
                return false;
            }

            // Batch 50: a box nobody has filled yet has not fallen to anything.
            if (! DB::table('ledger_lines')->where('business_id', $box->business_id)->where('account_id', $box->account_id)->exists()) {
                return false;
            }

            return DB::transaction(function () use ($box, $balance) {
                // Two at once: the one that sets the stamp tells it.
                $at = now();
                if (PettyCashBox::withoutGlobalScope('business')->whereKey($box->getKey())->whereNull('low_alerted_at')->toBase()->update(['low_alerted_at' => $at]) === 0) {
                    return false;
                }

                $box->forceFill(['low_alerted_at' => $at])->syncOriginalAttribute('low_alerted_at');
                self::notify($box, $balance);

                return true;
            });
        }

        if ($box->low_alerted_at !== null) {
            $box->forceFill(['low_alerted_at' => null])->saveQuietly();
        }

        return false;
    }

    /** checkAlert for the box of this account, if it is one. */
    public static function checkAlertFor(string $accountId): void
    {
        $box = PettyCashBox::withoutGlobalScope('business')->where('account_id', $accountId)->first();

        if ($box) {
            self::checkAlert($box);
        }
    }

    /** Daily check of every box. @return array{boxes: int, alerts: int} */
    public static function runAlerts(): array
    {
        $counts = ['boxes' => 0, 'alerts' => 0];

        PettyCashBox::withoutGlobalScope('business')->with('account')->chunkById(200, function ($boxes) use (&$counts) {
            foreach ($boxes as $box) {
                $counts['boxes']++;
                if (self::checkAlert($box)) {
                    $counts['alerts']++;
                }
            }
        });

        Log::info('petty_cash.alerts', $counts);

        return $counts;
    }

    /** Active members of the current business who may keep a box, id => name. @return array<string, string> */
    public static function custodianOptions(): array
    {
        return Membership::query()->where('status', Membership::ACTIVE)->orderBy('name')->get(['id', 'name', 'user_id', 'role_id'])
            ->mapWithKeys(fn (Membership $m) => [(string) $m->id => (string) $m->name])
            ->all();
    }

    /** The owner's membership id (default keeper). */
    public static function ownerMemberId(Business $business): ?string
    {
        $id = Membership::withoutGlobalScopes()->where('business_id', $business->getKey())->where('user_id', $business->owner_id)
            ->where('status', Membership::ACTIVE)->value('id');

        return $id ? (string) $id : null;
    }

    /** Recent money in and out of the box, newest first: [date, number, voucher_type, in, out, voucher_id]. @return list<array> */
    public static function history(PettyCashBox $box, int $limit): array
    {
        return DB::table('ledger_lines')
            ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')
            ->leftJoin('vouchers', 'vouchers.id', '=', 'ledger_entries.voucher_id')
            ->where('ledger_lines.business_id', $box->business_id)->where('ledger_lines.account_id', $box->account_id)
            ->orderByDesc('ledger_lines.entry_date')->orderByDesc('ledger_entries.posted_at')->limit($limit)
            ->get(['ledger_lines.entry_date', 'ledger_lines.debit', 'ledger_lines.credit', 'ledger_entries.description AS memo', 'ledger_entries.entry_kind', 'vouchers.id AS voucher_id', 'vouchers.number', 'vouchers.voucher_type'])
            ->map(fn ($r) => ['date' => $r->entry_date, 'in' => (int) $r->debit, 'out' => (int) $r->credit, 'memo' => \App\Modules\Home\Support\HomeWords::show($r->memo), 'reversal' => $r->entry_kind === 'reversal',
                'voucher_id' => $r->voucher_id, 'number' => $r->number, 'type' => $r->voucher_type])
            ->all();
    }

    /** MSG-M13.17-01 to who keeps the box and the owner; the link only for who may open the page of the box. */
    private static function notify(PettyCashBox $box, int $balance): void
    {
        $business = Business::query()->find($box->business_id);

        if ($business === null) {
            return;
        }

        $people = array_values(array_unique(array_filter([(string) $box->custodian?->user_id, (string) $business->owner_id])));
        $mayOpen = array_intersect($people, Audience::holders($business, 'core.ledger.petty.view'));
        $texts = ['_dedupe' => $box->getKey().':'.$box->low_alerted_at?->getTimestamp()];
        $now = app()->getLocale();

        try {
            foreach (['bn', 'en'] as $locale) {
                app()->setLocale($locale);
                $texts['title'][$locale] = __('petty_cash.notice.title', ['name' => $box->name()]);
                $texts['body'][$locale] = __('petty_cash.msg.low', ['amount' => Money::show($balance)]);
            }
        } finally {
            app()->setLocale($now);
        }

        $mayOpen === [] || Notify::send($business, array_values($mayOpen), 'petty_cash.low', $texts, route('panel.petty_cash.show', $box, absolute: false));
        ($others = array_values(array_diff($people, $mayOpen))) === [] || Notify::send($business, $others, 'petty_cash.low', $texts);
    }

    /** @return array<string, mixed> */
    private static function snapshot(PettyCashBox $box): array
    {
        return ['name' => $box->account?->name_bn, 'custodian_member_id' => $box->custodian_member_id,
            'float_amount_paisa' => $box->float_amount_paisa, 'low_alert_paisa' => $box->low_alert_paisa];
    }
}
