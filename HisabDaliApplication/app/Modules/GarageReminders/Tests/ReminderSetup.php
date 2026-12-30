<?php

namespace App\Modules\GarageReminders\Tests;

use App\Modules\GarageBills\Tests\BillSetup;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageReminders\Models\GarageReminder;
use App\Modules\GarageReminders\Support\Consents;
use App\Modules\GarageReminders\Support\ReminderException;
use App\Modules\GarageReminders\Support\Reminders;
use App\Modules\GarageReminders\Support\SmsRules;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\GarageVehicles\Support\Vehicles;
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;

/** M84.05 The garage of BillSetup with a motorcycle of রহিম উদ্দিন whose meter said 12,000 on 26 December 2026. Added by hand (batch 47). */
trait ReminderSetup
{
    use BillSetup;

    protected GarageJob $job;

    protected GarageVehicle $vehicle;

    protected Party $rahim;

    protected function setUpReminders(): void
    {
        $this->setUpGarage();
        $this->job = $this->job();
        $this->vehicle = $this->job->vehicle;
        $this->rahim = $this->job->party;
    }

    /** What the meter said on a day before or after. */
    protected function read(string $day, int $km): void
    {
        Vehicles::read($this->vehicle, $day, $km, $this->by, true);
    }

    protected function remind(array $data): GarageReminder
    {
        return Reminders::write($this->vehicle, $data + ['work' => 'ইঞ্জিন অয়েল'], $this->by);
    }

    /** Both switches on, with limits and SMS to spend. */
    protected function smsOn(array $more = [], int $balance = 100): void
    {
        SmsRules::save($this->garage, $more + ['ready' => 1, 'service' => 1, 'before' => 2, 'sms_day' => 20, 'sms_month' => 200]);
        $balance > 0 && SmsWallet::credit($this->garage, $balance, 'purchase');
    }

    protected function agrees(bool $yes = true): void
    {
        Consents::set($this->garage, (string) $this->rahim->getKey(), $yes, $this->by);
    }

    /** @return list<string> */
    protected function sent(string $purpose): array
    {
        return SmsMessage::query()->withoutGlobalScope('business')->where('purpose', $purpose)->orderBy('created_at')->orderBy('id')->pluck('body')->all();
    }

    protected function no(string $reason, \Closure $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (ReminderException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());
        }
    }
}
