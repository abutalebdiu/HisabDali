<?php

namespace App\Modules\ConBills\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\ConBills\Models\ConMoneyEntry;
use App\Modules\ConBills\Models\ConSecurity;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Ledger\Support\Money;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M45.05 Security for a tender or a work. Money given is a voucher
 * con_security and stands on 1175 until it comes back or is lost
 * (ClientMoney). A guarantee of a bank costs no money here: number, bank,
 * sum and last day are written down, and the app tells before that day.
 * Added by hand (batch 28).
 */
final class Securities
{
    /**
     * @param  array{form_key: string, kind: string, form: string, amount: int, given_on: string, ends_on?: ?string, account_id?: ?string, bank?: ?string, number?: ?string, note?: ?string}  $data
     *
     * @throws BillException closed, ends_before, ends_on, account
     */
    public static function give(ConProject $project, array $data, string $userId): ConSecurity
    {
        return ConBooks::once($project, ConSecurity::class, $data['form_key'], function (ConProject $row, Business $business) use ($data, $userId) {
            $row->isOpen() || throw new BillException('closed', ['state' => $row->stateLabel()]);
            $data['amount'] > 0 || throw new BillException('amount', [], 'amount');
            self::days($data['form'], $data['given_on'], $data['ends_on'] ?? null);
            $security = new ConSecurity;
            $security->forceFill(['id' => $security->newUniqueId(), 'business_id' => $row->business_id, 'project_id' => $row->getKey(), 'kind' => $data['kind'], 'form' => $data['form'], 'amount_paisa' => $data['amount'], 'given_on' => $data['given_on'], 'ends_on' => $data['ends_on'] ?? null,
                'bank' => $data['bank'] ?? null, 'number' => $data['number'] ?? null, 'note' => $data['note'] ?? null, 'form_key' => ConBooks::key($data['form_key']), 'created_by' => $userId]);

            if ($security->isMoney()) {
                $voucher = ConBooks::write($business, 'con_security', $row, $data['given_on'], [ConBooks::line($business, ConBooks::SECURITY, 'debit', $data['amount'], $security->kindLabel('bn')), ConBooks::money($data['account_id'] ?? null, $data['amount'])], $userId, $security->kindLabel('bn'), ['con_security_id' => (string) $security->getKey()], ConBooks::key($data['form_key']));
                $security->forceFill(['voucher_id' => $voucher->getKey()]);
            }

            $security->save();
            self::audit($row, $security, 'given');

            return $security->setRelation('project', $row);
        });
    }

    /** Another last day, or a number that was missing. @param array{ends_on: ?string, bank?: ?string, number?: ?string, note?: ?string} $data @throws BillException */
    public static function change(ConSecurity $security, array $data): ConSecurity
    {
        return DB::transaction(function () use ($security, $data) {
            [$project, $row] = self::lock($security);
            self::days($row->form, $row->given_on->toDateString(), $data['ends_on'] ?? null);
            $was = $row->ends_on?->toDateString();
            $row->forceFill(['ends_on' => $data['ends_on'] ?? null, 'bank' => $data['bank'] ?? null, 'number' => $data['number'] ?? null, 'note' => $data['note'] ?? null])->save();
            self::audit($project, $row, 'changed', Audit::compare(['ends_on' => $was], ['ends_on' => $row->ends_on?->toDateString()]));

            return $row;
        });
    }

    /** The paper of a guarantee came back, or it ended. @throws BillException not_guarantee, before_given */
    public static function close(ConSecurity $security, string $day, ?string $note): ConSecurity
    {
        return DB::transaction(function () use ($security, $day, $note) {
            [$project, $row] = self::lock($security);

            if ($row->isMoney()) {
                throw new BillException('not_guarantee');
            }
            if ($row->closed_on !== null) {
                return $row;
            }

            $day >= $row->given_on->toDateString() || throw new BillException('before_given', ['day' => Display::date($row->given_on)], 'day');
            $row->forceFill(['closed_on' => $day, 'closed_note' => $note])->save();
            self::audit($project, $row, 'closed');

            return $row;
        });
    }

    /** What of the money is still out. */
    public static function held(ConSecurity $security): int
    {
        return self::heldMany([$security])[(string) $security->getKey()];
    }

    /** @param iterable<ConSecurity> $securities @return array<string, int> by id; a guarantee is 0 */
    public static function heldMany(iterable $securities): array
    {
        $rows = collect($securities);
        $live = DB::table('vouchers')->whereIn('id', $rows->pluck('voucher_id')->filter()->all())->where('status', Voucher::POSTED)->pluck('id')->flip();
        $gone = ConMoneyEntry::query()->withoutGlobalScope('business')->standing()->whereIn('security_id', $rows->map(fn (ConSecurity $s) => (string) $s->getKey())->all())->groupBy('security_id')->selectRaw('security_id, SUM(amount_paisa) AS n')->pluck('n', 'security_id');

        return $rows->mapWithKeys(fn (ConSecurity $s) => [(string) $s->getKey() => isset($live[(string) $s->voucher_id]) ? $s->amount_paisa - (int) ($gone[(string) $s->getKey()] ?? 0) : 0])->all();
    }

    /**
     * open (money still out or a guarantee that runs), part (some came back), late (its day is over), done, void (its voucher was taken back).
     * Needs the voucher loaded.
     */
    public static function state(ConSecurity $security, int $held, ?string $today = null): string
    {
        $late = $security->ends_on !== null && $security->ends_on->toDateString() < ($today ?? BillSettings::today());

        return match (true) {
            ! $security->isMoney() => $security->closed_on !== null ? 'done' : ($late ? 'late' : 'open'),
            ! $security->voucher?->isPosted() => 'void',
            $held <= 0 => 'done',
            $late => 'late',
            $held < $security->amount_paisa => 'part',
            default => 'open',
        };
    }

    private static function days(string $form, string $given, ?string $ends): void
    {
        $form === 'money' || $ends !== null || throw new BillException('ends_on', [], 'ends_on');
        $ends === null || $ends >= $given || throw new BillException('ends_before', [], 'ends_on');
    }

    /** @return array{0: ConProject, 1: ConSecurity} */
    private static function lock(ConSecurity $security): array
    {
        return [Projects::lock($security->project), ConSecurity::query()->withoutGlobalScope('business')->whereKey($security->getKey())->lockForUpdate()->firstOrFail()];
    }

    /** @param array<string, mixed> $changes */
    private static function audit(ConProject $project, ConSecurity $security, string $event, array $changes = []): void
    {
        Audit::record('service.contractor.security.'.$event, $security, summary: __('con_bills.audit.security_'.$event, ['project' => $project->name, 'kind' => $security->kindLabel('bn'), 'form' => __('con_bills.security.forms.'.$security->form, [], 'bn'), 'amount' => Money::show($security->amount_paisa)], 'bn'), changes: $changes, business: Business::query()->find($project->business_id));
    }
}
