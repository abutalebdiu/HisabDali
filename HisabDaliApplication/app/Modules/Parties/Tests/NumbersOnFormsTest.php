<?php

namespace App\Modules\Parties\Tests;

use App\Models\Business;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Batch 51: a page with a list of people holds at most the last digits of
 * their mobiles; somebody is found by the number through panel.parties.find.
 */
class NumbersOnFormsTest extends TestCase
{
    use RefreshDatabase;

    private const BN = ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'];

    private Business $business;

    /** @var list<string> "01711234501" ... */
    private array $mobiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->business = $this->signInOwner('retail')['business'];
        BusinessBooks::setUp($this->business);
        $roles = ['customer', 'supplier', 'worker', 'landlord', 'lender', 'borrower', 'driver', 'guarantor'];

        for ($i = 0; $i < 30; $i++) {
            $this->mobiles[$i] = '0168'.str_pad((string) (3386083 + $i * 7919), 7, '0', STR_PAD_LEFT);
            $party = new Party(['name' => 'ক্রেতা '.$i, 'mobile' => '+88'.$this->mobiles[$i], 'village' => 'রামপুর']);
            $party->forceFill(['business_id' => $this->business->getKey(), 'status' => Party::ACTIVE])->save();
            $party->roles()->create(['role_key' => 'customer']);
            $i % 8 === 0 || $party->roles()->create(['role_key' => $roles[$i % 8]]);
        }
    }

    /** @return list<string> mobiles that stand whole in the page */
    private function wholeIn(string $html): array
    {
        $html = html_entity_decode((string) preg_replace_callback('/\\\\u([0-9a-f]{4})/i', fn (array $m) => mb_chr((int) hexdec($m[1])), $html));

        return array_values(array_filter($this->mobiles, fn (string $m) => str_contains($html, $m) || str_contains($html, strtr($m, self::BN)) || str_contains($html, substr($m, 1))));
    }

    public function test_the_forms_hold_only_the_last_digits(): void
    {
        $routes = ['panel.sales.create', 'panel.collections.create', 'panel.quotations.create', 'panel.purchases.create', 'panel.supplier_payments.create', 'panel.loans.create', 'panel.cheques.create',
            'panel.staff_cash.advance', 'panel.expenses.create', 'panel.incomes.create', 'panel.instalments.create', 'panel.recurring_bills.create', 'panel.collections.index', 'panel.vat.parties', 'panel.parties.index'];

        foreach ($routes as $name) {
            $page = $this->get(route($name));
            $this->assertSame([$name, 200, []], [$name, $page->getStatusCode(), $this->wholeIn((string) $page->getContent())]);
        }
        $this->get(route('panel.sales.create'))->assertSee('…'.Display::digits(substr($this->mobiles[3], -4)))->assertSee('data-find-mobile="party_id"', false);
    }

    public function test_a_number_finds_the_person_and_the_answer_holds_no_number(): void
    {
        $id = (string) Party::query()->where('mobile', '+88'.$this->mobiles[5])->value('id');

        foreach ([$this->mobiles[5], '+88'.$this->mobiles[5], strtr($this->mobiles[5], self::BN), substr($this->mobiles[5], -4), '০'.strtr(substr($this->mobiles[5], 1), self::BN)] as $typed) {
            $answer = $this->getJson(route('panel.parties.find', ['mobile' => $typed]))->assertOk();
            $this->assertContains($id, array_column($answer->json('parties'), 'id'), $typed);
            $this->assertSame([], $this->wholeIn((string) $answer->getContent()));
        }
        // Not two digits, not words, not a number nobody has, not a list.
        foreach (['mobile=12', 'mobile=abc', 'mobile=01999999999', 'mobile[]=1234', ''] as $query) {
            $this->getJson(route('panel.parties.find').'?'.$query)->assertOk()->assertExactJson(['parties' => []]);
        }

        // Another business finds none of them; who fills no form may not ask.
        $mine = $this->business;
        $this->signInOwner('retail');
        $this->getJson(route('panel.parties.find', ['mobile' => $this->mobiles[5]]))->assertExactJson(['parties' => []]);
        auth()->logout();
        $this->get(route('panel.parties.find', ['mobile' => $this->mobiles[5]]))->assertRedirect();
        $this->assertNotSame($mine->getKey(), null);
    }

    public function test_the_hidden_digits_cannot_be_guessed_one_by_one(): void
    {
        $mobile = $this->mobiles[5];
        $right = substr($mobile, -5);
        $wrong = ((int) $right[0] + 1) % 10 .substr($right, 1);
        $ask = fn (string $typed) => array_column($this->getJson(route('panel.parties.find', ['mobile' => $typed]))->assertOk()->json('parties'), 'id');
        // A right and a wrong fifth digit get the same answer, so nothing is learned; a whole number is asked as before.
        $this->assertSame($ask($right), $ask($wrong));
        $this->assertNotSame([], $ask($right));
        $this->assertCount(1, $ask($mobile));
        $this->assertCount(1, $ask(substr($mobile, 1)));
        $this->assertSame([], $ask('01999'.substr($mobile, 5)));
    }
}
