<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_pages_are_in_bangla_by_default(): void
    {
        config(['app.locale' => 'bn']);
        $this->signInOwner();

        $this->get(route('panel.home'))
            ->assertOk()
            ->assertSee('আসসালামু আলাইকুম')
            ->assertSee('<html lang="bn">', false);
    }

    public function test_the_language_switch_changes_the_page_language(): void
    {
        $this->signInOwner();

        $this->from(route('panel.home'))
            ->get(route('locale.switch', 'en'))
            ->assertRedirect(route('panel.home'))
            ->assertSessionHas('locale', 'en');

        $this->get(route('panel.home'))->assertSee('Hello,');

        $this->get(route('locale.switch', 'bn'))->assertSessionHas('locale', 'bn');

        $this->get(route('panel.home'))->assertSee('আসসালামু আলাইকুম');
    }

    public function test_an_unknown_language_is_refused(): void
    {
        $this->get('/lang/fr')->assertNotFound();
    }

    public function test_validation_messages_follow_the_chosen_language(): void
    {
        $this->signInAdmin();

        $this->withSession(['locale' => 'bn'])
            ->post(route('admin.units.store'), [])
            ->assertSessionHasErrors(['name_bn' => 'নাম (বাংলা) দিতে হবে']);

        $this->withSession(['locale' => 'en'])
            ->post(route('admin.units.store'), [])
            ->assertSessionHasErrors(['name_bn' => 'The Name (Bangla) field is required.']);
    }
}
