<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Fixtures\SampleSaleRequest;
use Tests\TestCase;

class FormValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::post('/_test/sale', fn (SampleSaleRequest $request) => response()->json($request->validated()));
    }

    private function validSale(array $overrides = []): array
    {
        return array_replace_recursive([
            'customer_name' => 'করিম মিয়া',
            'mobile' => '01712345678',
            'sold_on' => Carbon::now('Asia/Dhaka')->toDateString(),
            'discount' => '0',
            'note' => null,
            'lines' => [
                ['qty' => '5', 'rate' => '500'],
            ],
        ], $overrides);
    }

    public function test_english_digits_are_accepted(): void
    {
        $this->postJson('/_test/sale', $this->validSale())
            ->assertOk()
            ->assertJsonPath('lines.0.rate', '500')
            ->assertJsonPath('mobile', '+8801712345678');
    }

    public function test_bangla_digits_are_accepted_and_stored_as_english(): void
    {
        $this->postJson('/_test/sale', $this->validSale([
            'mobile' => '০১৭১২-৩৪৫৬৭৮',
            'discount' => '১০',
            'lines' => [
                ['qty' => '৫', 'rate' => '৫০০'],
            ],
        ]))
            ->assertOk()
            ->assertJsonPath('lines.0.qty', '5')
            ->assertJsonPath('lines.0.rate', '500')
            ->assertJsonPath('discount', '10')
            ->assertJsonPath('mobile', '+8801712345678');
    }

    public function test_bangla_amount_with_commas_and_decimal(): void
    {
        $this->postJson('/_test/sale', $this->validSale([
            'lines' => [['qty' => '১.৫০০', 'rate' => '১২,৫০০.৫']],
        ]))
            ->assertOk()
            ->assertJsonPath('lines.0.qty', '1.500')
            ->assertJsonPath('lines.0.rate', '12500.5');
    }

    public function test_every_field_is_checked(): void
    {
        $this->postJson('/_test/sale', [
            'customer_name' => 'ক',
            'mobile' => '০১২৩',
            'sold_on' => Carbon::now('Asia/Dhaka')->addDay()->toDateString(),
            'discount' => '-১',
            'lines' => [
                ['qty' => '০', 'rate' => 'পাঁচশো'],
                ['qty' => '1.2345', 'rate' => '10.555'],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'customer_name',
                'mobile',
                'sold_on',
                'discount',
                'lines.0.qty',
                'lines.0.rate',
                'lines.1.qty',
                'lines.1.rate',
            ]);
    }

    public function test_required_fields_are_required(): void
    {
        $this->postJson('/_test/sale', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_name', 'sold_on', 'lines']);
    }

    public function test_messages_are_in_bangla_when_the_locale_is_bangla(): void
    {
        $this->app->setLocale('bn');

        $this->postJson('/_test/sale', $this->validSale(['mobile' => '০১২৩']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.mobile.0', 'সঠিক মোবাইল নম্বর দিন (যেমন ০১৭১২৩৪৫৬৭৮)');
    }
}
