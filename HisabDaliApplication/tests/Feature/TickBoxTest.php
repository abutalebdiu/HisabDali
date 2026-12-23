<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Modules\Parties\Models\Party;
use App\Modules\AdReview\Models\AdRejectReason;
use App\Modules\Settings\ShopRules;
use App\Support\TickBox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** A tick taken off a form stays off when the form comes back with an error; a form that was not sent keeps its saved ticks. */
class TickBoxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Route::middleware('web')->group(function () {
            Route::get('/_test/ticks', fn () => Blade::render('
                <form id="one" method="POST" action="/_test/ticks">
                    <x-form.text name="name" label="n" />
                    <x-form.checkbox name="remind" label="r" :checked="true" />
                    <x-form.checkbox name="rules[a]" label="a" :checked="true" />
                    <x-form.checkbox name="fixed" label="f" :checked="true" disabled />
                    <x-form.checkboxes name="kinds" label="k" :value="[\'x\', \'y\']" :options="[\'x\' => \'X\', \'y\' => \'Y\']" />
                </form>
                <form id="two" method="POST" action="/_test/ticks"><x-form.checkbox name="other" label="o" :checked="true" /></form>'));
            Route::post('/_test/ticks', function () {
                request()->validate(['name' => 'required']);

                return 'ok';
            });
        });
    }

    /**
     * What a browser sends for the form that holds $field: every field that is not disabled, a box only when it is ticked.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function form(string $html, string $field): array
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $x = new \DOMXPath($dom);
        $form = $x->query('//form[.//*[@name="'.$field.'"]]')->item(0);
        $this->assertNotNull($form, 'No form with '.$field);

        $pairs = [];
        foreach ($x->query('.//input|.//select|.//textarea', $form) as $el) {
            if ($el->getAttribute('name') === '' || $el->hasAttribute('disabled') || $x->query('ancestor::fieldset[@disabled]', $el)->length > 0) {
                continue;
            }
            if (in_array($el->getAttribute('type'), ['checkbox', 'radio'], true) && ! $el->hasAttribute('checked')) {
                continue;
            }
            if ($el->getAttribute('type') === 'file') {
                continue;
            }
            $value = match ($el->nodeName) {
                'select' => ($x->query('.//option[@selected]', $el)->item(0) ?? $x->query('.//option', $el)->item(0))?->getAttribute('value') ?? '',
                'textarea' => $el->textContent,
                default => $el->getAttribute('value'),
            };
            $pairs[] = rawurlencode($el->getAttribute('name')).'='.rawurlencode($value);
        }
        parse_str(implode('&', $pairs), $data);

        return [$form->getAttribute('action'), $data];
    }

    /** Is this box ticked on the page? */
    private function ticked(string $html, string $name, string $value = '1'): bool
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $box = (new \DOMXPath($dom))->query('//input[@type="checkbox"][@name="'.$name.'"][@value="'.$value.'"]')->item(0);
        $this->assertNotNull($box, 'No box '.$name);

        return $box->hasAttribute('checked');
    }

    public function test_the_components_keep_what_was_sent(): void
    {
        $html = $this->get('/_test/ticks')->assertOk()->getContent();
        foreach (['remind', 'rules[a]', 'fixed', 'other'] as $name) {
            $this->assertTrue($this->ticked($html, $name));
        }

        [, $sent] = $this->form($html, 'remind');
        $this->assertSame(['remind', 'rules.a', 'kinds'], $sent[TickBox::FIELD]);
        unset($sent['remind'], $sent['rules']);
        $sent['kinds'] = ['y'];
        $this->from('/_test/ticks')->post('/_test/ticks', $sent)->assertRedirect('/_test/ticks')->assertSessionHasErrors('name');

        $html = $this->get('/_test/ticks')->getContent();
        $this->assertFalse($this->ticked($html, 'remind'));
        $this->assertFalse($this->ticked($html, 'rules[a]'));
        $this->assertFalse($this->ticked($html, 'kinds[]', 'x'));
        $this->assertTrue($this->ticked($html, 'kinds[]', 'y'));
        // A box that could not be changed, and the other form of the page, keep their own.
        $this->assertTrue($this->ticked($html, 'fixed'));
        $this->assertTrue($this->ticked($html, 'other'));
    }

    public function test_every_tick_of_a_group_can_be_taken_off(): void
    {
        [, $sent] = $this->form($this->get('/_test/ticks')->getContent(), 'remind');
        unset($sent['kinds']);
        $this->from('/_test/ticks')->post('/_test/ticks', $sent)->assertSessionHasErrors('name');

        $html = $this->get('/_test/ticks')->getContent();
        $this->assertFalse($this->ticked($html, 'kinds[]', 'x'));
        $this->assertFalse($this->ticked($html, 'kinds[]', 'y'));
        $this->assertTrue($this->ticked($html, 'remind'));
    }

    public function test_a_generated_page(): void
    {
        $this->signInAdmin();
        $row = AdRejectReason::query()->create([
            'key' => 'too_dark', 'name_bn' => 'ছবি অন্ধকার', 'name_en' => 'Too dark', 'todo_bn' => 'আবার ছবি তুলুন।',
            'todo_en' => 'Take it again.', 'outcome' => 'fix', 'starts_ladder' => false, 'sort' => 210, 'is_active' => true,
        ]);
        $page = route('admin.ad_reject_reasons.edit', $row);

        [$to, $sent] = $this->form($this->get($page)->assertOk()->getContent(), 'is_active');
        unset($sent['is_active']);
        $this->from($page)->post($to, ['name_bn' => ''] + $sent)->assertSessionHasErrors('name_bn');

        $html = $this->get($page)->getContent();
        $this->assertFalse($this->ticked($html, 'is_active'));

        // Sent again as it stands, the change is saved.
        [$to, $sent] = $this->form($html, 'is_active');
        $this->from($page)->post($to, ['name_bn' => 'ছবি অন্ধকার'] + $sent)->assertSessionHasNoErrors();
        $this->assertFalse($row->refresh()->is_active);
    }

    public function test_a_hand_written_settings_page(): void
    {
        ShopRules::fake(null);
        $this->signInAdmin();
        $page = route('admin.settings.shop');
        $html = $this->get($page)->assertOk()->getContent();
        $this->assertTrue($this->ticked($html, 'seller_may_narrow'));

        [$to, $sent] = $this->form($html, 'seller_may_narrow');
        unset($sent['seller_may_narrow']);
        $this->from($page)->post($to, ['charge_district' => 'abc'] + $sent)->assertSessionHasErrors('charge_district');
        $this->assertFalse($this->ticked($this->get($page)->getContent(), 'seller_may_narrow'));
        ShopRules::fake(null);
    }

    public function test_a_hand_written_group_of_boxes(): void
    {
        $this->signInOwner();
        $this->post(route('panel.parties.store'), ['name' => 'রহিম স্টোর', 'mobile' => '01712345678', 'roles' => ['customer', 'supplier']])->assertSessionHasNoErrors();
        $party = Party::query()->where('name', 'রহিম স্টোর')->firstOrFail();

        $page = route('panel.parties.edit', $party);
        $html = $this->get($page)->assertOk()->getContent();
        $this->assertTrue($this->ticked($html, 'roles[]', 'supplier'));
        [$to, $sent] = $this->form($html, 'roles[]');
        unset($sent['roles']);
        $this->from($page)->post($to, $sent)->assertSessionHasErrors('roles');

        $html = $this->get($page)->getContent();
        $this->assertFalse($this->ticked($html, 'roles[]', 'customer'));
        $this->assertFalse($this->ticked($html, 'roles[]', 'supplier'));
    }

    public function test_a_hand_written_list_of_permissions(): void
    {
        ['business' => $business] = $this->signInOwner();
        $this->post(route('panel.roles.store'), ['name_bn' => 'দোকান সহকারী', 'permissions' => ['core.sales.sale.view', 'core.sales.sale.create']]);
        $role = Role::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('name_bn', 'দোকান সহকারী')->firstOrFail();

        $page = route('panel.roles.edit', $role);
        $html = $this->get($page)->assertOk()->getContent();
        [$to, $sent] = $this->form($html, 'permissions[]');
        $this->assertNotEmpty($sent['permissions']);
        $first = $sent['permissions'][0];
        unset($sent['permissions']);
        $this->from($page)->post($to, ['name_bn' => ''] + $sent)->assertSessionHasErrors('name_bn');
        $this->assertFalse($this->ticked($this->get($page)->getContent(), 'permissions[]', $first));
    }

    public function test_the_roles_of_an_admin(): void
    {
        $this->signInAdmin();
        $page = route('admin.admins.create');
        [$to, $sent] = $this->form($this->get($page)->assertOk()->getContent(), 'roles[]');
        $this->assertContains('roles', $sent[TickBox::FIELD]);
        $this->from($page)->post($to, $sent)->assertSessionHasErrors('roles');
        $this->get($page)->assertOk();
    }
}
