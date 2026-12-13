<?php

namespace App\Modules\Sync\Tests;

use App\Modules\Sync\Support\ConflictRule;
use Tests\TestCase;

/**
 * M25.04 conflict rule (BR-M25.04-01 … -05, -11, FR-M25.04-05/-08).
 * Written by hand (not run yet: no vendor in the batch workspace). No
 * database: ConflictRule only compares arrays.
 */
class ConflictRuleTest extends TestCase
{
    private function server(array $values = []): array
    {
        return array_replace(['id' => '0193c0de-0000-7000-8000-000000000001', 'version' => 5, 'name' => 'জলিল মিয়া',
            'mobile' => '+8801712345678', 'notes' => 'খ', 'credit_limit' => '600.00', 'village' => 'নদীপাড়া', 'address_line' => 'বাড়ি ৪'], $values);
    }

    public function test_same_base_version_takes_the_incoming_values(): void
    {
        $answer = ConflictRule::resolve('party', $this->server(), ['data' => ['notes' => 'গ'], 'base_version' => 5, 'base_values' => ['notes' => 'খ']]);

        $this->assertSame('take_incoming', $answer['action']);
        $this->assertSame(['notes' => 'গ'], $answer['data']);
    }

    public function test_a_field_only_the_phone_changed_is_merged(): void
    {
        // BR-M25.04-02: theirs = base → clean. Mobile compared by its digits.
        $answer = ConflictRule::resolve('party', $this->server(), [
            'data' => ['mobile' => '01811111111'],
            'base_version' => 4,
            'base_values' => ['mobile' => '01712345678'],
        ]);

        $this->assertSame('merge', $answer['action']);
        $this->assertSame(['mobile' => '01811111111'], $answer['data']);
        $this->assertSame(['mobile'], $answer['clean_fields']);
    }

    public function test_bangla_digits_and_decimals_count_as_the_same_value(): void
    {
        $answer = ConflictRule::resolve('party', $this->server(), [
            'data' => ['credit_limit' => '৭০০'],
            'base_version' => 4,
            'base_values' => ['credit_limit' => '৬০০'],
        ]);

        $this->assertSame('merge', $answer['action']);
    }

    public function test_both_sides_changing_one_field_is_a_conflict_with_both_values(): void
    {
        $answer = ConflictRule::resolve('party', $this->server(), [
            'data' => ['notes' => 'গ', 'mobile' => '01811111111'],
            'base_version' => 4,
            'base_values' => ['notes' => 'ক', 'mobile' => '01712345678'],
        ]);

        $this->assertSame('flag', $answer['action']);
        $this->assertSame('conflict', $answer['reason']);
        $this->assertSame(['notes'], array_column($answer['conflicts'], 'field'));
        $this->assertSame('ক', $answer['conflicts'][0]['base']);
        $this->assertSame('গ', $answer['conflicts'][0]['mine']);
        $this->assertSame('খ', $answer['conflicts'][0]['theirs']);
        $this->assertSame(['mobile'], $answer['clean_fields']);
    }

    public function test_the_same_change_on_both_sides_keeps_the_server_row(): void
    {
        $answer = ConflictRule::resolve('party', $this->server(), ['data' => ['notes' => 'খ'], 'base_version' => 4, 'base_values' => ['notes' => 'ক']]);

        $this->assertSame('keep_server', $answer['action']);
    }

    public function test_an_unknown_base_is_a_conflict_unless_the_values_agree(): void
    {
        // FR-M25.04-05: a build before MS3 sends no base_values.
        $differs = ConflictRule::resolve('party', $this->server(), ['data' => ['notes' => 'গ'], 'base_version' => 4]);
        $agrees = ConflictRule::resolve('party', $this->server(), ['data' => ['notes' => 'খ'], 'base_version' => 4]);

        $this->assertSame('flag', $differs['action']);
        $this->assertSame('keep_server', $agrees['action']);
    }

    public function test_a_merge_group_is_clean_only_as_a_whole(): void
    {
        // BR-M25.04-03: village changed on the server, the phone sent village and address_line.
        $answer = ConflictRule::resolve('party', $this->server(), [
            'data' => ['village' => 'চরপাড়া', 'address_line' => 'বাড়ি ১২'],
            'base_version' => 4,
            'base_values' => ['village' => 'পুরাতন বাজার', 'address_line' => 'বাড়ি ৪'],
        ]);

        $this->assertSame('flag', $answer['action']);
        $this->assertContains('address_line', array_column($answer['conflicts'], 'field'));
        $this->assertContains('village', array_column($answer['conflicts'], 'field'));
    }

    public function test_posted_entries_are_never_merged(): void
    {
        $answer = ConflictRule::resolve('voucher', ['id' => 'x', 'version' => 2, 'total_paisa' => 50000], ['data' => ['note' => 'নতুন'], 'base_version' => 1]);

        $this->assertSame('flag', $answer['action']);
        $this->assertSame('posted', $answer['reason']);
    }

    public function test_conflicts_show_mobile_numbers_by_their_last_four_digits(): void
    {
        $answer = ConflictRule::resolve('party', $this->server(), [
            'data' => ['mobile' => '01899999999'],
            'base_version' => 4,
            'base_values' => ['mobile' => '01700000000'],
        ]);

        $this->assertSame('flag', $answer['action']);
        $this->assertStringNotContainsString('1712345678', json_encode($answer['conflicts']));
        $this->assertStringContainsString('5678', json_encode($answer['conflicts']));
    }
}
