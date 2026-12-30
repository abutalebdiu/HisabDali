<?php

namespace App\Modules\FishCycles\Tests;

use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\FishCycles\Support\Moves;
use App\Modules\FishPonds\Models\FishLease;
use App\Modules\FishPonds\Support\Leases;
use App\Modules\Livestock\Models\LivestockBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M85.01, M85.02 Every link, button and odd form of the pages of ponds, leases and cycles. Added by hand (batch 47). */
class FishWalkTest extends TestCase
{
    use FishSetup;
    use PageWalk;
    use RefreshDatabase;

    private const NAMES = ['উত্তর পুকুর', 'বড় পুকুর', 'খালি পুকুর', 'রুই, কাতলা, ডিসেম্বর ২০২৬', 'রুই, ডিসেম্বর ২০২৬', 'রুই', 'কাতলা', 'নমুনা হ্যাচারি', 'রমজান আলী', 'পুকুর থেকে আনা', ' থেকে আনা'];

    private const OWN = '#^/panel/(fish_ponds|fish_leases|fish_cycles)#';

    /** @return array{0: LivestockBatch, 1: FishLease} */
    private function farm(): array
    {
        $batch = $this->stocked();
        $big = $this->water('বড় পুকুর', 66);
        $this->water('খালি পুকুর', 10);
        Moves::write($batch, ['form_key' => (string) Str::uuid(), 'to_unit_id' => (string) $big->id, 'done_on' => '2026-12-15', 'rows' => [['kind_id' => $this->kind($batch, 'রুই'), 'heads' => 100]]], (string) $this->user->id);
        $lease = Leases::create($this->business, ['form_key' => (string) Str::uuid(), 'ponds' => [(string) $batch->livestock_unit_id, (string) $big->id], 'party_name' => 'রমজান আলী', 'from_on' => '2025-06-01', 'to_on' => '2027-05-31', 'freq' => 'yearly', 'timing' => 'advance', 'amount_paisa' => 3000000], (string) $this->user->id);
        Leases::pay($lease, ['form_key' => (string) Str::uuid(), 'day' => '2026-12-20', 'due' => '2025-06-01', 'amount_paisa' => 1000000, 'pay' => 'due'], (string) $this->user->id);

        return [$batch, $lease];
    }

    public function test_every_link_and_button_of_these_pages(): void
    {
        $this->farm();
        $walk = $this->walkPages([route('panel.fish_ponds.index'), route('panel.fish_cycles.index'), route('panel.fish_leases.index')], self::OWN, 'bn', self::NAMES, 190);
        $this->assertSame([], $walk['faults']);
        $this->assertGreaterThan(12, $walk['pages']);
        $this->language('en');
        $walk = $this->walkPages([route('panel.fish_ponds.index'), route('panel.fish_cycles.index'), route('panel.fish_leases.index')], self::OWN, 'en', self::NAMES, 190);
        $this->assertSame([], $walk['faults']);
    }

    public function test_odd_forms_end_in_no_fault(): void
    {
        [$batch, $lease] = $this->farm();
        $this->assertSame([], $this->sendOddForms([
            route('panel.fish_ponds.create'), route('panel.fish_ponds.create', ['many' => 1]), route('panel.fish_ponds.edit', $batch->livestock_unit_id), route('panel.fish_leases.create'), route('panel.fish_leases.show', $lease), route('panel.fish_leases.edit', $lease), route('panel.fish_leases.renewal', $lease),
        ]));
    }

    public function test_odd_forms_of_cycles_end_in_no_fault(): void
    {
        [$batch] = $this->farm();
        $this->assertSame([], $this->sendOddForms([route('panel.fish_cycles.create'), route('panel.fish_cycles.more', $batch), route('panel.fish_cycles.moving', $batch), route('panel.fish_cycles.edit', $batch), route('panel.fish_cycles.finish', $batch), route('panel.fish_cycles.show', $batch)]));
    }
}
