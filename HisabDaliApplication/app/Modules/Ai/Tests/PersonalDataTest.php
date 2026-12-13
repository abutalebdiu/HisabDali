<?php

namespace App\Modules\Ai\Tests;

use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\PersonalData;
use Tests\TestCase;

/**
 * M36.01 Personal data masking (BR-M36.01-02, -03): the SRS samples.
 * Written by hand; not run yet (no vendor/ in the build box). The same
 * cases were checked with plain php while building.
 */
class PersonalDataTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        AiSettings::fake([]);
    }

    protected function tearDown(): void
    {
        AiSettings::flush();
        parent::tearDown();
    }

    private function assertMasked(string $text, array $names, string $expected, array $counts): array
    {
        $r = PersonalData::mask($text, $names);

        $this->assertSame($expected, $r['text']);
        $this->assertSame($counts, $r['counts']);
        $this->assertSame($text, PersonalData::unmask($r['text'], $r['map']), 'unmask gives the original back');

        return $r;
    }

    public function test_a_mobile_number_and_a_known_name_with_a_suffix_are_masked(): void
    {
        $r = $this->assertMasked('করিম মিয়াকে ফোন দিও ০১৭১১০০০০১২, ৫০০ টাকা পেলাম', ['করিম মিয়া'],
            '[PERSON_1]কে ফোন দিও [MOBILE_1], ৫০০ টাকা পেলাম', ['mobile' => 1, 'person' => 1]);

        $this->assertSame('করিম মিয়া', $r['candidates']['[PERSON_1]'][0]['name']);
    }

    public function test_a_mobile_written_with_dashes_and_spaces_is_one_number(): void
    {
        $this->assertMasked('নতুন পাইকার, নম্বর ০১৭১১-০০০ ০৪২', [], 'নতুন পাইকার, নম্বর [MOBILE_1]', ['mobile' => 1]);
        $this->assertMasked('০১৭১১-000042 নম্বরে বিকাশে ১5০০ দিলাম', [], '[MOBILE_1] নম্বরে বিকাশে ১5০০ দিলাম', ['mobile' => 1]);
    }

    public function test_id_account_and_long_numbers_are_masked(): void
    {
        $this->assertMasked('এনআইডি ১৯৯০২৬৯১২৩৪৫৬৭৮৯০', [], 'এনআইডি [ID_1]', ['id' => 1]);
        $this->assertMasked('সোনালী ব্যাংক অ্যাকাউন্ট ৩৪১২০০৯৮৭৬৫৪ এ জমা দিলাম ৫০০০', [], 'সোনালী ব্যাংক অ্যাকাউন্ট [ACCOUNT_1] এ জমা দিলাম ৫০০০', ['account' => 1]);
        $this->assertMasked('রসিদ নং ২০২৬১২০৯০০৪৪', [], 'রসিদ নং [NUMBER_1]', ['number' => 1]);
    }

    public function test_an_email_address_is_masked(): void
    {
        $this->assertMasked('rahim.farm@example.com এ পাঠাও', [], '[EMAIL_1] এ পাঠাও', ['email' => 1]);
    }

    public function test_amounts_are_never_masked(): void
    {
        $this->assertMasked('১২,৫০,০০০ টাকা আর ১২০০.৫০', [], '১২,৫০,০০০ টাকা আর ১২০০.৫০', []);
    }

    public function test_two_names_get_two_placeholders_and_a_first_name_matches_a_full_name(): void
    {
        $r = $this->assertMasked('জলিল আর কালাম আজ সারা দিন, ৬০০ করে', ['জলিল', 'কালাম হোসেন'],
            '[PERSON_1] আর [PERSON_2] আজ সারা দিন, ৬০০ করে', ['person' => 2]);

        $this->assertSame('কালাম হোসেন', $r['candidates']['[PERSON_2]'][0]['name']);
        $this->assertLessThan(1, $r['candidates']['[PERSON_2]'][0]['score']);
    }

    public function test_the_same_person_gets_the_same_placeholder_and_keeps_the_record_id(): void
    {
        $r = $this->assertMasked('করিমকে ৫০০ আর করিমের ছেলে', [['name' => 'করিম মিয়া', 'id' => 'p12', 'kind' => 'party']],
            '[PERSON_1]কে ৫০০ আর [PERSON_1]ের ছেলে', ['person' => 1]);

        $this->assertSame('p12', $r['candidates']['[PERSON_1]'][0]['id']);
        $this->assertSame('party', $r['candidates']['[PERSON_1]'][0]['kind']);
    }

    public function test_numbering_carries_on_across_calls_with_the_same_map(): void
    {
        $first = PersonalData::mask('০১৭১১০০০০১২', []);
        $second = PersonalData::mask('০১৮১১০০০০১২ আর ০১৭১১০০০০১২', [], ['map' => $first['map'], 'counts' => $first['counts']]);

        $this->assertSame('[MOBILE_2] আর [MOBILE_1]', $second['text']);
    }

    public function test_unmask_array_restores_nested_values(): void
    {
        $r = PersonalData::mask('করিমকে ফোন ০১৭১১০০০০১২', ['করিম']);
        $back = PersonalData::unmaskArray(['party' => ['placeholder' => '[PERSON_1]'], 'note' => 'call [MOBILE_1]', 'n' => 5], $r['map']);

        $this->assertSame(['party' => ['placeholder' => 'করিম'], 'note' => 'call ০১৭১১০০০০১২', 'n' => 5], $back);
    }
}
