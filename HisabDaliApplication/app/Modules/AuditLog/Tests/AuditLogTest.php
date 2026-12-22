<?php

namespace App\Modules\AuditLog\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\Business\BusinessSetup;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/**
 * M02.05 Audit log: the writer (masking, who, which business), the
 * append-only table, the admin page (PG-D20) and the business's own page
 * (SRS FR-M02.05-04, -05, -06; AC-M02.05-03; FR-M24.02-09). Written by
 * hand: the log has no add or edit form.
 */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function otherBusiness(): Business
    {
        $owner = User::factory()->create(['name' => 'অন্য মালিক']);
        $business = BusinessSetup::create($owner, ['name' => 'অন্য দোকান', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        CurrentBusiness::clear();

        return $business;
    }

    public function test_record_masks_secrets_and_numbers_and_fills_who_and_business(): void
    {
        ['user' => $owner, 'business' => $business] = $this->signInOwner();
        $membership = Membership::withoutGlobalScope('business')->where('business_id', $business->getKey())->firstOrFail();
        CurrentBusiness::set($business, $membership);
        $this->be($owner);

        $log = Audit::record('core.business.member.invited', $membership,
            summary: 'নমুনা আমন্ত্রণ',
            changes: ['mobile' => [null, '+8801711000001'], 'password' => ['a', 'b'], 'temp_password' => [null, 'x'], 'status' => [null, 'invited']],
            meta: ['reason' => 'পরীক্ষা', 'otp' => '123456']);

        $log->refresh();
        $this->assertSame($business->getKey(), $log->business_id);
        $this->assertSame('user', $log->actor_type);
        $this->assertSame($owner->getKey(), $log->actor_user_id);
        $this->assertSame($owner->name, $log->actor_name);
        $this->assertSame('membership', $log->subject_type);
        $this->assertSame([null, '•••••••0001'], $log->changes['mobile']);
        $this->assertSame([null, 'invited'], $log->changes['status']);
        $this->assertArrayNotHasKey('password', $log->changes);
        $this->assertArrayNotHasKey('temp_password', $log->changes);
        $this->assertSame(['reason' => 'পরীক্ষা'], $log->meta);
    }

    public function test_diff_lists_what_changed(): void
    {
        ['business' => $business] = $this->signInOwner();
        CurrentBusiness::set($business, Membership::withoutGlobalScope('business')->where('business_id', $business->getKey())->firstOrFail());

        $role = Role::query()->where('key', 'viewer')->firstOrFail();
        $old = $role->name_bn;
        $role->update(['name_bn' => 'শুধু দেখা']);

        $this->assertSame(['name_bn' => [$old, 'শুধু দেখা']], Audit::diff($role));
    }

    public function test_rows_cannot_be_changed_or_deleted(): void
    {
        $log = Audit::record('core.business.role.created', summary: 'নমুনা', business: false);

        try {
            $log->forceFill(['event' => 'x'])->save();
            $this->fail('An audit row was changed.');
        } catch (LogicException) {
        }

        try {
            $log->delete();
            $this->fail('An audit row was deleted.');
        } catch (LogicException) {
        }

        if (DB::getDriverName() === 'pgsql') {
            $this->expectException(QueryException::class);
            DB::table('audit_logs')->where('id', $log->id)->update(['event' => 'x']);
        }

        $this->assertSame('core.business.role.created', $log->fresh()->event);
    }

    public function test_admin_page_lists_and_filters_events(): void
    {
        $other = $this->otherBusiness();
        Audit::record('admin.business.suspended', $other, summary: 'অন্য দোকান স্থগিত', meta: ['reason' => 'নমুনা কারণ লেখা হলো'], business: $other, actor: User::factory()->create(['name' => 'নাসির অ্যাডমিন']), actorType: 'admin');
        Audit::record('core.party.party.created', summary: 'পার্টি যোগ ৳৫০০ বাকি', business: $other, actor: $other->owner);

        $this->signInAdmin(['operations']);

        $this->get(route('admin.audit_log.index'))->assertOk()
            ->assertSee(__('audit_log.events.admin.business.suspended'))
            ->assertSee(__('audit_log.events.core.party.party.created'))
            ->assertDontSee('৳৫০০');

        $this->get(route('admin.audit_log.index', ['who' => 'admin']))->assertOk()
            ->assertSee('নাসির অ্যাডমিন')
            ->assertViewHas('logs', fn ($logs) => $logs->pluck('event')->unique()->all() === ['admin.business.suspended']);

        $this->get(route('admin.audit_log.index', ['from' => '2020-01-01', 'to' => '2026-12-31']))->assertOk()
            ->assertSee(__('audit_log.range_too_long'));
    }

    public function test_admin_cannot_see_the_details_of_a_business_entry(): void
    {
        $other = $this->otherBusiness();
        $log = Audit::record('core.party.party.updated', summary: 'বাকি ৳১২,৫০০', changes: ['opening_balance' => ['0', '12500']], business: $other, actor: $other->owner);
        $this->signInAdmin(['super']);

        $this->get(route('admin.audit_log.show', $log))->assertOk()
            ->assertSee(__('audit_log.books_hidden'))
            ->assertDontSee('12500')
            ->assertDontSee('৳১২,৫০০');
    }

    public function test_admin_page_needs_its_permission(): void
    {
        $this->signInAdmin(['support']);

        $this->get(route('admin.audit_log.index'))->assertForbidden();
    }

    public function test_owner_sees_only_their_own_business_events(): void
    {
        $other = $this->otherBusiness();
        ['user' => $owner, 'business' => $business] = $this->signInOwner();

        Audit::record('core.business.role.updated', summary: 'আমার ভূমিকা বদল', business: $business, actor: $owner);
        Audit::record('core.business.role.updated', summary: 'অন্যের ভূমিকা বদল', business: $other, actor: $other->owner);
        Audit::record('admin.user.locked', $owner, summary: 'ব্যবহারকারী-স্তরের ঘটনা', business: false, actorType: 'system');
        $admin = User::factory()->create(['name' => 'গোপন অ্যাডমিন']);
        Audit::record('admin.business.suspended', $business, summary: 'স্থগিত', meta: ['reason' => 'অভিযোগ পাওয়া গেছে'], business: $business, actor: $admin, actorType: 'admin');

        $this->get(route('panel.audit_log.index'))->assertOk()
            ->assertSee(__('audit_log.events.core.business.role.updated'))
            ->assertSee(__('audit_log.actor.team'))
            ->assertDontSee('গোপন অ্যাডমিন')
            ->assertDontSee('ব্যবহারকারী-স্তরের ঘটনা')
            ->assertViewHas('logs', fn ($logs) => ! $logs->contains('event', 'admin.user.locked') && $logs->every(fn ($log) => $log->business_id === $business->getKey()));

        $foreign = AuditLog::query()->where('business_id', $other->getKey())->firstOrFail();
        $this->get(route('panel.audit_log.show', $foreign))->assertNotFound();

        $mine = AuditLog::query()->where('business_id', $business->getKey())->where('event', 'core.business.role.updated')->firstOrFail();
        $this->get(route('panel.audit_log.show', $mine))->assertOk()->assertSee('আমার ভূমিকা বদল');
    }

    public function test_manager_may_read_the_log_but_data_entry_may_not(): void
    {
        ['business' => $business] = $this->signInOwner();

        $this->signInStaff($business, 'manager');
        $this->get(route('panel.audit_log.index'))->assertOk();

        $this->signInStaff($business, 'data_entry');
        $this->get(route('panel.audit_log.index'))->assertForbidden();
    }

    public function test_empty_period_shows_the_empty_message(): void
    {
        $this->signInOwner();

        // Opening the business is itself in the log (its chart of accounts), so ask for days before it.
        $this->get(route('panel.audit_log.index', ['from' => '2020-01-01', 'to' => '2020-01-02']))->assertOk()->assertSee(__('audit_log.empty'));
    }
}
