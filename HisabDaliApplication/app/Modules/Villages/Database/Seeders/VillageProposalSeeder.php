<?php

namespace App\Modules\Villages\Database\Seeders;

use App\Models\Business;
use App\Models\Union;
use App\Models\Upazila;
use App\Modules\Villages\Models\VillageProposal;
use Illuminate\Database\Seeder;

/**
 * Sample village proposals (M03.07) for the admin queue at /admin/villages:
 * two waiting under সাভার's unions and one already rejected, sent by the
 * owner of the first business. Needs LocationSeeder and a business first
 * (run it after PortalDemoSeeder); does nothing otherwise. Running it again
 * adds nothing (matched by union and name).
 */
class VillageProposalSeeder extends Seeder
{
    public function run(): void
    {
        $business = Business::query()->orderBy('created_at')->first();
        $savar = Upazila::findByDistrictKey('dhaka', 'সাভার');

        if ($business === null || $savar === null) {
            return;
        }

        $unions = Union::query()->where('upazila_id', $savar->id)->get()->keyBy('name_bn');

        // union, kind, Bangla, English, status, reason
        $rows = [
            ['আশুলিয়া', 'village', 'পূর্ব জামগড়া', 'Purba Jamgora', VillageProposal::PENDING, null],
            ['সাভার পৌরসভা', 'mahalla', 'নতুন বাজার', 'Notun Bazar', VillageProposal::PENDING, null],
            ['বিরুলিয়া', 'village', 'বিরুলিয়া গ্রাম', null, VillageProposal::REJECTED, 'বিরুলিয়া নামে গ্রাম তালিকায় আগেই আছে, সেটা বাছুন।'],
        ];

        foreach ($rows as [$unionName, $type, $bn, $en, $status, $note]) {
            $union = $unions[$unionName] ?? null;

            if ($union === null || VillageProposal::query()->where('union_id', $union->id)->where('name_bn', $bn)->exists()) {
                continue;
            }

            $proposal = new VillageProposal(['union_id' => $union->id, 'type' => $type, 'name_bn' => $bn, 'name_en' => $en]);
            $proposal->forceFill([
                'business_id' => $business->id,
                'proposed_by' => $business->owner_id,
                'status' => $status,
                'decision_note' => $note,
                'decided_at' => $status === VillageProposal::PENDING ? null : now(),
            ])->save();
        }
    }
}
