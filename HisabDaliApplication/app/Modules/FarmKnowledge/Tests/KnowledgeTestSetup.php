<?php

namespace App\Modules\FarmKnowledge\Tests;

use App\Models\Crop;
use App\Models\User;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Support\Entries;
use Database\Seeders\UnitSeeder;

/** M27.03 Entries for the tests. Names, ingredients and doses are invented. Added by hand (batch 25). */
trait KnowledgeTestSetup
{
    protected ?User $writer = null;

    protected ?User $checker = null;

    /** Every test puts its own crops there: another class may have used the database first. */
    protected function seedCrops(): void
    {
        $this->seed([UnitSeeder::class, CropSeeder::class]);
    }

    protected function crop(string $key = 'rice'): Crop
    {
        return Crop::query()->where('key', $key)->firstOrFail();
    }

    /** @return array<string, mixed> */
    protected function entryData(array $with = []): array
    {
        return array_replace([
            'subject' => 'crop', 'kind' => 'disease', 'crop_ids' => [$this->crop()->getKey()], 'name_bn' => 'পরীক্ষার দাগ রোগ', 'name_en' => 'Test spot', 'local_names' => 'চোখ দাগ, ছিটা রোগ',
            'signs' => ['leaf' => 'পাতায় বাদামি দাগ', 'root' => 'শিকড় কালো'], 'looks_like' => 'সারের অভাব', 'months' => [2, 3], 'weather' => 'কুয়াশার দিনে',
            'first_steps' => 'আক্রান্ত পাতা তুলে ফেলুন।', 'prevention' => 'সুস্থ বীজ নিন।', 'see_somebody' => 'অর্ধেক জমিতে ছড়ালে', 'change_note' => null,
            'sources' => [['org' => 'পরীক্ষা প্রতিষ্ঠান', 'title' => 'পরীক্ষার বই', 'year' => 2024, 'url' => null]],
        ], $with);
    }

    /** @return array<string, mixed> */
    protected function dose(array $with = []): array
    {
        return array_replace([
            'is_medicine' => true, 'ingredient' => 'Testazole', 'group_name' => 'পরীক্ষা গ্রুপ', 'dose_from' => '2', 'dose_to' => null, 'dose_unit' => 'ml', 'dose_per' => 'litre_water',
            'water_litre' => '2', 'water_per' => 'decimal', 'times_max' => 2, 'gap_days' => 10, 'wait_harvest' => 21, 'wait_milk' => null, 'wait_meat' => null, 'wait_eggs' => null,
            'safety' => 'মুখ ও হাত ঢেকে নিন।', 'registered' => true,
        ], $with);
    }

    protected function draftEntry(array $with = [], ?array $treatments = null): KnowledgeEntry
    {
        $this->writer ??= User::factory()->create();

        return Entries::create($this->entryData($with), $treatments ?? [$this->dose()], $this->writer);
    }

    protected function publishedEntry(array $with = [], ?array $treatments = null): KnowledgeEntry
    {
        $this->checker ??= User::factory()->create();

        return Entries::publish(Entries::send($this->draftEntry($with, $treatments), $this->writer), 'ড. পরীক্ষক', 'কৃষি কর্মকর্তা, পরীক্ষা অফিস', $this->checker);
    }
}
