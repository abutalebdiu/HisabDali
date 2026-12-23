<?php

namespace App\Modules\Travellers\Tests;

use App\Models\AuditLog;
use App\Modules\Travellers\Support\TravellerException;
use App\Modules\Travellers\Support\Travellers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M44.02 What is kept of a traveller, how it is kept, and what a journey still needs. Added by hand (batch 27). */
class TravellerPapersTest extends TestCase
{
    use RefreshDatabase;
    use TravelSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTravel();
    }

    public function test_numbers_birth_day_and_health_are_not_readable_in_the_table(): void
    {
        $me = (string) $this->agencyOwner->getKey();
        Travellers::save($this->agency, $this->fatema, ['visa' => 'V 998 877-66', 'mobile' => '০১৭১১৯৯৮৮৭৭', 'hajj_prereg' => 'PR5566', 'health_note' => 'হুইলচেয়ার লাগবে', 'health_agreed' => true], $me);
        $raw = json_encode(DB::table('travellers')->where('id', $this->fatema->getKey())->first(), JSON_UNESCAPED_UNICODE);

        foreach (['A01234567', '1980-05-04', 'V99887766', '1711998877', 'PR5566', 'হুইলচেয়ার', '2025-01-05', 'conjugate'] as $secret) {
            $this->assertStringNotContainsString($secret, $raw);
        }

        $row = $this->fatema->fresh();
        $this->assertSame('V99887766', $row->visa);
        $this->assertSame('4567', $row->passport_last4);
        $this->assertSame(46, $row->age('2026-12-23'));
        $this->assertSame('হুইলচেয়ার লাগবে', $row->health_note);

        $log = json_encode(AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'service.travel.traveller.%')->get()->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('health_note', $log);

        foreach (['A01234567', 'B07654321', 'V99887766', '1711998877', 'PR5566', 'হুইলচেয়ার', '1980-05-04'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
    }

    public function test_health_needs_a_yes_and_the_same_passport_is_found_again(): void
    {
        $me = (string) $this->agencyOwner->getKey();
        $this->refused('health_yes', fn () => Travellers::save($this->agency, $this->fatema, ['health_note' => 'ওষুধ', 'health_agreed' => false], $me));
        $this->refused('passport_used', fn () => Travellers::save($this->agency, null, ['name' => 'OTHER', 'passport' => 'a০১২৩ 4567'], $me));
        $this->assertTrue(Travellers::byPassport($this->agency, 'a01234567')->is($this->fatema));
        // Another agency may have the same person.
        ['business' => $other, 'user' => $them] = $this->signInOwner('travel');
        $this->assertNull(Travellers::byPassport($other, 'A01234567'));
        Travellers::save($other, null, ['name' => 'FATEMA BEGUM', 'passport' => 'A01234567'], (string) $them->getKey());
    }

    public function test_what_a_journey_still_needs(): void
    {
        $this->assertSame(['passport' => 'ok', 'visa' => 'missing', 'vaccine' => 'ok'], $this->states($this->fatema));
        $this->assertSame(['passport' => 'short', 'visa' => 'missing', 'vaccine' => 'missing'], $this->states($this->karim));
        $me = (string) $this->agencyOwner->getKey();

        // Given nine days before departure; the last day typed; a number without a last day.
        $this->assertSame('short', $this->states(Travellers::save($this->agency, $this->karim, ['vaccine_kind' => 'unknown', 'vaccine_on' => '2027-03-01'], $me))['vaccine']);
        $this->assertSame('ok', $this->states(Travellers::save($this->agency, $this->karim, ['vaccine_on' => '2027-02-28'], $me))['vaccine']);
        // Three years for one that is not conjugate: 3 January 2024 to 2 January 2027.
        $this->assertSame('short', $this->states(Travellers::save($this->agency, $this->karim, ['vaccine_on' => '2024-01-03'], $me))['vaccine']);
        $this->assertSame('unknown', $this->states(Travellers::save($this->agency, $this->karim, ['passport_until' => null, 'visa' => 'X1', 'visa_until' => '2027-03-10'], $me))['passport']);
        $this->assertSame('ok', $this->states($this->karim->fresh())['visa']);

        foreach (Travellers::papersFor($this->fatema, $this->group) as $paper) {
            $this->assertStringNotContainsString('travellers.', $paper['text']);
            $this->assertStringNotContainsString('4567', $paper['text']);
        }

        // A tour inside the country needs none.
        $tour = $this->travelGroup($this->travelPackage('কক্সবাজার', 'tour', 3, ['needs_passport' => false, 'needs_visa' => false, 'needs_vaccine' => false]), 'কক্সবাজার', '2027-01-10', '2027-01-12');
        $this->assertSame([], Travellers::papersFor($this->karim, $tour));
    }

    /** @return array<string, string> */
    private function states($traveller): array
    {
        return array_column(Travellers::papersFor($traveller, $this->group), 'state', 'kind');
    }

    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (TravellerException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('travellers.errors', $e->userMessage());
        }
    }
}
