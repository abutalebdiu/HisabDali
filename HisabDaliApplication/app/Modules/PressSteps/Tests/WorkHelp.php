<?php

namespace App\Modules\PressSteps\Tests;

use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressJobs\Support\Jobs;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressSteps\Support\JobSteps;

/** M46.03 A job and its steps for the tests of steps, proofs and deliveries, with PressSetup. Added by hand (batch 29). */
trait WorkHelp
{
    protected function job(array $more = []): PressJob
    {
        return Jobs::create($this->press, array_replace(['form_key' => $this->key(), 'party_id' => (string) $this->school->getKey(), 'name' => 'ভর্তি লিফলেট', 'kind' => 'leaflet', 'quantity' => 1000, 'due_on' => '2026-12-28', 'price_paisa' => 593900], $more), $this->pressUserId);
    }

    /** The name of the step in hand, or null. */
    protected function at(PressJob $job): ?string
    {
        return JobSteps::current(JobSteps::of($job))?->name;
    }

    /** The step in hand is done. */
    protected function step(PressJob $job, array $answers = []): PressJob
    {
        JobSteps::done($job, (string) JobSteps::current(JobSteps::of($job))->getKey(), $this->pressUserId, $answers);

        return $job->refresh();
    }

    protected function refused(string $reason, callable $do): void
    {
        try {
            $do();
        } catch (PressException $e) {
            $this->assertSame($reason, $e->reason);

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    /** No missing word and no Blade left over. */
    protected function words(string $url): void
    {
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/press_(rates|estimates|jobs|steps|proofs|deliveries)\.[a-z]/', (string) preg_replace('/(name|href|action)="[^"]*"/', '', $html), $url);
        $this->assertDoesNotMatchRegularExpression('/@(if|else|end|allowed|foreach|include|unless|php|error|class)/', $html, $url);
    }
}
