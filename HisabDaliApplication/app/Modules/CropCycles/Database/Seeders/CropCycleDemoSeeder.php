<?php

namespace App\Modules\CropCycles\Database\Seeders;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Crop;
use App\Models\CropVariety;
use App\Models\Membership;
use App\Models\Operation;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\User;
use App\Modules\CropCycles\Models\CropTaskTemplate;
use App\Modules\CropCycles\Support\CropCalendar;
use App\Modules\CropCycles\Support\CropCycleService;
use App\Modules\Farm\Database\Seeders\FarmDemoSeeder;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Operations\Support\ActivityRecorder;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\OperationSettings;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Demo crop cycles, field work and tasks (M06.01 / M06.02 / M06.04 / M41)
 * for the demo farm (FarmDemoSeeder, Agent B), else the first business with
 * an active land plot:
 *
 *   আমন ধান (খরিফ-২) on the borga plot, started 20-07, now harvesting:
 *     seedbed, tilling by tractor (paid), transplanting, urea, weeding.
 *   আলু (রবি) on the own plot, started 10-11, with the potato list from
 *     the start: tilling by tiller (paid), sowing (paid), irrigation,
 *     pesticide (one late, one missed), urea (information only).
 *   বোরো ধান (রবি) planned for 10-01 on the lease plot, with the boro list.
 *   A weekly reminder to buy pump diesel (Saturdays).
 *
 * Dates are fixed around 13-12-2026 (the SRS examples); amounts in taka.
 * Guarded: does nothing when no business has a land plot, or the business
 * already has crop cycles. Needs CropSeeder and CropTaskTemplateSeeder;
 * runs before HarvestDemoSeeder and LabourDemoSeeder (they look for an open
 * cycle). Postings fall back to "information only" when the business has no
 * chart of accounts.
 */
class CropCycleDemoSeeder extends Seeder
{
    public function run(): void
    {
        $business = $this->business();

        if ($business === null) {
            $this->command?->warn('CropCycleDemoSeeder: no business with a land plot; no demo crop cycles.');

            return;
        }

        if (Operation::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('operation_type', Operation::CROP_CYCLE)->exists()) {
            return;
        }

        $owner = User::query()->find($business->owner_id);
        $membership = Membership::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->where('user_id', $business->owner_id)->first();

        if (! $owner || ! $membership) {
            $this->command?->warn('CropCycleDemoSeeder: the business has no owner membership; skipped.');

            return;
        }

        CurrentBusiness::set($business, $membership);
        Auth::setUser($owner);

        try {
            $this->seed($business, (string) $owner->getKey());
        } finally {
            Auth::forgetUser();
            CurrentBusiness::clear();
        }
    }

    private function seed(Business $business, string $userId): void
    {
        $plots = Asset::withoutGlobalScopes()->where('business_id', $business->getKey())
            ->where('asset_type', 'land')->where('status', Asset::ACTIVE)->orderBy('code')->get();
        $own = $plots->firstWhere('ownership', 'own') ?? $plots->first();
        $borga = $plots->firstWhere('ownership', 'borga') ?? $plots->first();
        $lease = $plots->firstWhere('ownership', 'lease') ?? $plots->last();
        $crops = Crop::query()->pluck('id', 'key');
        $today = OperationSettings::today();

        // 1. Aman rice on the borga plot, now harvesting.
        if (isset($crops['rice'])) {
            $terms = CropCycleService::borgaTerms($borga);
            $aman = $this->cycle($business, $userId, [
                'asset_id' => $borga->getKey(),
                'crop_id' => $crops['rice'],
                'crop_variety_id' => $this->variety($crops['rice'], 'kharif2'),
                'season_key' => 'kharif2',
                'planned_start_on' => '2026-07-20',
                'planned_end_on' => '2026-12-20',
                'area_value' => $borga->area_value,
                'area_unit' => $borga->area_unit,
                'planned_qty' => '30',
                'planned_qty_unit' => 'maund',
                'planned_amount_paisa' => 1800000,
                'party_id' => $terms['party_id'] ?? null,
                'share_pct' => $terms['share_pct'] ?? null,
                'share_applies_to' => $terms['share_applies_to'] ?? null,
            ]);

            if ($aman) {
                $this->work($aman, $userId, [
                    ['seedbed', '2026-07-20', '3', 'decimal', 800, false, [], 'বীজতলায় চারা ফেলা'],
                    ['land_preparation', '2026-08-10', null, null, 2500, true, ['method' => 'tractor'], null],
                    ['transplanting', '2026-08-15', $borga->area_value, $borga->area_unit, 3000, true, [], null],
                    ['fertilizer', '2026-09-01', null, null, 1200, true, [], 'ইউরিয়া ১ম কিস্তি'],
                    ['weeding', '2026-09-10', null, null, 900, false, [], null],
                ]);
                $this->move($aman, 'harvesting', '2026-11-25');
            }
        }

        // 2. Potato on the own plot, with the potato list from its start.
        if (isset($crops['potato'])) {
            $potato = $this->cycle($business, $userId, [
                'asset_id' => $own->getKey(),
                'crop_id' => $crops['potato'],
                'crop_variety_id' => $this->variety($crops['potato'], 'rabi'),
                'season_key' => 'rabi',
                'planned_start_on' => '2026-11-10',
                'planned_end_on' => '2027-02-15',
                'area_value' => $own->area_value,
                'area_unit' => $own->area_unit,
                'planned_qty' => '80',
                'planned_qty_unit' => 'maund',
                'planned_amount_paisa' => 4000000,
            ]);

            if ($potato) {
                $this->applyList($potato, 'potato', 'rabi', '2026-11-10', $today);
                $this->work($potato, $userId, [
                    ['land_preparation', '2026-11-10', null, null, 1500, true, ['method' => 'tiller'], null],
                    ['sowing', '2026-11-10', $own->area_value, $own->area_unit, 2500, true, [], 'বীজ আলু'],
                    ['irrigation', '2026-11-21', '4', 'hour', 600, false, [], null],
                    ['pesticide', '2026-11-26', null, null, 450, false, [], null],
                    ['irrigation', '2026-11-30', '3', 'hour', 450, false, [], null],
                    ['fertilizer', '2026-12-06', null, null, 1100, false, [], null],
                    ['irrigation', '2026-12-10', '4', 'hour', 600, false, [], null],
                    ['pesticide', '2026-12-11', null, null, 450, false, [], null],
                ]);
            }
        }

        // 3. Boro rice planned on the lease plot, with the boro list (future dates).
        if (isset($crops['rice']) && $lease) {
            $boro = $this->cycle($business, $userId, [
                'asset_id' => $lease->getKey(),
                'crop_id' => $crops['rice'],
                'crop_variety_id' => $this->variety($crops['rice'], 'rabi'),
                'season_key' => 'rabi',
                'planned_start_on' => '2027-01-10',
                'planned_end_on' => '2027-05-10',
                'area_value' => $lease->area_value,
                'area_unit' => $lease->area_unit,
            ]);

            if ($boro) {
                $this->applyList($boro, 'rice', 'rabi', $today, $today);
            }
        }

        // 4. A weekly reminder (no cycle).
        $this->reminder($business, $userId, $today);

        ScheduleEngine::markMissed($today, $business->getKey());
    }

    /** A cycle through the service (plot and area checks, code, audit). */
    private function cycle(Business $business, string $userId, array $data): ?Operation
    {
        try {
            return CropCycleService::save($business, $data + ['title' => null, 'attributes' => []], null, $userId);
        } catch (OperationException $e) {
            $this->command?->warn('CropCycleDemoSeeder: cycle skipped: '.$e->text());

            return null;
        }
    }

    /**
     * Field work in date order, each linked to the nearest open planned task
     * of its type (as the form suggests). Paid ones post when the business
     * has its chart of accounts, else they stay information only.
     *
     * @param  list<array{0: string, 1: string, 2: ?string, 3: ?string, 4: int, 5: bool, 6: array<string, mixed>, 7: ?string}>  $rows
     */
    private function work(Operation $cycle, string $userId, array $rows): void
    {
        foreach ($rows as [$type, $on, $qty, $unit, $taka, $paid, $attributes, $notes]) {
            $cycle->refresh();
            $matches = ScheduleEngine::matchesFor($cycle, $type, $on);
            $occurrence = $matches
                ->filter(fn (ScheduleOccurrence $o) => $o->schedule?->activity_type === $type)
                ->sortBy(fn (ScheduleOccurrence $o) => abs(CarbonImmutable::parse($o->due_on)->diffInDays(CarbonImmutable::parse($on), false)))
                ->first();

            $data = [
                'activity_type' => $type,
                'done_on' => $on,
                'asset_id' => $cycle->asset_id,
                'qty' => $qty,
                'unit' => $qty !== null ? $unit : null,
                'cost_paisa' => $taka * 100,
                'attributes' => $attributes,
                'notes' => $notes,
            ];

            foreach ([$paid, false] as $pay) {
                try {
                    ActivityRecorder::record($cycle, $data, $occurrence?->getKey(), ['pay' => $pay], $userId);

                    break;
                } catch (OperationException|PostingException $e) {
                    if (! $pay) {
                        $this->command?->warn("CropCycleDemoSeeder: {$type} on {$on} skipped: ".($e instanceof OperationException ? $e->text() : $e->message()));
                    }
                }
            }
        }
    }

    /** Apply the platform list for a crop and season, from a given day. */
    private function applyList(Operation $cycle, string $cropKey, string $season, string $from, string $today): void
    {
        $template = CropTaskTemplate::query()->visibleTo($cycle->business_id)
            ->whereHas('crop', fn ($q) => $q->where('key', $cropKey))
            ->where('season_key', $season)->orderBy('name')->first();

        if ($template === null) {
            $this->command?->warn("CropCycleDemoSeeder: no {$cropKey} list for {$season}; run CropTaskTemplateSeeder first.");

            return;
        }

        CropCalendar::apply($cycle, $template, null, $from);

        // Dates up to today's horizon (apply made them up to the horizon of $from).
        Schedule::withoutGlobalScope('business')->where('operation_id', $cycle->getKey())->get()
            ->each(fn (Schedule $s) => ScheduleEngine::generate($s, $today));
    }

    private function move(Operation $cycle, string $to, string $on): void
    {
        try {
            Operations::transition($cycle->refresh(), $to, $on);
        } catch (Throwable $e) {
            $this->command?->warn("CropCycleDemoSeeder: move to {$to} skipped: ".$e->getMessage());
        }
    }

    private function reminder(Business $business, string $userId, string $today): void
    {
        $schedule = new Schedule;
        $schedule->forceFill([
            'business_id' => $business->getKey(),
            'schedule_type' => Schedule::REMINDER,
            'title' => 'সেচ পাম্পের ডিজেল কিনুন',
            'rule' => ['freq' => 'weekly', 'interval' => 1, 'by_weekday' => ['sat']],
            'starts_on' => $today,
            'remind_before_days' => 1,
            'amount_paisa' => 150000,
            'attributes' => ['generate_from' => $today],
            'status' => Schedule::ACTIVE,
            'created_by' => $userId,
        ]);
        $schedule->save();
        ScheduleEngine::generate($schedule, $today);
    }

    /** A variety of the crop grown in the season, if the crop list has one. */
    private function variety(string $cropId, string $season): ?string
    {
        return CropVariety::query()->where('crop_id', $cropId)->active()->get()
            ->first(fn (CropVariety $v) => in_array($season, (array) $v->seasons, true))?->getKey();
    }

    /** The demo farm, else the first active business with an active land plot. */
    private function business(): ?Business
    {
        $withLand = fn ($q) => $q->whereIn('id', Asset::withoutGlobalScopes()->where('asset_type', 'land')->where('status', Asset::ACTIVE)->select('business_id'));

        return Business::query()->where('name', FarmDemoSeeder::BUSINESS_NAME)->where($withLand)->first()
            ?? Business::query()->where('status', 'active')->where($withLand)->orderBy('created_at')->first();
    }
}
