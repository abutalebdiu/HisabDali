<?php

namespace App\Modules\HotelGuests\Tests;

use App\Models\AuditLog;
use App\Models\BusinessModule;
use App\Modules\DataRetention\Database\Seeders\DataClassSeeder;
use App\Modules\DataRetention\Models\DataClass;
use App\Modules\HotelGuests\Models\HotelPaperGate;
use App\Modules\HotelGuests\Support\PaperGate;
use App\Modules\HotelGuests\Support\PaperGates;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M69.03 The switch of /admin/hotel_papers: shut at the start, opened only by a super admin with a lawyer's opinion. Added by hand (batch 41). */
class PaperGateTest extends TestCase
{
    use GuestSetup;
    use RefreshDatabase;

    private const OPINION = ['lawyer' => 'অ্যাডভোকেট নমুনা', 'opinion_on' => '2026-12-20', 'words' => 'নম্বর রাখা যায়, ছবি রাখা যায় না।', 'keep_days' => '৪৫'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpGuests();
    }

    public function test_it_is_shut_for_everybody_at_the_start(): void
    {
        $this->assertFalse(PaperGate::open($this->hotel));
        $this->assertFalse(PaperGate::pictures($this->hotel));
        $this->not('shut', fn () => PaperGate::assertOpen($this->hotel));
    }

    public function test_a_super_admin_opens_it_with_the_opinion_and_shuts_it_with_a_reason(): void
    {
        $this->signInAdmin();
        $page = $this->clean($this->get(route('admin.hotel_papers.index')));
        $page->assertSee('আইনজীবীর কোনো মত লেখা নেই')->assertSee('বন্ধ');

        // Every box is needed.
        foreach (['lawyer', 'opinion_on', 'words', 'keep_days'] as $box) {
            $this->post(route('admin.hotel_papers.open'), [$box => ''] + self::OPINION)->assertSessionHasErrors($box);
        }

        $this->post(route('admin.hotel_papers.open'), ['opinion_on' => '2026-12-30'] + self::OPINION)->assertSessionHasErrors('opinion_on');
        $this->assertFalse(PaperGate::open($this->hotel));

        // Bangla digits.
        $this->post(route('admin.hotel_papers.open'), self::OPINION)->assertRedirect(route('admin.hotel_papers.index'))->assertSessionHasNoErrors();
        $gate = HotelPaperGate::query()->sole();
        $this->assertSame([45, false], [$gate->keep_days, $gate->pictures]);
        $this->assertTrue(PaperGate::open($this->hotel));
        $this->assertFalse(PaperGate::pictures($this->hotel));
        $this->clean($this->get(route('admin.hotel_papers.index')))->assertSee('৪৫ দিন')->assertSee('অ্যাডভোকেট নমুনা');

        // Only for a hotel with the module on.
        BusinessModule::query()->where('business_id', $this->hotel->id)->where('module', 'M69')->update(['enabled' => false]);
        $this->assertFalse(PaperGate::open($this->hotel->fresh()));
        BusinessModule::query()->where('business_id', $this->hotel->id)->where('module', 'M69')->update(['enabled' => true]);

        // A new opinion takes the place of the old one.
        $this->post(route('admin.hotel_papers.open'), ['keep_days' => '10', 'pictures' => '1'] + self::OPINION);
        $this->assertSame([2, 1], [HotelPaperGate::query()->count(), HotelPaperGate::query()->notShut()->count()]);
        $this->assertTrue(PaperGate::pictures($this->hotel->fresh()));

        $now = HotelPaperGate::query()->notShut()->sole();
        $this->post(route('admin.hotel_papers.shut', $now), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertTrue(PaperGate::open($this->hotel->fresh()));
        $this->post(route('admin.hotel_papers.shut', $now), ['reason' => 'নতুন আইন এসেছে'])->assertSessionHasNoErrors();
        $this->assertFalse(PaperGate::open($this->hotel->fresh()));
        $this->clean($this->get(route('admin.hotel_papers.index')))->assertSee('নতুন আইন এসেছে');
        $this->assertSame(['admin.hotel_paper.opened', 'admin.hotel_paper.opened', 'admin.hotel_paper.shut'], AuditLog::query()->where('event', 'like', 'admin.hotel_paper.%')->orderBy('created_at')->orderBy('id')->pluck('event')->all());
    }

    public function test_who_is_no_super_admin_only_looks(): void
    {
        foreach (['operations', 'support'] as $role) {
            $user = $this->signInAdmin([$role]);
            $this->clean($this->get(route('admin.hotel_papers.index')))->assertDontSee('লিখে চালু করুন');
            $this->post(route('admin.hotel_papers.open'), self::OPINION)->assertForbidden();
            // Asked again by the writer itself.
            $this->not('not_you', fn () => PaperGates::open(self::OPINION, $user));
        }

        $gate = $this->openGate();
        $this->post(route('admin.hotel_papers.shut', $gate), ['reason' => 'বন্ধ করতে চাই'])->assertForbidden();
        $this->signInAdmin(['content']);
        $this->get(route('admin.hotel_papers.index'))->assertForbidden();
        $this->assertTrue(PaperGate::open($this->hotel->fresh()));
    }

    public function test_only_one_opinion_can_be_open(): void
    {
        $this->openGate();
        $this->expectException(UniqueConstraintViolationException::class);
        DB::transaction(fn () => $this->openGate());
    }

    /** The list of data classes (M26) names every table of batch 41, also the one with the opinions. */
    public function test_every_new_table_has_a_class_of_data(): void
    {
        $this->seed(DataClassSeeder::class);
        $named = DataClass::query()->pluck('tables')->flatMap(fn (?string $t) => array_map(trim(...), explode(',', (string) $t)))->all();
        $new = ['event_gears', 'event_gear_counts', 'event_gear_uses', 'gear_hires', 'gear_hire_lines', 'gear_hire_backs', 'factory_goods', 'factory_boms', 'factory_bom_lines', 'factory_orders', 'factory_order_lines', 'factory_runs', 'factory_run_wastes',
            'hotel_room_types', 'hotel_rates', 'hotel_rooms', 'hotel_room_shuts', 'hotel_stays', 'hotel_stay_nights', 'hotel_stay_changes', 'hotel_agents', 'hotel_agent_stays', 'hotel_guests', 'hotel_guest_papers', 'hotel_paper_gates'];
        $this->assertSame([], array_values(array_diff($new, $named)));
    }

    public function test_the_page_in_english(): void
    {
        $this->signInAdmin();
        $this->english(route('admin.hotel_papers.index'));
        $this->openGate(['lawyer' => 'Sample lawyer', 'words' => 'Numbers may be kept.']);
        $this->openGateBefore();
        $this->english(route('admin.hotel_papers.index'));
    }

    private function openGateBefore(): void
    {
        $this->openGate(['lawyer' => 'Sample lawyer', 'words' => 'An older opinion.', 'shut_at' => now(), 'shut_reason' => 'Replaced', 'pictures' => false]);
    }
}
