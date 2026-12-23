<?php

namespace App\Modules\ServiceBoard\Tests;

use App\Models\AuditLog;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\Complaints;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBoard\Models\BoardNote;
use App\Modules\ServiceBoard\Support\BoardActs;
use App\Modules\ServiceBookings\Models\BookingAsk;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Models\ServiceSms;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceChanges\Support\Moves;
use App\Modules\ServiceJobs\Models\ServiceQuote;
use App\Modules\ServiceProviders\Models\Provider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M81.15 The admin's board: what needs a hand, filters, one booking, looking at the address, the three acts and notes, who may, and what is kept. Added by hand (batch 23). */
class ServiceBoardTest extends TestCase
{
    use BoardTestSetup, RefreshDatabase;

    private const SECRETS = ['5667788', '৬৬৭৭৮৮', 'কলেজ রোড'];

    private function board(array $query = [])
    {
        return $this->get(route('admin.service_board.index', $query))->assertOk();
    }

    private function listed(string $tab): array
    {
        return $this->board(['status' => $tab])->viewData('rows')->pluck('number')->all();
    }

    private function quote(ServiceBooking $b): void
    {
        (new ServiceQuote)->forceFill(['service_booking_id' => $b->getKey(), 'no' => 1, 'state' => ServiceQuote::SENT, 'labour_paisa' => 70000, 'parts_paisa' => 0, 'total_paisa' => 70000, 'sent_at' => now(), 'form_key' => (string) Str::uuid()])->save();
    }

    private function bill(ServiceBooking $b): ServiceBill
    {
        $bill = (new ServiceBill)->forceFill(['number' => 'SI-26-9'.random_int(10000, 99999), 'service_booking_id' => $b->getKey(), 'kind' => 'work', 'business_id' => $b->business_id, 'user_id' => $b->user_id, 'provider_name' => $b->provider_name, 'state' => 'due', 'labour_paisa' => 50000, 'total_paisa' => 50000, 'issued_at' => now()]);
        $bill->save();

        return $bill;
    }

    public function test_an_empty_board_opens(): void
    {
        $this->signInAdmin(['support']);
        $this->board()->assertSee('এখনো কোনো বুকিং নেই');
        foreach (['waiting', 'pick', 'idle', 'running', 'quotes', 'moves', 'bills', 'nonsense'] as $tab) {
            $this->board(['status' => $tab]);
        }
    }

    public function test_what_needs_a_hand_stands_in_its_tab(): void
    {
        $waiting = $this->booking(['slot' => '16-18']);
        $pick = $this->booking(['slot' => '18-20']);
        Bookings::decline((string) $this->cool->business_id, $pick->number, $this->cool->business->owner, 'busy');
        $moved = $this->confirmed(['slot' => '14-16'], $this->cold);
        Moves::ask($this->buyer, $moved->number, '2026-12-29', '14-16');
        $begun = $this->bringTo($this->confirmed(['slot' => '09-11']), 'started');
        $this->quote($begun);
        $done = $this->bringTo($this->confirmed(['slot' => '09-11'], $this->cold), 'done');
        $this->bill($done);
        $this->signInAdmin(['support']);

        // Nothing is late yet: only who waits and who has to pick.
        $this->assertSame([[$waiting->number], [$pick->number], [], [], [], [$moved->number], []], array_map($this->listed(...), ['waiting', 'pick', 'idle', 'running', 'quotes', 'moves', 'bills']));
        $this->assertCount(5, $this->listed('all'));
        $page = $this->board();
        $this->assertSame('waiting', $page->viewData('board')->tab);
        $page->assertSee($waiting->number)->assertSee('আর ৩০ মিনিট')->assertDontSee($pick->number);
        foreach (self::SECRETS as $secret) {
            $page->assertDontSee($secret);
        }

        // The next day, after eleven.
        $this->travelTo(now('Asia/Dhaka')->setDate(2026, 12, 28)->setTime(15, 0));
        $this->assertSame([[$moved->number], [$begun->number], [$begun->number], []], array_map($this->listed(...), ['idle', 'running', 'quotes', 'bills']));
        $this->travel(3)->days();
        $this->assertSame([$done->number], $this->listed('bills'));
        $this->board(['status' => 'running'])->assertSee('৩ দিন ৪ ঘণ্টা হয়ে গেছে');
    }

    public function test_filters_and_search(): void
    {
        $a = $this->booking(['day' => '2026-12-28']);
        $b = $this->confirmed(['day' => '2026-12-29'], $this->cold);
        $this->signInAdmin(['operations']);
        $found = fn (array $q) => $this->board($q)->viewData('rows')->pluck('number')->all();
        $this->assertSame([$b->number], $found(['q' => $b->number]));
        $this->assertSame([$b->number, $a->number], $found(['q' => '৭৭৮৮']));
        $this->assertCount(2, $found(['q' => '০১৭৫৫৬৬৭৭৮৮']));
        $this->assertSame([], $found(['q' => '০০০০']));
        $this->assertSame([$b->number], $found(['q' => 'ঠান্ডা']));
        $this->assertSame([], $found(['q' => '%']));
        $this->assertSame([$b->number], $found(['state' => 'confirmed']));
        $this->assertSame([$a->number], $found(['status' => 'all', 'day' => '2026-12-28']));
        $this->assertSame([$b->number], $found(['status' => 'all', 'provider' => $this->cold->number]));
        $this->assertCount(2, $found(['status' => 'all', 'kind' => (string) $this->item->service_category_id, 'district' => 'dhaka']));
        $this->assertSame([], $found(['status' => 'all', 'district' => 'gazipur']));
        // Rubbish in the address breaks nothing.
        $this->assertCount(2, $found(['status' => 'all', 'kind' => 'x', 'day' => '2026-99-99', 'district' => 'nowhere', 'state' => 'x', 'provider' => 'x']));
        $this->get(route('admin.service_board.index').'?q[]=a&kind[]=b&status[]=c')->assertOk();
    }

    public function test_the_queues_next_to_it(): void
    {
        $row = $this->complaint($this->bringTo($this->confirmed(), 'done'));
        Complaints::askHelp($row, (string) $this->buyer->id);
        $this->provider([[$this->item, [500, 800]]], ['name' => 'নতুন মিস্ত্রি'])->forceFill(['state' => Provider::WAITING, 'applied_at' => now()])->save();
        $this->signInAdmin();
        $queues = $this->board()->viewData('queues');
        $this->assertSame([1, 1, 0], [$queues['applications']['count'], $queues['complaints']['count'], $queues['complaints_late']['count']]);
        foreach ($queues as $queue) {
            $this->get($queue['url'])->assertOk();
        }
    }

    public function test_one_booking_with_everything_and_the_address_only_for_a_reason(): void
    {
        $b = $this->bringTo($this->confirmed(['problem' => 'ফোন করুন 01712345678']), 'started');
        $this->quote($b);
        $this->bill($b);
        $c = $this->complaint($b);
        (new ServiceSms)->forceFill(['service_booking_id' => $b->getKey(), 'event' => 'confirmed', 'mobile' => '+8801755667788', 'body' => 'x', 'status' => 'sent', 'sent_at' => now(), 'dedupe_key' => 'x'])->save();
        $this->signInAdmin(['support']);
        $page = $this->get(route('admin.service_board.show', $b->number))->assertOk()->assertSee('কুল কেয়ার')->assertSee('নিশ্চিত করেছেন')->assertSee('৳৭০০')->assertSee($c->number)->assertSee('পাঠানো হয়েছে')->assertDontSee('01712345678');
        foreach (self::SECRETS as $secret) {
            $page->assertDontSee($secret);
        }

        $this->post(route('admin.service_board.look', $b->number), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame(0, BoardNote::query()->count());
        $this->post(route('admin.service_board.look', $b->number), ['reason' => 'ক্রেতা ফোন ধরছেন না, 01712345678'])->assertOk()->assertSee('কলেজ রোড')->assertSee('০১৭৫৫৬৬৭৭৮৮')->assertSee('01712345678')->assertHeader('Cache-Control', 'no-store, private');
        $log = AuditLog::query()->withoutGlobalScopes()->where('event', 'platform.service_booking.look')->sole();
        $this->assertStringNotContainsString('01712345678', json_encode($log->getAttributes(), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('কলেজ রোড', json_encode($log->getAttributes(), JSON_UNESCAPED_UNICODE));
        $this->get(route('admin.service_board.show', $b->number))->assertOk()->assertSee('ঠিকানা ও নম্বর দেখেছে')->assertDontSee('কলেজ রোড');
        $this->get(route('admin.service_board.show', 'SB-261227-9999'))->assertNotFound();
    }

    public function test_cancel_is_free_and_both_hear_why(): void
    {
        $b = $this->confirmed();
        $b->forceFill(['terms' => ['cancel_paisa' => 20000, 'cancel_free_hours' => 48] + (array) $b->terms])->save();
        $before = [$this->heard($this->buyer, 'service.for_buyer'), $this->heard($this->cool->business->owner, 'service.for_provider')];
        $this->signInAdmin(['support']);
        $url = route('admin.service_board.cancel', $b->number);
        $this->post($url, ['reason' => 'না'])->assertSessionHasErrors('reason');
        $this->post($url, ['reason' => 'সেবাদাতা ফোনে জানিয়েছেন আসবেন না'])->assertSessionHas('success');
        $this->assertSame([ServiceBooking::CANCELLED, 'admin', 'admin', 0], [$b->refresh()->state, $b->closed_by, $b->close_reason, ServiceBill::query()->count()]);
        $this->assertSame(BookingAsk::LEFT, $b->asks()->sole()->result);
        $this->assertSame([$before[0] + 1, $before[1] + 1], [$this->heard($this->buyer, 'service.for_buyer'), $this->heard($this->cool->business->owner, 'service.for_provider')]);
        $this->post($url, ['reason' => 'আবার চাপ দিলাম'])->assertSessionHas('error');
        $this->assertSame(1, BoardNote::query()->count());
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'platform.service_booking.cancel')->count());
        $this->asBuyer();
        $this->get(route('services.booking', $b->number))->assertOk()->assertSee('সেবাদাতা ফোনে জানিয়েছেন আসবেন না')->assertSee('HisabDali এই বুকিং বাতিল করেছে, কোনো খরচ ছাড়া।')->assertSee(__('service_booking.actions.admin_cancelled'));
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee('সেবাদাতা ফোনে জানিয়েছেন আসবেন না');

        // One that was begun and never finished can end too; one that is done cannot.
        $c = $this->bringTo($this->confirmed(), 'started');
        $d = $this->bringTo($this->confirmed(['slot' => '14-16']), 'done');
        $this->signInAdmin(['support']);
        $this->post(route('admin.service_board.cancel', $c->number), ['reason' => 'সেবাদাতা মাঝপথে চলে গেছেন'])->assertSessionHas('success');
        $this->post(route('admin.service_board.cancel', $d->number), ['reason' => 'ভুল করে চাপ দিলাম'])->assertSessionHas('error');
        $this->assertSame([ServiceBooking::CANCELLED, ServiceBooking::DONE], [$c->refresh()->state, $d->refresh()->state]);
    }

    public function test_the_buyer_picks_again(): void
    {
        $b = $this->confirmed();
        $this->signInAdmin(['operations']);
        $this->post(route('admin.service_board.open', $b->number), ['reason' => 'সেবাদাতার ফোন বন্ধ'])->assertSessionHas('success');
        $this->assertSame([ServiceBooking::PICK, null], [$b->refresh()->state, $b->confirmed_at]);
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertSee('সেবাদাতার ফোন বন্ধ')->assertDontSee('কলেজ রোড');
        // It is no mark against the old one: the buyer may pick him again.
        $this->assertSame([], Bookings::saidNo($b, '2026-12-28', '11-13'));
        Bookings::pick($this->buyer, $b->number, $this->cold->slug, '2026-12-28', '11-13');
        $this->asProvider($this->cold);
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertDontSee('সেবাদাতার ফোন বন্ধ');

        // Its time came: it lapsed, and can be opened again for three days.
        $this->travelTo(now('Asia/Dhaka')->setDate(2026, 12, 28)->setTime(12, 0));
        Bookings::run();
        $this->assertSame(ServiceBooking::LAPSED, $b->refresh()->state);
        $this->signInAdmin(['operations']);
        $this->post(route('admin.service_board.open', $b->number), ['reason' => 'ক্রেতা এখনো চান'])->assertSessionHas('success');
        $this->assertSame([ServiceBooking::PICK, null, null], [$b->refresh()->state, $b->closed_at, $b->closed_by]);
        $this->assertTrue($b->pickUntil()->isFuture());
        Bookings::pick($this->buyer, $b->number, $this->cool->slug, '2026-12-29', '11-13');
        $this->assertSame(ServiceBooking::REQUESTED, $b->refresh()->state);
        $this->travel(2)->days();
        Bookings::run();
        $this->travel(4)->days();
        $this->assertFalse(BoardActs::mayOpen($b->refresh()));
    }

    public function test_more_time_to_answer(): void
    {
        $b = $this->booking();
        $was = $b->answer_by->copy();
        $this->signInAdmin(['support']);
        $url = route('admin.service_board.prolong', $b->number);
        $this->post($url, ['reason' => 'গাড়িতে আছেন', 'minutes' => '৪৫'])->assertSessionHasErrors('minutes');
        $this->post($url, ['reason' => 'গাড়িতে আছেন', 'minutes' => '৬০'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame($was->addMinutes(60)->getTimestamp(), $b->refresh()->answer_by->getTimestamp());
        $this->assertSame($b->answer_by->getTimestamp(), $b->asks()->sole()->answer_by->getTimestamp());
        $this->travel(80)->minutes();
        Bookings::settle((string) $b->id);
        $this->assertSame(ServiceBooking::REQUESTED, $b->refresh()->state);

        // Never past the start of the slot; and what is late already is not made longer.
        $soon = $this->booking(['day' => '2026-12-27', 'slot' => '14-16']);
        $this->post(route('admin.service_board.prolong', $soon->number), ['reason' => 'আরও সময় চান', 'minutes' => '240'])->assertSessionHas('success');
        $this->post(route('admin.service_board.prolong', $soon->number), ['reason' => 'আরও সময় চান', 'minutes' => '240'])->assertSessionHas('success');
        $this->assertSame($soon->refresh()->starts_at->copy()->subMinute()->getTimestamp(), $soon->answer_by->getTimestamp());
        $this->post(route('admin.service_board.prolong', $soon->number), ['reason' => 'আরও সময় চান', 'minutes' => '15'])->assertSessionHas('error');
        $this->travel(1)->hours();
        $this->post($url, ['reason' => 'আরও সময় চান', 'minutes' => '15'])->assertSessionHas('error');
        $this->assertSame(ServiceBooking::PICK, $b->refresh()->state);
    }

    public function test_a_note_is_for_hisabdali_only(): void
    {
        $b = $this->confirmed();
        $this->signInAdmin(['support']);
        $heard = DB::table('notifications')->count();
        $this->post(route('admin.service_board.note', $b->number), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.service_board.note', $b->number), ['note' => 'ক্রেতা রেগে আছেন'])->assertSessionHasNoErrors();
        $this->get(route('admin.service_board.show', $b->number))->assertOk()->assertSee('ক্রেতা রেগে আছেন');
        $this->assertSame($heard, DB::table('notifications')->count());
        $this->asBuyer();
        $this->get(route('services.booking', $b->number))->assertOk()->assertDontSee('ক্রেতা রেগে আছেন');
        $this->asProvider();
        $this->get(route('panel.service_bookings.show', $b->number))->assertOk()->assertDontSee('ক্রেতা রেগে আছেন');
    }

    public function test_who_may(): void
    {
        $b = $this->confirmed();
        $urls = [route('admin.service_board.index'), route('admin.service_board.show', $b->number)];
        $acts = array_map(fn ($do) => route('admin.service_board.'.$do, $b->number), ['look', 'note', 'cancel', 'open', 'prolong']);
        $this->signInAdmin(['content']);
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
        foreach ($acts as $url) {
            $this->post($url, ['reason' => 'কারণ আছে', 'note' => 'কারণ আছে', 'minutes' => '15'])->assertForbidden();
        }
        auth('admin')->logout();
        $this->asBuyer();
        $this->get($urls[0])->assertRedirect();
        $this->post($acts[2], ['reason' => 'কারণ আছে'])->assertRedirect();
        $this->assertSame([ServiceBooking::CONFIRMED, 0], [$b->refresh()->state, BoardNote::query()->count()]);
    }

    public function test_every_page_in_english(): void
    {
        $b = $this->bringTo($this->confirmed(), 'started');
        $this->quote($b);
        $this->bill($b);
        $this->complaint($b);
        $m = $this->confirmed(['slot' => '14-16']);
        Moves::ask($this->buyer, $m->number, '2026-12-29', '14-16');
        $this->signInAdmin()->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);
        $urls = array_map(fn ($t) => route('admin.service_board.index', ['status' => $t]), ['waiting', 'pick', 'idle', 'running', 'quotes', 'moves', 'bills', 'all']);

        foreach ([...$urls, route('admin.service_board.show', $b->number), route('admin.service_board.show', $m->number)] as $url) {
            $html = (string) $this->get($url)->assertOk()->assertSee('Service bookings')->getContent();
            $this->assertDoesNotMatchRegularExpression('/(service_board|service_booking|complaint_service|complaint)\.[a-z_]+/', strip_tags($html));
        }
        $this->post(route('admin.service_board.open', $m->number), ['reason' => 'The provider is ill'])->assertSessionHas('success', 'The buyer can pick again and was told.');
        foreach (['bn', 'en'] as $l) {
            foreach (['buyer', 'provider'] as $who) {
                foreach (BoardNote::TOLD as $kind) {
                    $this->assertNotSame('service_board.notice.'.$who.'.'.$kind.'.body', __('service_board.notice.'.$who.'.'.$kind.'.body', [], $l));
                }
            }
            $this->assertSame([], array_diff_key(self::flat((array) trans('service_board', [], 'bn')), self::flat((array) trans('service_board', [], $l))));
            $this->assertSame([], array_diff_key(self::flat((array) trans('complaint_service', [], 'bn')), self::flat((array) trans('complaint_service', [], $l))));
        }
    }

    public function test_what_is_kept_and_for_whom(): void
    {
        $b = $this->bringTo($this->confirmed(), 'done');
        $row = $this->complaint($b);
        $admin = $this->signInAdmin();
        BoardActs::note($b, 'করিম সাহেব রেগে আছেন', $admin);
        $set = collect(ExportSets::business($this->cool->business)['sets'])->keyBy('key');
        $json = json_encode($set['service_complaints']['query']->get()->map(fn ($r) => array_intersect_key((array) $r, array_flip($set['service_complaints']['columns']))), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString($row->number, $json);
        $this->assertStringContainsString($b->number, $json);
        $this->assertStringNotContainsString('করিম', $json);
        $this->assertFalse($set->has('complaints') && $set['complaints']['query']->count() > 0);
        $this->assertSame(1, collect(ExportSets::personal($this->buyer))->keyBy('key')['complaints']['query']->count());

        $request = AccountDeletion::request($this->buyer, 'web', null);
        $request->forceFill(['effective_at' => now()->subMinute()])->save();
        $this->assertTrue(AccountDeletion::complete((string) $request->id));
        $this->assertSame(['', 'মুছে ফেলা ব্যবহারকারী', ''], [BoardNote::query()->sole()->body, $row->refresh()->person_name, $row->person_mobile]);
        $this->signInAdmin();
        $this->get(route('admin.service_board.show', $b->number))->assertOk();
        $this->get(route('admin.complaints.show', $row->number))->assertOk();
        $this->asProvider();
        $this->get(route('panel.complaints.show', $row->number))->assertOk();
    }

    public function test_the_tables_go_and_come_back_with_rows_in_place(): void
    {
        $b = $this->bringTo($this->confirmed(), 'done');
        $mine = $this->complaint($b);
        $admin = $this->signInAdmin();
        Complaints::decide($mine, 'provider_fault', 'ঠিক হয়নি', (string) $admin->id);
        $theirs = Complaints::openByProvider($b, (string) $this->cool->business_id, 'not_paid', 'টাকা দেননি', [], null);
        Complaints::solve($theirs, null, Complaint::SELLER);
        $path = 'app/Modules/Complaints/Database/Migrations/2026_12_28_106000_open_complaints_to_services.php';
        $migration = require base_path($path);
        $migration->down();
        $this->assertSame(['other', 'other', null], [DB::table('complaints')->where('id', $mine->id)->value('kind'), DB::table('complaints')->where('id', $mine->id)->value('result'), DB::table('complaints')->where('id', $theirs->id)->value('user_id')]);
        $this->assertSame('system', DB::table('complaints')->where('id', $theirs->id)->value('closed_by'));
        $migration->up();
        $this->assertSame(2, Complaint::query()->where('by_side', 'buyer')->whereNull('service_booking_id')->count());
        $board = require base_path('app/Modules/ServiceBoard/Database/Migrations/2026_12_28_106100_create_service_board_notes_table.php');
        BoardActs::note($b, 'একটা নোট', $admin);
        $board->down();
        $board->up();
        $this->assertSame(0, BoardNote::query()->count());
        $this->assertSame(0, Artisan::call('migrate', ['--pretend' => true, '--force' => true]));
    }

    /** @return array<string, mixed> */
    private static function flat(array $words): array
    {
        return Arr::dot($words);
    }
}
