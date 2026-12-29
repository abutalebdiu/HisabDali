<?php

namespace App\Modules\VetVaccines\Tests;

use App\Modules\Notifications\Models\Notification;
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\VetAnimals\Models\VetAnimal;
use App\Modules\VetVaccines\Support\Consents;
use App\Modules\VetVaccines\Support\SmsRules;
use App\Modules\VetVaccines\Support\Vaccines;
use App\Modules\VetVaccines\Support\VaccineSms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M78.03 SMS before a vaccine day: off at the start, only with a yes, so many days before, in the day, once for an owner and a day, within the limits, never a name of a vaccine. Added by hand (batch 45). */
class VaccineSmsTest extends TestCase
{
    use RefreshDatabase;
    use VetSetup;

    private VetAnimal $cow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpClinic();
        $this->cow = $this->animal();
        $this->given([$this->cow, $this->animal(data: ['species' => 'chicken', 'name' => null, 'count' => 200])], ['next_on' => '2027-02-10']);
    }

    private function on(int $balance = 100, int $before = 1, int $day = 50): void
    {
        SmsRules::save($this->clinic, ['sms' => 1, 'before' => $before, 'sms_day' => $day]);
        $balance > 0 && SmsWallet::credit($this->clinic, $balance, 'purchase');
    }

    private function agree(?VetAnimal $animal = null): void
    {
        Consents::set($this->clinic, (string) ($animal ?? $this->cow)->party_id, true, $this->by);
    }

    /** @return list<string> */
    private function sent(): array
    {
        return SmsMessage::query()->withoutGlobalScope('business')->where('purpose', 'vet_vaccine')->orderBy('created_at')->orderBy('id')->pluck('body')->all();
    }

    public function test_it_goes_once_the_day_before_to_who_agreed(): void
    {
        $this->assertSame(['sms' => 0, 'before' => 1, 'sms_day' => 50, 'sms_month' => 1000], SmsRules::of($this->clinic));
        SmsWallet::credit($this->clinic, 50, 'purchase');
        $this->agree();
        $this->clockAt('2027-02-09 10:00');
        VaccineSms::run();
        $this->assertSame([], $this->sent());

        $this->on();
        $this->clockAt('2027-02-08 10:00');
        VaccineSms::run();
        $this->clockAt('2027-02-09 08:59');
        VaccineSms::run();
        $this->clockAt('2027-02-09 21:00');
        VaccineSms::run();
        $this->assertSame([], $this->sent());
        $this->clockAt('2027-02-09 09:00');
        VaccineSms::run();
        VaccineSms::run();
        $this->assertSame(['নমুনা পশু ক্লিনিক: আপনার পশুর টিকার দিন ১০-০২-২০২৭। পশু ২০১টি।'], $this->sent());
        // On the day itself nothing more goes.
        $this->clockAt('2027-02-10 09:00');
        VaccineSms::run();
        $this->assertCount(1, $this->sent());
    }

    public function test_without_a_yes_with_a_no_and_after_the_day_was_moved(): void
    {
        $this->on(before: 7);
        $this->clockAt('2027-02-04 10:00');
        VaccineSms::run();
        $this->assertSame([], $this->sent());
        Consents::set($this->clinic, (string) $this->cow->party_id, false, $this->by);
        VaccineSms::run();
        $this->agree();
        Party::query()->withoutGlobalScope('business')->whereKey($this->cow->party_id)->update(['sms_opt_out' => true]);
        VaccineSms::run();
        $this->assertSame([], $this->sent());
        Party::query()->withoutGlobalScope('business')->whereKey($this->cow->party_id)->update(['sms_opt_out' => false]);
        // Moved out of the days ahead: only the flock is told of.
        Vaccines::move(Vaccines::query($this->clinic)->where('state', 'planned')->where('animal_id', $this->cow->id)->sole(), '2027-03-20');
        VaccineSms::run();
        $this->assertCount(1, $this->sent());
        $this->assertStringContainsString('পশু ২০০টি', $this->sent()[0]);
    }

    public function test_limits_and_an_empty_balance(): void
    {
        $other = $this->animal('রহিমা', [], '01722222222');
        $this->given($other, ['next_on' => '2027-02-10']);
        $this->agree();
        $this->agree($other);
        $this->on(balance: 0, day: 1);
        $this->clockAt('2027-02-09 10:00');
        VaccineSms::run();
        VaccineSms::run();
        $this->assertSame([], $this->sent());
        $this->assertSame(1, Notification::query()->where('type', 'vet.sms_empty')->where('channel', 'in_app')->count());
        $this->assertNotNull(SmsRules::emptySince($this->clinic->fresh()));
        SmsWallet::credit($this->clinic, 50, 'purchase');
        VaccineSms::run();
        VaccineSms::run();
        $this->assertCount(1, $this->sent());
        $this->assertNull(SmsRules::emptySince($this->clinic->fresh()));
        $this->clockAt('2027-02-09 12:00');
        SmsRules::save($this->clinic, ['sms_day' => 10]);
        VaccineSms::run();
        $this->assertCount(2, $this->sent());
    }

    public function test_by_hand_told_and_the_page(): void
    {
        $party = (string) $this->cow->party_id;
        SmsWallet::credit($this->clinic, 50, 'purchase');
        $send = fn () => $this->from('/panel/vet_vaccines')->post('/panel/vet_sms/send/'.$party, ['day' => '2027-02-10']);
        $send()->assertSessionHas('error');
        $this->get('/panel/vet_vaccines')->assertOk()->assertSee('করিম মিয়া')->assertSee('SMS পেতে রাজি হয়েছেন')->assertSee('আপনার পশুর টিকার দিন');
        $this->post('/panel/vet_sms/consent/'.$party, ['yes' => 1])->assertSessionHas('success');
        $this->get('/panel/vet_vaccines')->assertOk()->assertSee('SMS পাঠান (১টি SMS খরচ)');
        // By hand it goes without the switch, once.
        $send()->assertSessionHas('success');
        $send()->assertSessionHas('error');
        $this->assertCount(1, $this->sent());
        $this->assertStringNotContainsString('এফএমডি', $this->sent()[0]);
        $this->get('/panel/vet_vaccines')->assertOk()->assertSee('SMS গেছে');

        $other = $this->animal('রহিমা', [], null);
        $this->given($other, ['next_on' => '2027-02-10']);
        $told = ['day' => '2027-02-10'];
        $this->post('/panel/vet_sms/told/'.$other->party_id, $told)->assertSessionHas('success');
        $this->post('/panel/vet_sms/told/'.$other->party_id, $told)->assertSessionHas('error');
        $this->delete('/panel/vet_sms/told/'.$other->party_id, $told)->assertSessionHas('success');
        $this->post('/panel/vet_sms/send/'.$other->party_id, $told)->assertSessionHas('error');

        // The switch: Bangla digits, and the most a day.
        $this->get('/panel/vet_sms')->assertOk()->assertSee('সর্বোচ্চ');
        $this->put('/panel/vet_sms', ['sms' => 1, 'before' => '৮', 'sms_day' => '২০', 'sms_month' => '৩০০'])->assertSessionHasErrors('before');
        $this->put('/panel/vet_sms', ['sms' => 1, 'before' => '৩', 'sms_day' => '২০', 'sms_month' => '৩০০'])->assertSessionHasNoErrors();
        $this->assertSame(['sms' => 1, 'before' => 3, 'sms_day' => 20, 'sms_month' => 300], SmsRules::of($this->clinic->fresh()));

        // Another clinic's owner is not reached, and the account going takes the rows along.
        [$user, $clinic] = $this->owner('vet');
        $this->post('/panel/vet_sms/consent/'.$party, ['yes' => 1])->assertNotFound();
        $this->post('/panel/vet_sms/send/'.$party, $told)->assertSessionHas('error');
        DB::table('vet_vaccines')->update(['by_name' => 'নমুনা চিকিৎসক']);
        VaccineSms::forget($this->by);
        $this->assertGreaterThan(0, DB::table('vet_messages')->count());
        $this->clinic->forceFill(['status' => 'closed'])->save();
        VaccineSms::forget($this->by);
        $this->assertSame(0, DB::table('vet_vaccines')->where('business_id', $this->clinic->id)->whereNotNull('by_name')->count());
        $this->assertSame([0, 0], [DB::table('vet_consents')->count(), DB::table('vet_messages')->count()]);
    }
}
