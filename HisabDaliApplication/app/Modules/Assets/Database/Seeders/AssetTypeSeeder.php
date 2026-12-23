<?php

namespace App\Modules\Assets\Database\Seeders;

use App\Models\EntityType;
use App\Models\FieldDefinition;
use App\Modules\Assets\Support\AssetTypes;
use App\Support\Fields\FieldsVersion;
use Illuminate\Database\Seeder;

/**
 * M33.01 The asset types of the batch 3 contract that EntityTypeSeeder
 * does not seed (vehicle, building, animal_group, equipment, other; module
 * M33, always on), a few fields for vehicles, and the allowed ownerships of
 * each type in entity_types.rules.ownerships (BR-M33.01-02):
 *   land own/lease/borga, pond own/lease, others own/hired.
 *
 * Runs after EntityTypeSeeder. Running it again changes nothing already
 * there: a type's existing "ownerships" rule (an admin's edit) is kept.
 * Added by hand.
 */
class AssetTypeSeeder extends Seeder
{
    private int $added = 0;

    public function run(): void
    {
        $archive = ['statuses' => ['active', 'archived'], 'transitions' => [['active', 'archived'], ['archived', 'active']]];
        $sort = (int) EntityType::query()->whereNull('business_id')->where('entity', 'asset')->max('sort');

        foreach ([
            ['vehicle', 'গাড়ি', 'Vehicle'],
            ['building', 'ঘর', 'Building'],
            ['animal_group', 'পশুর দল', 'Animal group'],
            ['equipment', 'সরঞ্জাম', 'Equipment'],
            ['other', 'অন্যান্য সম্পদ', 'Other asset'],
            // Batch 25 (M30.02): one animal with a tag or name of its own.
            ['animal', 'পশু', 'Animal'],
        ] as [$key, $bn, $en]) {
            $module = $key === 'animal' ? 'M30' : 'M33';
            $exists = EntityType::query()->whereNull('business_id')->where('entity', 'asset')->where('type_key', $key)->exists();
            if ($exists) {
                continue;
            }
            $sort += 10;
            (new EntityType)->forceFill([
                'entity' => 'asset',
                'type_key' => $key,
                'name_bn' => $bn,
                'name_en' => $en,
                'module_key' => $module,
                'rules' => $archive,
                'sort' => $sort,
            ])->save();
            $this->added++;
        }

        $ownerships = [
            'land' => ['own', 'lease', 'borga'],
            'pond' => ['own', 'lease'],
        ];
        foreach (EntityType::query()->whereNull('business_id')->where('entity', 'asset')->get() as $type) {
            $rules = (array) ($type->rules ?? []);
            if (! empty($rules['ownerships'])) {
                continue;
            }
            $rules['ownerships'] = $ownerships[$type->type_key] ?? ['own', 'hired'];
            $type->forceFill(['rules' => $rules])->save();
            $this->added++;
        }

        $other = ['key' => 'other', 'label_bn' => 'অন্যান্য', 'label_en' => 'Other'];
        $this->field('vehicle', 'vehicle_kind', 'গাড়ির ধরন', 'Vehicle type', 'select', ['options' => [
            ['key' => 'van', 'label_bn' => 'ভ্যান', 'label_en' => 'Van'],
            ['key' => 'pickup', 'label_bn' => 'পিকআপ', 'label_en' => 'Pickup'],
            ['key' => 'truck', 'label_bn' => 'ট্রাক', 'label_en' => 'Truck'],
            ['key' => 'motorcycle', 'label_bn' => 'মোটরসাইকেল', 'label_en' => 'Motorcycle'],
            ['key' => 'boat', 'label_bn' => 'নৌকা', 'label_en' => 'Boat'],
            $other,
        ]], 10);
        // Batch 21 (M37.01): the kinds of a transport business; every value that was there stays.
        $this->moreOptions('vehicle', 'vehicle_kind', [
            ['key' => 'cng', 'label_bn' => 'সিএনজি', 'label_en' => 'CNG'],
            ['key' => 'auto', 'label_bn' => 'অটোরিকশা', 'label_en' => 'Auto rickshaw'],
            ['key' => 'easybike', 'label_bn' => 'ইজিবাইক', 'label_en' => 'Easy bike'],
            ['key' => 'car', 'label_bn' => 'কার', 'label_en' => 'Car'],
            ['key' => 'micro', 'label_bn' => 'মাইক্রোবাস', 'label_en' => 'Microbus'],
            ['key' => 'bus', 'label_bn' => 'বাস', 'label_en' => 'Bus'],
        ]);
        $this->field('vehicle', 'reg_no', 'নিবন্ধন নম্বর', 'Registration no.', 'text', ['max_length' => 30], 20);

        AssetTypes::flush();

        if ($this->added > 0) {
            FieldsVersion::bump();
        }
    }

    /** Adds options a list does not have yet, before "other"; what an admin changed stays. */
    private function moreOptions(string $type, string $key, array $options): void
    {
        $field = FieldDefinition::query()->whereNull('business_id')->where('entity', 'asset')->where('type_key', $type)->where('field_key', $key)->first();
        $rules = (array) ($field?->rules ?? []);
        $have = (array) ($rules['options'] ?? []);
        $new = array_values(array_filter($options, fn (array $o) => ! in_array($o['key'], array_column($have, 'key'), true)));

        if ($field === null || $new === []) {
            return;
        }

        $last = array_filter($have, fn (array $o) => $o['key'] === 'other');
        $rules['options'] = array_values([...array_filter($have, fn (array $o) => $o['key'] !== 'other'), ...$new, ...$last]);
        $field->forceFill(['rules' => $rules])->save();
        $this->added++;
    }

    private function field(string $type, string $key, string $bn, string $en, string $dataType, array $rules, int $sort): void
    {
        $exists = FieldDefinition::query()->whereNull('business_id')
            ->where('entity', 'asset')->where('type_key', $type)->where('field_key', $key)->exists();

        if ($exists) {
            return;
        }

        (new FieldDefinition)->forceFill([
            'entity' => 'asset',
            'type_key' => $type,
            'field_key' => $key,
            'label_bn' => $bn,
            'label_en' => $en,
            'data_type' => $dataType,
            'rules' => $rules,
            'business_types' => [],
            'module_key' => 'M33',
            'sort' => $sort,
            'version' => 1,
        ])->save();

        $this->added++;
    }
}
