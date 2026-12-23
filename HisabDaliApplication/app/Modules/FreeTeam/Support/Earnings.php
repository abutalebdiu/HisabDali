<?php

namespace App\Modules\FreeTeam\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\FreeInvoices\Support\Invoices;
use App\Modules\FreeProjects\Models\FreeProject;
use App\Modules\FreeTeam\Models\FreeTeamEarning;
use App\Modules\FreeTeam\Models\FreeTeamPerson;
use App\Modules\FreeTeam\Models\FreeTeamWork;
use App\Modules\FreeTime\Support\Time;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M47.04 The only writer of free_team_earnings: what somebody earned on a
 * project, each with its voucher.
 *
 *     free_team: Dr 5976 Team and subcontractors (project) / Cr 2020 or 2010 the person
 *
 *  - hours: the approved minutes of the person up to a day less those that
 *    were written before, times the taka of an hour, so no minute counts
 *    twice even when it was approved late;
 *  - a piece: the whole or a part of what was agreed, or a sum without an
 *    agreement; more than agreed needs a yes and a reason;
 *  - percent: of all the money of the project so far, less what was written
 *    of it before; the sum it is reckoned from is typed and kept.
 *
 * Undone by taking the voucher back. Added by hand (batch 29).
 */
final class Earnings
{
    /** Every entry of hours there can be. */
    private const FIRST = '2000-01-01';

    /**
     * @param  array{basis: string, day: string, key: string, hour?: ?int, amount?: ?int, base?: ?int, what?: ?string, yes?: bool, reason?: ?string, finished?: bool}  $data  sums in paisa
     *
     * @throws \App\Modules\FreeProjects\Support\FreeException|\App\Modules\Ledger\Support\PostingException
     */
    public static function write(FreeProject $project, FreeTeamPerson $person, ?FreeTeamWork $work, array $data, string $userId): FreeTeamEarning
    {
        return DB::transaction(function () use ($project, $person, $work, $data, $userId) {
            $project = Works::open($project);
            $person = People::lock($person);
            $business = Business::query()->findOrFail($project->business_id);
            (string) $person->business_id === (string) $project->business_id || throw Refuse::because('person', [], 'person_id');
            $old = FreeTeamEarning::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['key'])->first();

            if ($old !== null) {
                return $old;
            }

            $work = $work === null ? null : Works::lock($work);
            $work === null || ((string) $work->project_id === (string) $project->getKey() && (string) $work->person_id === (string) $person->getKey() && $work->basis === $data['basis']) || throw Refuse::because('work', [], 'work_id');
            $work === null || $work->isOpen() || throw Refuse::because('work_closed', [], 'work_id');

            $row = match ($data['basis']) {
                FreeTeamEarning::HOURS => self::hours($project, $person, $data),
                FreeTeamEarning::PERCENT => self::percent($project, $work, $data),
                default => self::piece($work, $data),
            };

            $what = $row['what'] ?? null;
            $words = __('free_team.voucher_words.'.$data['basis'], ['time' => self::time((int) ($row['minutes'] ?? 0), 'bn'), 'what' => (string) $what], 'bn');
            $amount = $row['amount_paisa'];
            $voucher = Vouchers::create($business, 'free_team', [
                'voucher_date' => $data['day'], 'party_id' => (string) $person->party_id, 'operation_id' => (string) $project->getKey(), 'client_uuid' => $data['key'],
                'notes' => mb_substr($project->name.', '.trim($words), 0, 200), 'meta' => ['free_team_person_id' => (string) $person->getKey()],
            ], [
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::account($business, Team::COST), 'side' => 'debit', 'amount_paisa' => $amount, 'operation_id' => (string) $project->getKey()],
                ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::account($business, $person->account()), 'side' => 'credit', 'amount_paisa' => $amount],
            ], $userId);

            $earning = new FreeTeamEarning;
            $earning->forceFill($row + ['business_id' => $business->getKey(), 'person_id' => $person->getKey(), 'project_id' => $project->getKey(), 'work_id' => $work?->getKey(), 'basis' => $data['basis'], 'on_day' => $data['day'],
                'voucher_id' => $voucher->getKey(), 'form_key' => $data['key'], 'created_by' => $userId])->save();
            $earning->setRelation('voucher', $voucher)->setRelation('person', $person)->setRelation('project', $project);
            Audit::record('service.freelance.team.earned', $earning, summary: __('free_team.audit.earned', ['name' => $person->name(), 'project' => $project->name], 'bn'), meta: array_filter(['reason' => $row['over_reason'] ?? null]), business: $business);
            $work !== null && ($data['finished'] ?? false) && Works::move($work, FreeTeamWork::DONE);

            return $earning;
        });
    }

    /** It was a mistake: no longer owed, and the hours can be written again. @throws \App\Modules\Vouchers\Support\VoucherException */
    public static function undo(FreeTeamEarning $earning, string $reason, string $userId): void
    {
        DB::transaction(function () use ($earning, $reason, $userId) {
            $person = People::lock($earning->person);
            $earning->refresh()->load('voucher');
            $earning->stands() || throw Refuse::because('undone');
            Vouchers::reverse($earning->voucher, $reason, $userId);
            Audit::record('service.freelance.team.earning_undone', $earning, summary: __('free_team.audit.earning_undone', ['name' => $person->name()], 'bn'), meta: ['reason' => $reason], business: (string) $earning->business_id);
        });
    }

    /** Approved minutes of the person on the project up to a day that nothing was written for yet. */
    public static function minutes(FreeProject $project, FreeTeamPerson $person, string $until): int
    {
        $counted = (int) FreeTeamEarning::query()->withoutGlobalScope('business')->where('person_id', $person->getKey())->where('project_id', $project->getKey())->where('basis', FreeTeamEarning::HOURS)->standing()->sum('minutes');

        return max(0, Time::approved($project, (string) $person->party_id, self::FIRST, $until) - $counted);
    }

    /** Approved hours nothing was written for yet. @return array<string, int> project id => minutes, open projects or not */
    public static function waiting(FreeTeamPerson $person): array
    {
        $approved = Time::ofParty((string) $person->business_id, (string) $person->party_id)->approved()->groupBy('project_id')->selectRaw('project_id, sum(minutes) as n')->pluck('n', 'project_id');
        $counted = FreeTeamEarning::query()->withoutGlobalScope('business')->where('person_id', $person->getKey())->where('basis', FreeTeamEarning::HOURS)->standing()->groupBy('project_id')->selectRaw('project_id, sum(minutes) as n')->pluck('n', 'project_id');

        return $approved->map(fn ($n, $id) => (int) $n - (int) ($counted[$id] ?? 0))->filter(fn (int $n) => $n > 0)->all();
    }

    /** All the money that came in on the project so far, in paisa. */
    public static function received(FreeProject $project): int
    {
        return max(0, (int) Invoices::figures($project)['received']);
    }

    /** "2 hours 30 minutes". */
    public static function time(int $minutes, ?string $locale = null): string
    {
        [$h, $m] = [intdiv($minutes, 60), $minutes % 60];
        $n = fn (int $v) => \App\Modules\Notifications\Support\Render::digits((string) $v, $locale ?? app()->getLocale());

        return implode(' ', array_filter([$h > 0 ? __('free_team.time.hours', ['n' => $n($h)], $locale) : null, $m > 0 || $h === 0 ? __('free_team.time.minutes', ['n' => $n($m)], $locale) : null]));
    }

    /** amount × n ÷ d to the nearest paisa, half up. */
    public static function share(int $amount, int $n, int $d): int
    {
        return (int) bcdiv(bcadd(bcmul((string) $amount, (string) (2 * $n), 0), (string) $d, 0), (string) (2 * $d), 0);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function hours(FreeProject $project, FreeTeamPerson $person, array $data): array
    {
        $rate = (int) ($data['hour'] ?? 0);
        $rate > 0 || throw Refuse::because('rate_missing', [], 'hour');
        $minutes = self::minutes($project, $person, $data['day']);
        $minutes > 0 || throw Refuse::because('no_hours', ['name' => $person->name(), 'date' => Display::date(\Illuminate\Support\Carbon::parse($data['day']))], 'day');
        $amount = self::share($rate, $minutes, 60);
        $amount > 0 || throw Refuse::because('sum_missing', [], 'hour');

        return ['minutes' => $minutes, 'hour_paisa' => $rate, 'amount_paisa' => $amount, 'what' => $data['what'] ?? null];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function piece(?FreeTeamWork $work, array $data): array
    {
        $left = $work === null ? null : max(0, $work->total_paisa - Works::done([$work])[(string) $work->getKey()]);
        $amount = (int) ($data['amount'] ?? 0);
        $amount > 0 || throw Refuse::because('sum_missing', [], 'amount');
        $what = $data['what'] ?? $work?->what;
        blank($what) && throw Refuse::because('what_missing', [], 'what');
        $over = $left !== null && $amount > $left;
        $over && self::yes($data, 'over_agreed', ['sum' => Money::show($amount - $left)]);

        return ['amount_paisa' => $amount, 'what' => $what, 'over_reason' => $over ? $data['reason'] : null];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function percent(FreeProject $project, ?FreeTeamWork $work, array $data): array
    {
        $work !== null || throw Refuse::because('percent_work', [], 'work_id');
        $came = self::received($project);
        $base = ($data['base'] ?? null) === null ? $came : (int) $data['base'];
        $over = $base > $came;
        $over && self::yes($data, 'over_received', ['sum' => Money::show($came)]);
        $amount = self::share($base, $work->percent_bp, 10000) - Works::done([$work])[(string) $work->getKey()];
        $amount > 0 || throw Refuse::because('nothing_more', ['sum' => Money::show($base)], 'base');

        return ['percent_bp' => $work->percent_bp, 'base_paisa' => $base, 'amount_paisa' => $amount, 'what' => $data['what'] ?? $work->what, 'over_reason' => $over ? $data['reason'] : null];
    }

    /** @param array<string, mixed> $data @param array<string, mixed> $values */
    private static function yes(array $data, string $reason, array $values): void
    {
        ($data['yes'] ?? false) && filled($data['reason'] ?? null) || throw Refuse::because($reason, $values, 'over');
    }

    private static function account(Business $business, string $code): string
    {
        return (string) SystemAccounts::ensure($business, $code)->getKey();
    }
}
