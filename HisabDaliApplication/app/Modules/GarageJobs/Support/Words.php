<?php

namespace App\Modules\GarageJobs\Support;

use App\Models\Business;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Illuminate\Support\Collection;

/** M84.02 What a job card says in words, to send from the own phone: the estimate while nothing is decided, "ready" once it is. No mobile and no cost of the garage. Added by hand (batch 47). */
final class Words
{
    /** @param Collection<int, GarageJobLine> $lines @param list<string> $free ids of lines under warranty */
    public static function of(Business $business, GarageJob $job, Collection $lines, bool $asks, array $free = []): string
    {
        $t = fn (string $key, array $v = []) => (string) __('garage_jobs.text.'.$key, $v);
        $sums = Lines::pays($job, $business, $lines, $free);
        $out = [$t('hello', ['business' => $business->name]), $t('job', ['n' => $job->number(), 'vehicle' => $job->vehicle?->paperLabel()])];

        if ($job->state === GarageJob::READY) {
            $out[] = $t('ready');
        } elseif ($job->working()) {
            foreach ($lines->where('kind', '!=', GarageJobLine::OWN) as $line) {
                $out[] = $t('line', ['name' => trim($line->name.' '.$line->qtyText()), 'sum' => in_array((string) $line->getKey(), $free, true) ? __('garage_jobs.free') : ($line->total() === null ? $t('later') : Money::show((int) $line->total()))]);
            }

            $sums['added'] > 0 && $out[] = $t('vat', ['sum' => Money::show($sums['added'])]);
            $sums['pays'] > 0 && $out[] = $t('total', ['sum' => Money::show($sums['pays'])]);
            $job->promised_on === null || $out[] = $t('promised', ['day' => Display::date($job->promised_on)]);
            $asks && $lines->isNotEmpty() && $out[] = $t('ask');
        }

        return implode("\n", $out);
    }
}
