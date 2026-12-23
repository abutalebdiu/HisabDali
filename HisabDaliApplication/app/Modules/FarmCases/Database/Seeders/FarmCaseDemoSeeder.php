<?php

namespace App\Modules\FarmCases\Database\Seeders;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\Crop;
use App\Models\User;
use App\Modules\FarmCases\Models\FarmCase;
use App\Modules\FarmCases\Models\FarmCaseEntry;
use App\Modules\FarmCases\Models\FarmCaseMessage;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Support\Knowledge;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * M27.04 Two sample questions of the demo farm on the own computer, marked
 * "নমুনা", without pictures, medicine or dose: one answered with the sample
 * entry about rice, one that waits. Written as rows, because real questions
 * are taken only when somebody holds the role of the farm expert. Safe to run
 * again. Added by hand (batch 25).
 */
class FarmCaseDemoSeeder extends Seeder
{
    public function run(): void
    {
        $farm = Business::query()->where('name', 'রহিম খামার')->where('status', 'active')->first();
        $expert = User::query()->where('mobile', '+8801711000010')->first();
        $crops = Crop::query()->whereIn('key', ['rice', 'potato'])->pluck('id', 'key');

        if ($farm === null || $expert === null || $crops->count() < 2 || FarmCase::everywhere()->exists()) {
            return;
        }

        BusinessModule::query()->firstOrCreate(['business_id' => $farm->id, 'module' => 'M27'], ['enabled' => true]);

        $answered = $this->ask($farm, 'FQ-000001', (string) $crops['rice'], 'পাতায় চোখের মতো দাগ দেখছি, জমির এক কোণে বেশি। (নমুনা)', 2, ['state' => FarmCase::ANSWERED, 'expert_id' => $expert->id, 'due_at' => null, 'answered_at' => now()->subDay(), 'last_at' => now()->subDay(), 'last_no' => 2]);
        $answer = new FarmCaseMessage;
        $answer->forceFill(['farm_case_id' => $answered->id, 'no' => 2, 'side' => FarmCaseMessage::EXPERT, 'kind' => FarmCaseMessage::ANSWER, 'user_id' => $expert->id, 'created_at' => now()->subDay(),
            'body' => 'নিচের লক্ষণ জমিতে গিয়ে মিলিয়ে দেখুন, মিললে উপজেলা কৃষি অফিসে একটা গাছ নিয়ে যান। (নমুনা উত্তর)'])->save();
        $entry = Knowledge::published('crop', (string) $crops['rice'])->first(fn (KnowledgeEntry $e) => str_ends_with($e->key, '-sample'));

        if ($entry !== null) {
            (new FarmCaseEntry)->forceFill(['farm_case_message_id' => $answer->id, 'entry_key' => $entry->key, 'name' => $entry->name_bn])->save();
        }

        $this->ask($farm, 'FQ-000002', (string) $crops['potato'], 'আলুর পাতার কিনারা কালচে হয়ে যাচ্ছে, গত দুই দিন কুয়াশা ছিল। (নমুনা)', 0, []);
    }

    /** @param array<string, mixed> $more */
    private function ask(Business $farm, string $number, string $cropId, string $question, int $daysAgo, array $more): FarmCase
    {
        $at = now()->subDays($daysAgo);
        $case = new FarmCase;
        $case->forceFill($more + [
            'number' => $number, 'business_id' => $farm->id, 'user_id' => $farm->owner_id, 'crop_id' => $cropId, 'plant_part' => 'leaf', 'began_days' => 3, 'district' => $farm->district, 'upazila' => $farm->upazila,
            'sent_at' => $at, 'due_at' => $at->copy()->addHours(48), 'last_at' => $at, 'last_no' => 1, 'form_key' => (string) Str::uuid(),
        ])->save();
        (new FarmCaseMessage)->forceFill(['farm_case_id' => $case->id, 'no' => 1, 'side' => FarmCaseMessage::FARMER, 'kind' => FarmCaseMessage::QUESTION, 'body' => $question, 'user_id' => $farm->owner_id, 'created_at' => $at])->save();

        return $case;
    }
}
