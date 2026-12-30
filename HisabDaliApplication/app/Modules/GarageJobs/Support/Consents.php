<?php

namespace App\Modules\GarageJobs\Support;

use App\Models\Business;
use App\Modules\GarageJobs\Models\GarageJob as J;
use App\Modules\GarageJobs\Models\GarageJobConsent as C;
use App\Modules\Stock\Support\Num;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M84.02 What the customer agreed to: who said it, how, on which day and up to
 * which sum. The only writer of garage_job_consents; a row is never changed,
 * more work gets a new one.
 *
 * The garage's own rule (Settings): without a yes no work, and a new yes when
 * the lines come to more than was agreed plus what the owner allows. Work
 * under warranty that costs nothing needs no yes.
 *
 * The sum is the one the customer pays, VAT with it (with_vat, batch 51). A
 * yes of before that was given for the lines without VAT and is still held
 * against them.
 *
 * Added by hand (batch 47).
 */
final class Consents
{
    /** The newest one. */
    public static function last(J $job): ?C
    {
        return C::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    /** Up to which sum nobody has to ask again; null = nobody has said yes yet. */
    public static function limit(J $job, ?Business $business = null): ?int
    {
        $last = self::last($job);

        if ($last === null) {
            return null;
        }

        $set = Settings::of($business ?? Business::query()->findOrFail($job->business_id));

        return $last->agreed_paisa + match ($set['more_kind']) {
            'taka' => Num::parse((string) $set['more_value'], 2),
            // Two decimals of a percent: 12.5 percent = 1250.
            'percent' => intdiv($last->agreed_paisa * Num::parse((string) $set['more_value'], 2), 10000),
            default => 0,
        };
    }

    /**
     * The customer has to be asked first: before the work, and before the bill.
     *
     * @param  array{pays: int, sum: int}|null  $now  what it comes to: what the customer pays, and that without VAT on top; null = by the lines of the card
     */
    public static function missing(J $job, ?array $now = null, ?Business $business = null): bool
    {
        $business ??= Business::query()->findOrFail($job->business_id);

        if ($job->refused() || (int) Settings::of($business)['ask_yes'] !== 1) {
            return false;
        }

        $now ??= Lines::pays($job, $business);

        if ($job->free && $now['pays'] === 0) {
            return false;
        }

        $limit = self::limit($job, $business);

        return $limit === null || (self::last($job)->with_vat ? $now['pays'] : $now['sum']) > $limit;
    }

    /**
     * He said yes. With $data['start'] the work begins with the same press.
     *
     * @param  array<string, mixed>  $data  agreed_paisa (null = what the lines come to), said_by, how, said_on, words, start
     *
     * @throws GarageJobException state, refused, agreed, how, said_on
     */
    public static function give(J $job, array $data, string $userId): C
    {
        return DB::transaction(function () use ($job, $data, $userId) {
            $row = Jobs::lock($job);
            Jobs::assertOpen($row);
            $row->refused() && throw new GarageJobException('refused');
            $estimate = Lines::pays($row)['pays'];
            $paisa = isset($data['agreed_paisa']) ? (int) $data['agreed_paisa'] : $estimate;
            $day = filled($data['said_on'] ?? null) ? (string) $data['said_on'] : Jobs::today();

            // Without lines and without a sum nobody knows what he said yes to.
            if ($paisa < 0 || $paisa > 100 * (int) Settings::get('price_max_taka') * 10 || ($paisa === 0 && ! $row->free)) {
                throw new GarageJobException('agreed', [], 'agreed');
            }
            if (! in_array($data['how'] ?? null, C::HOW, true)) {
                throw new GarageJobException('how', [], 'how');
            }
            if ($day > Jobs::today() || $day < $row->takenOn()) {
                throw new GarageJobException('said_on', [], 'said_on');
            }

            $yes = new C;
            $yes->forceFill(['job_id' => $row->getKey(), 'business_id' => $row->business_id, 'agreed_paisa' => $paisa, 'estimate_paisa' => $estimate, 'with_vat' => true, 'said_by' => Jobs::text($data['said_by'] ?? null, 60), 'how' => $data['how'], 'said_on' => $day, 'words' => Jobs::text($data['words'] ?? null, 200), 'created_by' => $userId, 'created_at' => now()])->save();
            Audit::record('service.garage.job.agreed', $row->operation, summary: __('garage_jobs.audit.agreed', ['code' => $row->code(), 'how' => __('garage_jobs.how.'.$yes->how, [], 'bn')], 'bn'), business: $row->business_id);

            if (($data['start'] ?? false) && in_array($row->step, [J::TAKEN, J::LOOKING, J::WAITING_YES], true) && ! self::missing($row)) {
                Steps::put($row, J::WORKING, $userId);
            }

            $job->setRawAttributes($row->getAttributes(), true);

            return $yes;
        });
    }
}
