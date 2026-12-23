<?php

namespace App\Modules\ServiceWarranty\Tests;

use App\Models\User;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceWarranty\Models\WarrantyClaim;
use App\Modules\ServiceWarranty\Models\WarrantyPhoto;
use App\Modules\ServiceWarranty\Support\Claims;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.13 The buttons and pages of the warranty, for the buyer, the provider and the admin; other people's; Bangla digits; English. Added by hand (batch 24). */
class ClaimPagesTest extends TestCase
{
    use RefreshDatabase, WarrantyTestSetup;

    /** @param array<string, mixed> $over */
    private function askOnPage(ServiceBooking $b, array $over = [])
    {
        return $this->post(route('services.warranty.ask', $b->number), array_replace(['claim_words' => 'আবার পানি পড়ছে', 'form_key' => (string) Str::uuid()], $over));
    }

    public function test_the_buyer_asks_from_the_page_and_the_provider_gives_a_day_in_bangla_digits(): void
    {
        $b = $this->job('done');
        $this->asBuyer();
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_warranty.buyer.button'))->assertSee(__('service_warranty.covers'))->assertSee('০৪-০১-২০২৭, ১২:০০');
        $this->askOnPage($b, ['claim_words' => 'না'])->assertSessionHasErrors('claim_words');
        $this->askOnPage($b, ['claim_photos' => [$this->picture()]])->assertSessionHasNoErrors()->assertRedirect(route('services.booking', $b->number));
        $claim = WarrantyClaim::query()->sole();
        $photo = WarrantyPhoto::query()->sole();
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_warranty.states.asked'))->assertDontSee(__('service_warranty.buyer.send'));
        $this->get(route('services.warranty.photo', [$b->number, $photo->id]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->asProvider();
        $this->get(route('panel.service_bookings.index'))->assertOk()->assertSee(__('service_warranty.panel.waiting'));
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(__('service_warranty.panel.title'))->assertSee('আবার পানি পড়ছে');
        $this->get(route('panel.service_warranty.photo', $photo->id))->assertOk();
        $this->post(route('panel.service_warranty.accept', $claim->id), ['visit_day' => '2027-01-05', 'visit_slot' => '09-11'])->assertSessionHasErrors('visit_day');
        $this->post(route('panel.service_warranty.accept', $claim->id), ['visit_day' => '২০২৬-১২-৩০', 'visit_slot' => '09-11'])->assertSessionHasNoErrors();
        $visit = $claim->refresh()->visit;
        $this->get(route('panel.service_bookings.show', $visit->number))->assertOk()->assertSee(__('service_warranty.free'))->assertSee(__('service_warranty.panel.free_note'))->assertSee('বাড়ি ১২');
        $this->get(route('panel.service_bookings.index'))->assertOk()->assertSee(__('service_warranty.free'))->assertDontSee(__('service_warranty.panel.waiting'));

        $this->asBuyer();
        $this->get(route('services.booking', $visit->number))->assertOk()->assertSee(__('service_warranty.buyer.is_visit'))->assertDontSee(__('service_booking.price.visit_free'));
        $this->visited($visit);
        $this->get(route('services.booking', $visit->number))->assertOk()->assertSee(__('service_bill.nothing'));
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_warranty.states.visit_done'))->assertSee(__('service_warranty.buyer.button'));
    }

    public function test_a_no_needs_a_reason_and_words_and_the_admin_finds_it_late_first(): void
    {
        $b = $this->job('done');
        $claim = $this->claim($b);
        $this->asProvider();
        $this->post(route('panel.service_warranty.refuse', $claim->id), ['refuse_reason' => 'other_problem'])->assertSessionHasErrors('refuse_words');
        $this->post(route('panel.service_warranty.refuse', $claim->id), ['refuse_reason' => 'other_problem', 'refuse_words' => 'এটা অন্য পাইপ'])->assertSessionHasNoErrors();
        $complaint = $claim->refresh()->complaint;
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(__('service_warranty.panel.open_still'))->assertSee($complaint->number);
        $this->asBuyer();
        $this->get(route('complaints.show', $complaint->number))->assertOk()->assertSee(__('complaint_service.actions.from_warranty'))->assertSee('এটা অন্য পাইপ');

        // Another one, newer; then the first is late: it stands before the other and is marked.
        $this->at('2026-12-30 13:00');
        $newer = (new Complaint)->forceFill($complaint->only(['business_id', 'user_id', 'person_name', 'person_mobile', 'kind', 'state', 'waits_on']) + ['number' => 'CT-26-000099', 'waits_since' => now(), 'opened_at' => now(), 'due_by' => now()->addHours(48)]);
        $newer->save();
        $this->signInAdmin();
        $this->get(route('admin.complaints.index', ['status' => 'support']))->assertOk()->assertSeeInOrder([$complaint->number, __('complaint.late'), $newer->number]);
        $this->get(route('admin.service_board.index'))->assertOk()->assertSee(__('service_board.queues.complaints_late'))->assertViewHas('queues', fn (array $q) => array_key_first($q) === 'complaints_late' && $q['complaints_late']['count'] === 1);
        $this->get(route('admin.service_board.show', $b->number))->assertOk()->assertSee(__('service_warranty.admin.claims'))->assertSee('এটা অন্য পাইপ');
        $this->get(route('admin.complaints.show', $complaint->number))->assertOk()->assertSee(__('complaint_service.kinds.warranty'));
    }

    public function test_what_is_late_is_settled_when_somebody_looks(): void
    {
        $b = $this->job('done');
        $claim = $this->claim($b);
        $this->at('2026-12-29 13:00');
        $this->asBuyer();
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee(__('service_warranty.states.late'));
        $this->assertSame(WarrantyClaim::LATE, $claim->refresh()->state);
    }

    public function test_other_people_find_nothing(): void
    {
        $b = $this->job('done');
        $claim = $this->claim($b, files: [$this->picture()]);
        $photo = (string) WarrantyPhoto::query()->value('id');
        $this->askOnPage($b)->assertRedirect(route('login'));
        $this->asBuyer(User::factory()->create());
        $this->askOnPage($b)->assertNotFound();
        $this->post(route('services.warranty.take_back', [$b->number, $claim->id]))->assertNotFound();
        $this->get(route('services.warranty.photo', [$b->number, $photo]))->assertNotFound();
        $this->asProvider($this->cold);
        $this->post(route('panel.service_warranty.accept', $claim->id), ['visit_day' => '2026-12-30', 'visit_slot' => '09-11'])->assertNotFound();
        $this->post(route('panel.service_warranty.refuse', $claim->id), ['refuse_reason' => 'other', 'refuse_words' => 'আমার নয় এটা'])->assertNotFound();
        $this->get(route('panel.service_warranty.photo', $photo))->assertNotFound();
        $this->assertSame(WarrantyClaim::ASKED, $claim->refresh()->state);
    }

    public function test_the_pages_of_the_provider_hold_no_number_of_the_buyer_when_the_time_for_it_is_over(): void
    {
        $b = $this->job('done');
        $this->visited($this->accept($this->claim($b), '2027-01-01'));
        $this->at('2027-01-06 10:00');
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee(__('service_warranty.panel.history'))->assertDontSee('01755667788')->assertDontSee('০১৭৫৫৬৬৭৭৮৮')->assertDontSee('কলেজ রোড');
    }

    public function test_the_pages_in_english_have_every_word(): void
    {
        $b = $this->job('done');
        $claim = $this->claim($b, 'Dripping again');
        app()->setLocale('en');
        $this->buyer->forceFill(['locale' => 'en'])->save();
        $this->cool->business->owner->forceFill(['locale' => 'en'])->save();
        $clean = fn ($page) => $this->assertDoesNotMatchRegularExpression('/service_(warranty|booking|bill|board|job|policy)\.[a-z_]+/', preg_replace('/(href|action|src)="[^"]*"/', '', $page->assertOk()->getContent()));
        $this->asBuyer();
        $clean($this->get(route('services.booking', $b->number))->assertSee('Waiting for'));
        $this->asProvider();
        $clean($this->get(route('panel.service_bookings.show', $b->number)));
        $clean($this->get(route('panel.service_bookings.index')));
        $visit = $this->accept($claim);
        $clean($this->get(route('panel.service_bookings.show', $visit->number)));
        Claims::refuse((string) $this->cool->business_id, (string) $this->claimAfter($visit)->id, $this->cool->business->owner, 'misused', 'Somebody opened it');
        $clean($this->get(route('panel.service_bookings.show', $b->number)));
        $this->asBuyer();
        $clean($this->get(route('services.booking', $b->number))->assertSee('Refused'));
        $clean($this->get(route('services.booking', $visit->number)));
        $clean($this->get(route('services.policy'))->assertSee('come again'));
    }

    private function claimAfter(ServiceBooking $visit): WarrantyClaim
    {
        $this->visited($visit);

        return $this->claim($visit);
    }

    public function test_the_two_language_files_have_the_same_words(): void
    {
        $keys = function (array $a, string $p = '') use (&$keys): array {
            $out = [];
            foreach ($a as $k => $v) {
                $out += is_array($v) ? $keys($v, $p.$k.'.') : [$p.$k => preg_match_all('/:([a-z_]+)/', $v, $m) ? collect($m[1])->unique()->sort()->implode(',') : ''];
            }

            return $out;
        };
        $file = fn (string $l) => $keys(require base_path('app/Modules/ServiceWarranty/lang/'.$l.'/service_warranty.php'));
        $this->assertSame($file('bn'), $file('en'));
        $policy = fn (string $l) => $keys(require base_path('app/Modules/ServiceChanges/lang/'.$l.'/service_policy.php'));
        $this->assertSame(array_keys($policy('bn')), array_keys($policy('en')));
        foreach (['bn', 'en'] as $l) {
            $this->assertStringNotContainsString("\u{2014}", file_get_contents(base_path('app/Modules/ServiceWarranty/lang/'.$l.'/service_warranty.php')));
        }
    }

    public function test_the_policy_says_what_is_true_now(): void
    {
        $this->rules(['claim_hours' => 12, 'claims_max' => 2]);
        $this->get(route('services.policy'))->assertOk()->assertSee(__('service_policy.warranty.whose'))->assertSee(__('service_policy.warranty.no_comp'))->assertSee('১২ ঘণ্টার মধ্যে দিন জানাবেন')->assertSee(__('service_policy.goods.sign'));
        $this->rules(['comp_on' => 1, 'comp_percent' => 50, 'comp_max_paisa' => 500000]);
        $this->get(route('services.policy'))->assertOk()->assertSee('সর্বোচ্চ বিলের ৫০% বা ৳৫,০০০')->assertDontSee(__('service_policy.warranty.no_comp'));
        $this->get(route('services.provider_terms'))->assertOk()->assertSee('ওয়ারেন্টি আর জিনিসের তালিকা');
    }
}
