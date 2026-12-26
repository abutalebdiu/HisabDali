<?php

namespace App\Modules\FatCattle\Tests;

use App\Models\BusinessModule;
use App\Modules\FatCattle\Models\FatLot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M59.01 Lots of animals: the standard CRUD checks every generated module gets.
 * Generated with hisab:crud; the farm it signs in to and the page after saving were changed by hand (batch 36).
 */
class FatLotCrudTest extends TestCase
{
    use RefreshDatabase;

    /** Two valid records, from the definition's "examples". */
    private const FIRST = [
        'name' => 'কোরবানি ২০২৭',
        'starts_on' => '2026-12-01',
        'sell_on' => '2027-05-10',
    ];

    private const SECOND = [
        'name' => 'শীতের ব্যাচ',
        'starts_on' => '2026-11-01',
    ];

    /** Number fields, typed in Bangla digits in one test. */
    private const NUMERIC_FIELDS = [];

    /** Fields that must be filled in. */
    private const REQUIRED_FIELDS = ['name', 'starts_on'];

    /** Fields that must not repeat. */
    private const UNIQUE_FIELDS = [];

    /** Fields set once when the record is made. */
    private const LOCKED_FIELDS = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // A panel page needs a signed-in member of a business; these are of a fattening farm (M59).
        ['business' => $business] = $this->signInOwner('cattle');
        BusinessModule::query()->updateOrCreate(['business_id' => $business->id, 'module' => 'M59'], ['enabled' => true]);
    }

    private static function banglaDigits(string $value): string
    {
        return strtr($value, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }

    /** A record as the database holds it: list fields (ticked boxes) are JSON, compared as jsonb. */
    private function row(array $record): array
    {
        return array_map(fn ($value) => is_array($value) ? $this->castAsJson($value) : $value, $record);
    }

    public function test_list_page_shows_records_and_search_filters_them(): void
    {
        FatLot::create(self::FIRST);

        $this->get(route('panel.fat_lots.index'))
            ->assertOk()
            ->assertSee(self::FIRST['name']);

        $this->get(route('panel.fat_lots.index', ['q' => self::FIRST['name']]))
            ->assertOk()
            ->assertSee(self::FIRST['name']);

        $this->get(route('panel.fat_lots.index', ['q' => 'zzz-not-there']))
            ->assertOk()
            ->assertDontSee(self::FIRST['name']);
    }

    public function test_add_form_opens(): void
    {
        $this->get(route('panel.fat_lots.create'))->assertOk();
    }

    public function test_a_record_is_saved(): void
    {
        $this->post(route('panel.fat_lots.store'), self::FIRST)
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('fat_lots', $this->row(self::FIRST));
    }

    public function test_numbers_typed_in_bangla_digits_are_saved_as_english_digits(): void
    {
        $payload = self::FIRST;

        foreach (self::NUMERIC_FIELDS as $field) {
            if (isset($payload[$field])) {
                $payload[$field] = self::banglaDigits((string) $payload[$field]);
            }
        }

        $this->post(route('panel.fat_lots.store'), $payload)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('fat_lots', $this->row(self::FIRST));
    }

    public function test_required_fields_are_checked(): void
    {
        $this->post(route('panel.fat_lots.store'), [])
            ->assertSessionHasErrors(self::REQUIRED_FIELDS);

        $this->assertDatabaseCount('fat_lots', 0);
    }

    public function test_repeated_values_are_refused(): void
    {
        if (self::UNIQUE_FIELDS === []) {
            $this->markTestSkipped('This module has no unique fields.');
        }

        FatLot::create(self::FIRST);

        $this->post(route('panel.fat_lots.store'), array_replace(self::SECOND, array_intersect_key(self::FIRST, array_flip(self::UNIQUE_FIELDS))))
            ->assertSessionHasErrors(self::UNIQUE_FIELDS);
    }

    public function test_details_and_edit_pages_open(): void
    {
        $fatLot = FatLot::create(self::FIRST);

        $this->get(route('panel.fat_lots.show', $fatLot))->assertOk()->assertSee(self::FIRST['name']);
        $this->get(route('panel.fat_lots.edit', $fatLot))->assertOk();
    }

    public function test_a_record_is_updated_and_locked_fields_stay(): void
    {
        $fatLot = FatLot::create(self::FIRST);

        $this->put(route('panel.fat_lots.update', $fatLot), self::SECOND)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('panel.fat_lots.show', $fatLot));

        $expected = array_replace(self::SECOND, array_intersect_key(self::FIRST, array_flip(self::LOCKED_FIELDS)));

        $this->assertDatabaseHas('fat_lots', ['id' => $fatLot->id] + $this->row($expected));
    }

    public function test_a_record_is_deleted(): void
    {
        $fatLot = FatLot::create(self::FIRST);

        $this->delete(route('panel.fat_lots.destroy', $fatLot))
            ->assertRedirect(route('panel.fat_lots.index'));

        $this->assertDatabaseMissing('fat_lots', ['id' => $fatLot->id]);
    }

    public function test_labels_follow_the_chosen_language(): void
    {
        $this->withSession(['locale' => 'bn'])
            ->get(route('panel.fat_lots.create'))
            ->assertSee('ব্যাচের নাম');

        $this->withSession(['locale' => 'en'])
            ->get(route('panel.fat_lots.create'))
            ->assertSee('Name of the lot');
    }
}
