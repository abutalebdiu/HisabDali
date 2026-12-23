<?php

namespace App\Modules\Committees\Tests;

use App\Models\User;
use App\Modules\Committees\Models\Committee;
use App\Modules\Committees\Models\CommitteePerson;
use App\Modules\Committees\Support\CommitteeEnd;
use App\Modules\Committees\Support\Committees;
use App\Modules\Committees\Support\Posts;
use App\Modules\Committees\Support\Seats;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\CommunitySettings;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityPeople\Tests\MosqueSetup;
use App\Modules\Parties\Models\Party;
use App\Support\Business\BusinessSetup;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M48.01 Committees: one managing committee at a time, who sits in it, the history, the notice before the end. Added by hand (batch 29). */
class CommitteeTest extends TestCase
{
    use MosqueSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMosque();
    }

    private function committee(string $from = '2024-01-10', array $more = []): Committee
    {
        return Committees::save($this->mosque, null, $more + ['name' => 'কমিটি '.$from, 'kind' => 'managing', 'from_on' => $from], $this->mosqueUserId);
    }

    private function seat(Committee $committee, Party $party, string $post = 'member', array $more = []): CommitteePerson
    {
        return Seats::add($committee, $more + ['party_id' => (string) $party->getKey(), 'post' => $post], $this->mosqueUserId);
    }

    private function refused(string $reason, Closure $do): void
    {
        try {
            $do();
        } catch (CommunityException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());

            return;
        }

        $this->fail('Not refused: '.$reason);
    }

    public function test_a_new_managing_committee_ends_the_old_one_with_a_yes(): void
    {
        $old = $this->committee();
        $this->refused('end_old', fn () => $this->committee('2026-12-01'));
        $this->refused('open_first', fn () => $this->committee('2024-01-10', ['end_old' => true]));
        $this->assertTrue($old->fresh()->isOpen());
        $new = $this->committee('2026-12-01', ['end_old' => true]);
        $this->assertSame(['2026-12-01', null], [$old->fresh()->ended_on->toDateString(), $new->ended_on]);
        $this->assertTrue(Committees::managing($this->mosque)->is($new));
        // Building committees stand beside it.
        $this->committee('2026-12-05', ['kind' => 'building']);
        $this->committee('2026-12-06', ['kind' => 'building']);
        // One of long ago, with its last day, where no other was.
        $this->refused('overlap', fn () => $this->committee('2020-01-01', ['ended_on' => '2024-01-11']));
        $this->assertSame('2024-01-10', $this->committee('2020-01-01', ['ended_on' => '2024-01-10'])->ended_on->toDateString());
        $this->refused('until_first', fn () => $this->committee('2019-01-01', ['ended_on' => '2018-01-01']));
        $this->refused('until_first', fn () => $this->committee('2019-01-01', ['until_on' => '2018-01-01']));
        // Not opened again while a later one is there.
        $this->refused('there_is_one', fn () => Committees::reopen($old));
        $this->refused('not_open', fn () => Committees::end($old, '2026-12-23', null));
        // The database says the same.
        $this->expectException(UniqueConstraintViolationException::class);
        (new Committee)->forceFill(['business_id' => $this->mosque->getKey(), 'name' => 'আরেকটা', 'kind' => 'managing', 'from_on' => '2026-12-10'])->save();
    }

    public function test_ended_opened_and_deleted(): void
    {
        $row = $this->committee();
        $seat = $this->seat($row, $this->person('আব্দুল করিম'), 'president', ['from_on' => '2025-05-01']);
        $this->refused('seat_after', fn () => Committees::end($row, '2025-01-01', null));
        $this->assertSame(['2026-12-20', 'মেয়াদ শেষ'], [($done = Committees::end($row, '2026-12-20', 'মেয়াদ শেষ'))->ended_on->toDateString(), $done->end_words]);
        $this->assertCount(1, Seats::now($done));
        $this->assertTrue(Committees::reopen($row)->isOpen());
        $this->refused('has_people', fn () => Committees::delete($row));
        Seats::remove($seat);
        Committees::delete($row);
        $this->assertSame(0, Committee::query()->count());
    }

    public function test_a_form_sent_twice_makes_one_committee(): void
    {
        $key = (string) Str::uuid();
        $this->assertTrue($this->committee('2024-01-10', ['form_key' => $key])->is($this->committee('2024-01-10', ['form_key' => $key])));
    }

    public function test_posts_and_seats(): void
    {
        $row = $this->committee();
        [$a, $b, $c] = [$this->person('আব্দুল করিম'), $this->person('নুরুল হক'), $this->person('আবুল কাশেম')];
        $member = $this->seat($row, $c);
        $president = $this->seat($row, $a, 'president');
        $this->refused('seated', fn () => $this->seat($row, $a, 'treasurer'));
        $this->refused('two', fn () => $this->seat($row, $b, 'president'));
        $this->refused('post', fn () => $this->seat($row, $b, 'king'));
        $this->refused('party', fn () => Seats::add($row, ['post' => 'member'], $this->mosqueUserId));
        $this->refused('from_first', fn () => $this->seat($row, $b, 'member', ['from_on' => '2023-12-31']));
        $second = $this->seat($row, $b, 'president', ['two' => true]);
        $this->assertSame(['আব্দুল করিম', 'নুরুল হক', 'আবুল কাশেম'], Seats::now($row->fresh())->map->name()->all());
        // Own words; the name of a known post is that post.
        Seats::change($second, ['post_words' => 'উপদেষ্টা']);
        $this->assertSame(['উপদেষ্টা', 'উপদেষ্টা', 55], [$second->refresh()->post, $second->postLabel('en'), $second->sort]);
        $this->assertSame(['treasurer', 'secretary', 'Treasurer'], [Posts::keep(null, 'কোষাধ্যক্ষ '), Posts::keep('member', 'General Secretary'), Posts::label('treasurer', 'en')]);
        // Left, and in again with another post: both stay in the history.
        $this->refused('until_first', fn () => Seats::leave($president, '2023-01-01', null));
        Seats::leave($president, '2026-06-30', 'অসুস্থ');
        $this->refused('left', fn () => Seats::leave($president, '2026-07-01', null));
        $this->seat($row, $a, 'treasurer', ['from_on' => '2026-07-01']);
        $this->assertSame([3, 1, 2], [Seats::now($row->fresh())->count(), Seats::left($row->fresh())->count(), Seats::of($a)->count()]);
        // Somebody of another business: not found.
        $other = BusinessSetup::create(User::factory()->create(), ['name' => 'আরেক মসজিদ', 'type' => 'mosque', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        $this->refused('party', fn () => $this->seat($row, $this->person('অন্য জন', business: $other)));
        $this->refused('party', fn () => $this->seat($row, People::anonymous($this->mosque)));
        // Deleted in M10: the seat stays without a name.
        Party::query()->whereKey($c->getKey())->delete();
        $this->assertSame('নাম মুছে ফেলা হয়েছে', $member->fresh()->name());
        // Another first day: who began with it goes along.
        $this->refused('seat_before', fn () => Committees::save($this->mosque, $row, ['from_on' => '2026-07-15'], $this->mosqueUserId));
        Committees::save($this->mosque, $row, ['from_on' => '2024-02-01'], $this->mosqueUserId);
        $this->assertSame(['2024-02-01', '2026-07-01'], [$member->fresh()->from_on->toDateString(), Seats::of($a)->first()->from_on->toDateString()]);
    }

    public function test_somebody_new_becomes_a_member_and_a_member_is_found_by_mobile(): void
    {
        $row = $this->committee();
        $seat = Seats::add($row, ['name' => 'কবির হোসেন', 'mobile' => '+8801711000931', 'post' => 'secretary'], $this->mosqueUserId);
        $this->assertSame(1, People::row($seat->party)->number);
        $building = $this->committee('2026-01-01', ['kind' => 'building']);
        $this->assertSame($seat->party_id, Seats::add($building, ['name' => 'কবির হোসেন', 'mobile' => '+8801711000931', 'post' => 'member'], $this->mosqueUserId)->party_id);
    }

    public function test_a_copy_takes_who_was_picked(): void
    {
        $old = $this->committee();
        [$a, $b] = [$this->seat($old, $this->person('আব্দুল করিম'), 'president'), $this->seat($old, $this->person('নুরুল হক'), 'treasurer')];
        $gone = $this->seat($old, $this->person('আবুল কাশেম'));
        Seats::leave($gone, '2026-01-01', null);
        $new = $this->committee('2026-12-01', ['end_old' => true, 'copy' => (string) $old->getKey(), 'seats' => [(string) $a->getKey(), (string) $gone->getKey()]]);
        $this->assertSame([['আব্দুল করিম', 'president', '2026-12-01']], $new->seats->map(fn ($s) => [$s->name(), $s->post, $s->from_on->toDateString()])->all());
        $this->assertNull($b->fresh()->until_on);
    }

    public function test_one_notice_before_the_planned_end_and_no_names(): void
    {
        $row = $this->committee('2024-01-10', ['name' => 'করিম সাহেবের কমিটি', 'until_on' => '2027-01-30']);
        $this->seat($row, $this->person('আব্দুল করিম'), 'president');
        $this->assertSame(0, CommitteeEnd::run());
        Carbon::setTestNow(Carbon::parse('2026-12-31 06:30', 'Asia/Dhaka')->utc());
        $this->assertSame(0, CommitteeEnd::run());
        Carbon::setTestNow(Carbon::parse('2026-12-31 08:14', 'Asia/Dhaka')->utc());
        $this->assertSame([1, 0], [CommitteeEnd::run(), CommitteeEnd::run()]);
        $note = DB::table('notifications')->where('type', 'community.committee_end')->where('channel', 'in_app')->sole();
        $all = json_encode($note, JSON_UNESCAPED_UNICODE);
        $words = json_encode(json_decode($all, true), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('৩০ দিন বাকি', stripcslashes($words));
        $this->assertStringNotContainsString('করিম', $words);
        // Another end is told again; not when it is switched off, ended, or the module is off.
        Committees::save($this->mosque, $row, ['until_on' => '2027-01-10'], $this->mosqueUserId);
        CommunitySettings::save($this->mosque, ['end_notice' => false]);
        $this->assertSame(0, CommitteeEnd::run());
        CommunitySettings::save($this->mosque, ['end_notice' => true, 'end_days' => 5]);
        $this->assertSame(0, CommitteeEnd::run());
        CommunitySettings::save($this->mosque, ['end_days' => 10]);
        $this->assertSame(1, CommitteeEnd::run());
        $this->assertSame(0, DB::table('sms_messages')->count());
    }
}
