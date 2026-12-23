<?php

namespace App\Modules\ConCosts\Support;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\ConCosts\Models\ConCostRow;
use App\Modules\ConMaterials\Support\Materials;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\ConProjects\Support\ProjectSettings;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\IncomeExpense\Support\IncomeExpenseSettings;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M45.02 The writer of a site's costs. A cost is an ordinary expense voucher
 * (EX) with the project as operation, so it stands on the pages of expenses
 * too; what the voucher cannot hold (the machine, its hours, the rate) is a
 * con_cost_rows row, of which this class is the only writer. Whether a cost
 * stands is always read from its voucher.
 *
 * Added by hand (batch 28).
 */
final class Costs
{
    public const HIRE = 'hire';

    public const MATERIAL = 'material';

    public const OTHER = 'other';

    /** Another heading of the business (account_id). */
    public const HEADING = 'heading';

    public const KINDS = [self::HIRE, self::MATERIAL, self::OTHER, self::HEADING];

    /** The heading of each kind; made the first time. */
    public const ACCOUNTS = [self::HIRE => '5993', self::MATERIAL => '5992', self::OTHER => '5994'];

    /**
     * @param  array<string, mixed>  $data  kind, account_id (heading), what, amount_paisa (hire: may be empty when qty and rate_paisa are there), day, note, receipt_no, form_key,
     *                                      paid_paisa (null = all of it) and payment_account_id, party_id or party_name (needed when something is owed), and for hire: machine, asset_id, qty, per, rate_paisa
     *
     * @throws CostException over, day_ahead, amount, heading, paid_from, paid_more, owed_whom, party_there, asset
     */
    public static function create(ConProject $project, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($project, $data, $userId) {
            [$row, $business] = self::under($project, $data);

            if (filled($data['form_key'] ?? null) && ($old = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower((string) $data['form_key']))->first()) !== null) {
                return $old;
            }

            $kind = in_array($data['kind'] ?? null, self::KINDS, true) ? (string) $data['kind'] : self::OTHER;
            $hire = $kind === self::HIRE;
            $qty = $hire && filled($data['qty'] ?? null) ? round((float) $data['qty'], 2) : null;
            $rate = $hire && filled($data['rate_paisa'] ?? null) ? (int) $data['rate_paisa'] : null;
            $amount = filled($data['amount_paisa'] ?? null) ? (int) $data['amount_paisa'] : ($qty !== null && $rate !== null ? (int) round($qty * $rate) : 0);

            if ($amount <= 0) {
                throw new CostException($hire ? 'amount_or_rate' : 'amount', [], 'amount');
            }

            $paid = ($data['paid_paisa'] ?? null) === null ? $amount : (int) $data['paid_paisa'];

            if ($paid > $amount) {
                throw new CostException('paid_more', [], 'paid_now');
            }
            if ($paid > 0 && blank($data['payment_account_id'] ?? null)) {
                throw new CostException('paid_from', [], 'payment_account_id');
            }

            $party = self::party($business, $data);

            if ($paid < $amount && $party === null) {
                throw new CostException('owed_whom', [], 'party_id');
            }

            $asset = $hire ? self::asset($business, $data['asset_id'] ?? null) : null;
            $voucher = CategoryVouchers::record($business, 'expense', [
                'voucher_date' => (string) $data['day'], 'party_id' => $party?->getKey(), 'operation_id' => (string) $row->operation_id, 'receipt_no' => $data['receipt_no'] ?? null, 'notes' => $data['note'] ?? null, 'client_uuid' => $data['form_key'] ?? null,
                'lines' => [['account_id' => self::account($business, $kind, $data['account_id'] ?? null), 'amount_paisa' => $amount, 'description' => self::words($data, $asset)]],
                'payments' => $paid > 0 ? [['account_id' => (string) $data['payment_account_id'], 'amount_paisa' => $paid]] : [],
            ], $userId);

            if ($hire && ($qty !== null || $rate !== null || $asset !== null || filled($data['machine'] ?? null))) {
                self::row($row, $data, $userId, ['voucher_id' => $voucher->getKey(), 'asset_id' => $asset?->getKey(), 'qty' => $qty, 'per' => $qty === null && $rate === null ? null : self::per($data), 'rate_paisa' => $rate]);
            }

            return $voucher;
        });
    }

    /**
     * The business's own machine worked here: no money, only how long.
     *
     * @param  array<string, mixed>  $data  asset_id, qty, per, day, machine, note, form_key
     *
     * @throws CostException over, day_ahead, asset, time
     */
    public static function ownMachine(ConProject $project, array $data, string $userId): ConCostRow
    {
        return DB::transaction(function () use ($project, $data, $userId) {
            [$row, $business] = self::under($project, $data);

            if (filled($data['form_key'] ?? null) && ($old = ConCostRow::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first()) !== null) {
                return $old;
            }

            $asset = self::asset($business, $data['asset_id'] ?? null) ?? throw new CostException('asset', [], 'asset_id');

            if (blank($data['qty'] ?? null) || (float) $data['qty'] <= 0) {
                throw new CostException('time', [], 'qty');
            }

            $made = self::row($row, $data, $userId, ['asset_id' => $asset->getKey(), 'qty' => $data['qty'], 'per' => self::per($data), 'form_key' => $data['form_key'] ?? null]);
            Audit::record('service.contractor.cost.machine', $made, summary: __('con_costs.audit.machine', ['machine' => $asset->label(), 'project' => $row->name], 'bn'), business: $business);

            return $made;
        });
    }

    /** Taken back on the page of the site: only a voucher that is wholly of this project. @throws CostException not_whole */
    public static function reverse(Voucher $voucher, string $reason, string $userId): Voucher
    {
        if (! self::isWhole($voucher)) {
            throw new CostException('not_whole', ['number' => $voucher->number], 'reason');
        }

        return Vouchers::reverse($voucher, $reason, $userId);
    }

    /** A day of an own machine written wrongly. */
    public static function undoMachine(ConCostRow $row, string $reason, string $userId): void
    {
        DB::transaction(function () use ($row, $reason, $userId) {
            $row = ConCostRow::query()->withoutGlobalScope('business')->whereKey($row->getKey())->whereNull('voucher_id')->lockForUpdate()->firstOrFail();

            if ($row->undone_at === null) {
                $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 250)])->save();
                Audit::record('service.contractor.cost.machine_undone', $row, summary: __('con_costs.audit.machine_undone', ['machine' => $row->machineLabel(), 'reason' => $reason], 'bn'), business: (string) $row->business_id);
            }
        });
    }

    /** An expense voucher with one project on it and nothing of another. */
    public static function isWhole(Voucher $voucher): bool
    {
        return $voucher->voucher_type === 'expense' && $voucher->operation_id !== null
            && ! VoucherLine::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->whereNotNull('operation_id')->where('operation_id', '!=', $voucher->operation_id)->exists();
    }

    /**
     * From the books, whatever page wrote them: hire (5993), material (5992, bought and used at once: what M45.04 took out of the stock is not in it) and other (5994 and every other expense but wages, tax and lost securities).
     *
     * @return array{hire: int, other: int, material: int}
     */
    public static function figures(ConProject $project): array
    {
        $sums = CostBook::sums((string) $project->business_id, [(string) $project->operation_id])[(string) $project->operation_id] ?? [];
        $stock = Materials::figures($project)['used'];

        return ['hire' => $sums['hire'] ?? 0, 'other' => $sums['other'] ?? 0, 'material' => ($sums['materials'] ?? 0) - $stock];
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @return array{0: ConProject, 1: Business} */
    private static function under(ConProject $project, array $data): array
    {
        $row = Projects::lock($project);

        if (! $row->isOpen()) {
            throw new CostException('over', ['project' => $row->name, 'state' => $row->stateLabel()], 'project_id');
        }
        if ((string) $data['day'] > ProjectSettings::today()) {
            throw new CostException('day_ahead', [], 'day');
        }

        return [$row, Business::query()->findOrFail($row->business_id)];
    }

    private static function account(Business $business, string $kind, mixed $given): string
    {
        if (isset(self::ACCOUNTS[$kind])) {
            return (string) SystemAccounts::ensure($business, self::ACCOUNTS[$kind])->getKey();
        }

        $id = Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable()->headings('expense')->whereNotIn('code', IncomeExpenseSettings::codes('not_offered.expense'))->whereKey($given)->value('id');

        return $id === null ? throw new CostException('heading', [], 'account_id') : (string) $id;
    }

    /** One picked, or a new name. A name that stands already is not taken for the same person. @param array<string, mixed> $data */
    private static function party(Business $business, array $data): ?Party
    {
        $find = fn () => Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());

        if (filled($data['party_id'] ?? null)) {
            return $find()->find($data['party_id']) ?? throw new CostException('owed_whom', [], 'party_id');
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($data['party_name'] ?? '')));

        if ($name === '') {
            return null;
        }

        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['con_costs.party:'.$business->getKey()]);

        if ($find()->where('status', Party::ACTIVE)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
            throw new CostException('party_there', ['name' => $name], 'party_name');
        }

        $party = new Party(['name' => mb_substr($name, 0, 100)]);
        $party->forceFill(['business_id' => $business->getKey()])->save();
        CategoryVouchers::giveRole((string) $party->getKey(), 'supplier');
        Audit::record('core.party.party.created', $party, summary: __('con_costs.audit.party', ['name' => $party->name], 'bn'), meta: ['roles' => ['supplier']], business: $business);

        return $party;
    }

    private static function asset(Business $business, mixed $id): ?Asset
    {
        return blank($id) ? null : (Asset::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('asset_type', IncomeExpenseSettings::codes('machine_types'))->find($id) ?? throw new CostException('asset', [], 'asset_id'));
    }

    /** @param array<string, mixed> $data */
    private static function per(array $data): string
    {
        $all = (array) ProjectSettings::get('machine_per');

        return in_array($data['per'] ?? null, $all, true) ? (string) $data['per'] : 'day';
    }

    /** What the line of the voucher says. @param array<string, mixed> $data */
    private static function words(array $data, ?Asset $asset): ?string
    {
        $words = implode(' · ', array_unique(array_filter([trim((string) ($data['what'] ?? '')), trim((string) ($data['machine'] ?? '')), $asset?->label()])));

        return $words === '' ? null : mb_substr($words, 0, 200);
    }

    /** @param array<string, mixed> $data @param array<string, mixed> $more */
    private static function row(ConProject $project, array $data, string $userId, array $more): ConCostRow
    {
        $row = (new ConCostRow)->forceFill($more + [
            'business_id' => $project->business_id, 'project_id' => $project->getKey(), 'day' => $data['day'], 'machine' => filled($data['machine'] ?? null) ? mb_substr(trim((string) $data['machine']), 0, 120) : null,
            'note' => isset($more['voucher_id']) || blank($data['note'] ?? null) ? null : mb_substr((string) $data['note'], 0, 200), 'created_by' => $userId,
        ]);
        $row->save();

        return $row;
    }
}
