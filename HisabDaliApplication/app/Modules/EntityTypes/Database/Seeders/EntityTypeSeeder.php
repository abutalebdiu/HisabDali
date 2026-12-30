<?php

namespace App\Modules\EntityTypes\Database\Seeders;

use App\Models\EntityType;
use App\Models\FieldDefinition;
use App\Support\Fields\FieldsVersion;
use Illuminate\Database\Seeder;

/**
 * M31.06 The platform's entity types and field definitions from SRS Part 1
 * §5.5 (asset, operation, schedule, document, activity, voucher, item and
 * business types; the field definition table), plus a few everyday extras:
 * a pump's size on a machine, the agreed irrigation hours of a crop cycle
 * and a fish pond with its water area in শতাংশ.
 *
 * SRS module names (agri.farm, core.ledger and so on) are stored as plan
 * module codes (M05, M13). Sensitive values are left out on purpose: no
 * mobile number, national ID (not even its last digits) or bank number, so
 * the SRS row business/farm memo_phone is not seeded (BR-M31.06-07).
 *
 * Running it again changes nothing already there (matched by entity, type
 * and key), so an admin's later edits stay. The fields version goes up only
 * when a row was added. Needs UnitSeeder and PlatformModuleSeeder first.
 */
class EntityTypeSeeder extends Seeder
{
    /** SRS module names → plan module codes. */
    private const MODULES = [
        'agri.farm' => 'M05', 'agri.crop_cycle' => 'M06', 'agri.labor' => 'M07', 'agri.harvest' => 'M08',
        'core.inventory' => 'M09', 'core.party' => 'M10', 'core.purchase' => 'M11', 'core.sales' => 'M12',
        'core.ledger' => 'M13', 'core.master' => 'M04', 'core.business' => 'M02', 'core.asset' => 'M33',
        'core.document' => 'M34', 'core.operation' => 'M41', 'agri.fish' => 'M30', 'transport.vehicle' => 'M37', 'transport.collection' => 'M38', 'transport.rental' => 'M39', 'transport.trip' => 'M39', 'agri.livestock' => 'M30', 'agri.rice_mill' => 'M61', 'commerce.tailoring' => 'M62', 'commerce.phone_shop' => 'M63', 'commerce.hardware' => 'M64', 'commerce.mfs_agent' => 'M65', 'commerce.book_shop' => 'M66', 'commerce.bakery' => 'M67', 'service.events' => 'M68', 'service.hotel' => 'M69', 'commerce.factory' => 'M70', 'commerce.furniture' => 'M71', 'commerce.brick' => 'M72', 'education.school' => 'M73', 'education.coaching' => 'M74', 'education.tutor' => 'M75', 'health.chamber' => 'M76', 'health.diagnostic' => 'M77', 'health.vet' => 'M78', 'service.restaurant' => 'M82', 'commerce.pharmacy' => 'M83', 'service.garage' => 'M84', 'agri.fishery' => 'M85', 'commerce.service' => 'M81', 'service.salon' => 'M42', 'service.laundry' => 'M43', 'service.travel' => 'M44', 'service.contractor' => 'M45', 'service.press' => 'M46', 'service.freelance' => 'M47', 'community.mosque' => 'M48', 'community.association' => 'M49', 'community.building' => 'M50', 'community.club' => 'M51', 'home.personal' => 'M52', 'home.family' => 'M53', 'home.mess' => 'M54', 'home.rent' => 'M55', 'home.assistant' => 'M56',
    ];

    private int $added = 0;

    public function run(): void
    {
        foreach ($this->types() as $sort => [$entity, $key, $bn, $en, $module, $rules]) {
            $this->type($entity, $key, $bn, $en, $module, $rules, ($sort + 1) * 10);
        }

        foreach ($this->fields() as $row) {
            $this->field(...$row);
        }

        if ($this->added > 0) {
            FieldsVersion::bump();
        }
    }

    private function type(string $entity, string $key, string $bn, string $en, string $module, array $rules, int $sort): void
    {
        $type = EntityType::query()->whereNull('business_id')->where('entity', $entity)->where('type_key', $key)->first();

        if ($type) {
            return;
        }

        (new EntityType)->forceFill([
            'entity' => $entity,
            'type_key' => $key,
            'name_bn' => $bn,
            'name_en' => $en,
            'module_key' => self::MODULES[$module] ?? $module,
            'rules' => $rules,
            'sort' => $sort,
        ])->save();

        $this->added++;
    }

    /**
     * @param  array<string, mixed>  $rules
     * @param  list<string>  $businessTypes  empty = every business type
     */
    private function field(string $entity, string $type, string $key, string $bn, string $en, string $dataType, array $rules, string $module, int $sort, array $businessTypes = [], ?string $helpBn = null, ?string $helpEn = null): void
    {
        $exists = FieldDefinition::query()->whereNull('business_id')
            ->where('entity', $entity)->where('type_key', $type)->where('field_key', $key)->exists();

        if ($exists) {
            return;
        }

        (new FieldDefinition)->forceFill([
            'entity' => $entity,
            'type_key' => $type,
            'field_key' => $key,
            'label_bn' => $bn,
            'label_en' => $en,
            'help_bn' => $helpBn,
            'help_en' => $helpEn,
            'data_type' => $dataType,
            'rules' => $rules,
            'business_types' => $businessTypes,
            'module_key' => self::MODULES[$module] ?? $module,
            'sort' => $sort,
            'version' => 1,
        ])->save();

        $this->added++;
    }

    /** "key বাংলা|English" pairs → option rows. @return list<array{key: string, label_bn: string, label_en: string}> */
    private static function options(array $pairs): array
    {
        $rows = [];

        foreach ($pairs as $key => [$bn, $en]) {
            $rows[] = ['key' => (string) $key, 'label_bn' => $bn, 'label_en' => $en];
        }

        return $rows;
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: array}> */
    private function types(): array
    {
        $archive = ['statuses' => ['active', 'archived'], 'transitions' => [['active', 'archived'], ['archived', 'active']]];
        $loan = ['statuses' => ['active', 'settled'], 'transitions' => [['active', 'settled'], ['settled', 'active']], 'system_only' => true];
        $schedule = ['statuses' => ['active', 'paused', 'completed', 'cancelled'], 'transitions' => [['active', 'paused'], ['paused', 'active'], ['active', 'completed'], ['active', 'cancelled']]];
        $activity = fn (bool $plannable, ?string $qty) => ['statuses' => ['done', 'cancelled'], 'transitions' => [['done', 'cancelled']], 'plannable' => $plannable, 'qty_dimension' => $qty];
        $voucher = fn (string $prefix, array $lines) => ['prefix' => $prefix, 'line_kinds' => $lines];

        return [
            // Assets (M33.01)
            ['asset', 'land', 'জমি', 'Land plot', 'agri.farm', $archive],
            ['asset', 'machine', 'যন্ত্র', 'Machine', 'agri.labor', $archive],
            ['asset', 'store', 'গুদাম ঘর', 'Store building', 'core.inventory', $archive],
            ['asset', 'pond', 'পুকুর', 'Fish pond', 'agri.fish', $archive],

            // Operations (M41.01)
            ['operation', 'crop_cycle', 'ফসলের চক্র', 'Crop cycle', 'agri.crop_cycle', [
                'statuses' => ['planned', 'active', 'harvesting', 'completed', 'abandoned'],
                'transitions' => [['planned', 'active'], ['active', 'harvesting'], ['harvesting', 'completed'], ['planned', 'abandoned'], ['active', 'abandoned'], ['harvesting', 'abandoned'], ['completed', 'active']],
                'reopen_role' => 'owner',
            ]],
            // Batch 23 (M81.11): a job from a booking of a service; planned again when the same provider is picked once more.
            ['operation', 'job_card', 'কাজের কার্ড (job card)', 'Job card', 'commerce.service', [
                'statuses' => ['planned', 'active', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'completed'], ['planned', 'cancelled'], ['active', 'cancelled'], ['cancelled', 'planned']],
                'system_only' => true,
            ]],
            // Batch 24 (M39): a vehicle rented out (returned: it is back, the bill is still to be made), and a trip of a truck or bus.
            ['operation', 'rental_booking', 'গাড়ি ভাড়ার বুকিং', 'Rental booking', 'transport.rental', [
                'statuses' => ['planned', 'active', 'returned', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'returned'], ['returned', 'completed'], ['planned', 'cancelled'], ['active', 'planned'], ['returned', 'active'], ['completed', 'returned']],
                'system_only' => true,
            ]],
            ['operation', 'trip', 'ট্রিপ', 'Trip', 'transport.trip', [
                'statuses' => ['planned', 'active', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'completed'], ['planned', 'cancelled'], ['active', 'cancelled'], ['completed', 'active']],
                'system_only' => true,
            ]],
            // Batch 25 (M30.02): a flock or herd kept and sold together, and one round of fish in a pond, from putting in to the last catch.
            ['operation', 'flock', 'মুরগি বা পশুর ব্যাচ', 'Flock or batch', 'agri.livestock', [
                'statuses' => ['active', 'completed', 'cancelled'],
                'transitions' => [['active', 'completed'], ['active', 'cancelled'], ['completed', 'active']],
                'system_only' => true,
            ]],
            ['operation', 'fish_cycle', 'মাছ চাষের চক্র', 'Fish cycle', 'agri.livestock', [
                'statuses' => ['active', 'completed', 'cancelled'],
                'transitions' => [['active', 'completed'], ['active', 'cancelled'], ['completed', 'active']],
                'system_only' => true,
            ]],
            // Batch 47 (M85.05): one round of breeding in a hatchery: active (from the injection or the pairing), completed (all spawn and fry sold, moved or gone), cancelled (nothing was written).
            ['operation', 'hatch_run', 'হ্যাচারির ব্যাচ', 'Round of a hatchery', 'agri.fishery', [
                'statuses' => ['planned', 'active', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'completed'], ['completed', 'active'], ['planned', 'cancelled'], ['active', 'cancelled'], ['cancelled', 'planned'], ['cancelled', 'active']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 47 (M84.02): a vehicle in a garage: planned (taken in, being looked at, waiting for the customer's yes), active (being worked on), ready, delivered, cancelled.
            ['operation', 'garage_job', 'গ্যারেজের জব কার্ড', 'Job card of a garage', 'service.garage', [
                'statuses' => ['planned', 'active', 'ready', 'delivered', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'ready'], ['planned', 'ready'], ['ready', 'active'], ['ready', 'planned'], ['ready', 'delivered'], ['delivered', 'ready'], ['planned', 'cancelled'], ['active', 'cancelled'], ['ready', 'cancelled'], ['cancelled', 'planned'], ['cancelled', 'active'], ['cancelled', 'ready']],
                'final' => ['delivered', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 26 (M42.02): a visit to a salon, booked before or walked in: planned (booked), waiting (came), active (in the chair).
            ['operation', 'appointment', 'সেলুনের অ্যাপয়েন্টমেন্ট', 'Salon appointment', 'service.salon', [
                'statuses' => ['planned', 'waiting', 'active', 'completed', 'no_show', 'cancelled'],
                'transitions' => [['planned', 'waiting'], ['planned', 'active'], ['waiting', 'active'], ['active', 'completed'], ['planned', 'no_show'], ['planned', 'cancelled'], ['waiting', 'cancelled'], ['active', 'waiting'], ['no_show', 'waiting'], ['waiting', 'planned'], ['completed', 'active']],
                'final' => ['completed', 'no_show', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 27 (M43.01, M43.03): clothes in a laundry: planned (taken in), active (being worked on), ready, delivered.
            ['operation', 'laundry_order', 'লন্ড্রির অর্ডার', 'Laundry order', 'service.laundry', [
                'statuses' => ['planned', 'active', 'ready', 'delivered', 'cancelled'],
                'transitions' => [['planned', 'active'], ['planned', 'ready'], ['active', 'ready'], ['ready', 'delivered'], ['active', 'planned'], ['ready', 'active'], ['delivered', 'ready'], ['planned', 'cancelled'], ['active', 'cancelled'], ['ready', 'cancelled']],
                'final' => ['delivered', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 27 (M44.01): a group with a day of departure and seats: planned (being made), active (bookings open), travelling, completed.
            ['operation', 'travel_group', 'ট্রাভেল প্যাকেজের গ্রুপ', 'Travel group', 'service.travel', [
                'statuses' => ['planned', 'active', 'travelling', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'travelling'], ['travelling', 'completed'], ['travelling', 'active'], ['completed', 'travelling'], ['planned', 'cancelled'], ['active', 'cancelled']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 27 (M44.03): a booking in a group: waiting (no seat yet), active (seats held), completed (travelled).
            ['operation', 'travel_booking', 'ট্রাভেল বুকিং', 'Travel booking', 'service.travel', [
                'statuses' => ['waiting', 'active', 'completed', 'cancelled'],
                'transitions' => [['waiting', 'active'], ['active', 'waiting'], ['active', 'completed'], ['completed', 'active'], ['waiting', 'cancelled'], ['active', 'cancelled']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 28 (M45.01): a project of a contractor: planned (tender or agreed), active, paused, completed (handed over), closed (defects over, retention back).
            ['operation', 'contract_project', 'ঠিকাদারি প্রকল্প', 'Contract project', 'service.contractor', [
                'statuses' => ['planned', 'active', 'paused', 'completed', 'closed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'paused'], ['paused', 'active'], ['active', 'completed'], ['completed', 'active'], ['completed', 'closed'], ['closed', 'completed'], ['planned', 'cancelled'], ['active', 'cancelled'], ['paused', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['closed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 28 (M46.01): a job of a printing press: planned (order taken), active (being worked on), ready, delivered. The steps of the work are M46.03.
            ['operation', 'press_job', 'ছাপার কাজ', 'Printing job', 'service.press', [
                'statuses' => ['planned', 'active', 'ready', 'delivered', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['planned', 'ready'], ['active', 'ready'], ['ready', 'active'], ['ready', 'delivered'], ['delivered', 'ready'], ['planned', 'cancelled'], ['active', 'cancelled'], ['ready', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['delivered', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 37 (M61.01): paddy dried or milled, written when it is done; taken back = cancelled.
            ['operation', 'mill_run', 'ধান শুকানো ও ভাঙানো', 'Drying and milling', 'agri.rice_mill', [
                'statuses' => ['planned', 'active', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'completed'], ['planned', 'completed'], ['planned', 'cancelled'], ['active', 'cancelled'], ['completed', 'cancelled']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 37 (M62.02, M62.03): an order of a tailor: planned (order taken), active (cutting, sewing, trial), ready, delivered.
            ['operation', 'tailor_order', 'দর্জির অর্ডার', 'Tailoring order', 'commerce.tailoring', [
                'statuses' => ['planned', 'active', 'ready', 'delivered', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['planned', 'ready'], ['active', 'ready'], ['ready', 'active'], ['ready', 'delivered'], ['delivered', 'ready'], ['planned', 'cancelled'], ['active', 'cancelled'], ['ready', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['delivered', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 38 (M63.03): a thing taken in for repair: planned (taken in, being looked at), active (being repaired), ready (repaired, or to go back as it is), delivered, cancelled.
            ['operation', 'repair_ticket', 'মেরামতের টিকিট', 'Repair ticket', 'commerce.phone_shop', [
                'statuses' => ['planned', 'active', 'ready', 'delivered', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['planned', 'ready'], ['ready', 'planned'], ['active', 'ready'], ['ready', 'active'], ['ready', 'delivered'], ['delivered', 'ready'], ['planned', 'cancelled'], ['active', 'cancelled'], ['ready', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['delivered', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 40 (M68.01): an event booked: planned (the date is held), active (booked for sure), completed (it took place), cancelled.
            ['operation', 'event_booking', 'অনুষ্ঠানের বুকিং', 'Booking of an event', 'service.events', [
                'statuses' => ['planned', 'active', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'completed'], ['completed', 'active'], ['planned', 'cancelled'], ['active', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 41 (M68.05): things of a decorator lent for rent: planned (promised), active (given out), completed (all back or settled), cancelled.
            ['operation', 'gear_hire', 'জিনিস ভাড়ায় দেওয়া', 'Things lent for rent', 'service.events', [
                'statuses' => ['planned', 'active', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'completed'], ['completed', 'active'], ['planned', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 41 (M69.02): a booking and stay in a hotel: planned (booked), active (checked in), completed (checked out), cancelled (called off or did not come).
            ['operation', 'hotel_stay', 'হোটেলের বুকিং', 'Booking of a hotel', 'service.hotel', [
                'statuses' => ['planned', 'active', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'completed'], ['completed', 'active'], ['planned', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 41 (M70.02): a production order: planned, active (something was made), completed, cancelled (nothing was made).
            ['operation', 'factory_order', 'উৎপাদন অর্ডার', 'Production order', 'commerce.factory', [
                'statuses' => ['planned', 'active', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['planned', 'completed'], ['active', 'completed'], ['completed', 'active'], ['completed', 'planned'], ['planned', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 42 (M71.01): furniture for a customer: planned (quoted or ordered), active (being made or ready), completed (delivered), cancelled.
            ['operation', 'furniture_order', 'ফার্নিচারের অর্ডার', 'Order for furniture', 'commerce.furniture', [
                'statuses' => ['planned', 'active', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'completed'], ['completed', 'active'], ['planned', 'cancelled'], ['active', 'cancelled'], ['cancelled', 'planned'], ['cancelled', 'active']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 42 (M72.01): a season of a brick kiln: planned (money given ahead before it starts), active, completed (closed), cancelled (nothing was written).
            ['operation', 'brick_season', 'ভাটার মৌসুম', 'Season of a brick kiln', 'commerce.brick', [
                'statuses' => ['planned', 'active', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'completed'], ['completed', 'active'], ['planned', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 43 (M74.01): a batch of a coaching centre: planned (students are taken), active, completed, cancelled (nobody came).
            ['operation', 'coaching_batch', 'কোচিংয়ের ব্যাচ', 'Batch of a coaching centre', 'education.coaching', [
                'statuses' => ['planned', 'active', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'completed'], ['completed', 'active'], ['planned', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 44 (M75.01): what a private tutor teaches at one place; as a batch.
            ['operation', 'tuition', 'প্রাইভেট পড়ানো', 'Private lessons', 'education.tutor', [
                'statuses' => ['planned', 'active', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'completed'], ['completed', 'active'], ['planned', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 45 (M76.04): one of several chambers of a doctor; as a batch.
            ['operation', 'chamber_place', 'চেম্বার', 'Chamber', 'health.chamber', [
                'statuses' => ['planned', 'active', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'completed'], ['completed', 'active'], ['planned', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 29 (M47.01): a project of a freelancer or an IT agency: planned (being agreed), active, paused, completed (handed over), cancelled.
            ['operation', 'freelance_project', 'ফ্রিল্যান্স প্রকল্প', 'Freelance project', 'service.freelance', [
                'statuses' => ['planned', 'active', 'paused', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'paused'], ['paused', 'active'], ['active', 'completed'], ['paused', 'completed'], ['completed', 'active'], ['planned', 'cancelled'], ['active', 'cancelled'], ['paused', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 30 (M48.04): building or repair of a mosque.
            ['operation', 'mosque_project', 'নির্মাণ বা সংস্কার', 'Building or repair', 'community.mosque', [
                'statuses' => ['planned', 'active', 'paused', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'paused'], ['paused', 'active'], ['active', 'completed'], ['paused', 'completed'], ['completed', 'active'], ['planned', 'cancelled'], ['active', 'cancelled'], ['paused', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 31 (M50.04, M51.03).
            ['operation', 'building_work', 'ভবনের বড় মেরামত', 'Big repair of a building', 'community.building', [
                'statuses' => ['planned', 'active', 'paused', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'paused'], ['paused', 'active'], ['active', 'completed'], ['paused', 'completed'], ['completed', 'active'], ['planned', 'cancelled'], ['active', 'cancelled'], ['paused', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            ['operation', 'club_program', 'প্রকল্প বা অনুষ্ঠান', 'Project or event', 'community.club', [
                'statuses' => ['planned', 'active', 'paused', 'completed', 'cancelled'],
                'transitions' => [['planned', 'active'], ['active', 'planned'], ['active', 'paused'], ['paused', 'active'], ['active', 'completed'], ['paused', 'completed'], ['completed', 'active'], ['planned', 'cancelled'], ['active', 'cancelled'], ['paused', 'cancelled'], ['cancelled', 'planned']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            // Batch 32 (M52.03): a DPS, FDR, savings certificate or a goal somebody saves for.
            ['operation', 'home_saving', 'সঞ্চয় বা লক্ষ্য', 'Savings or a goal', 'home.personal', [
                'statuses' => ['active', 'completed', 'cancelled'],
                'transitions' => [['active', 'completed'], ['completed', 'active'], ['active', 'cancelled'], ['cancelled', 'active']],
                'final' => ['completed', 'cancelled'],
                'system_only' => true,
            ]],
            ['operation', 'borrowing', 'নেওয়া ঋণ', 'Loan taken', 'core.ledger', $loan + ['prefix' => 'LN']],
            ['operation', 'dadan_taken', 'নেওয়া দাদন', 'Dadan taken', 'core.ledger', $loan + ['prefix' => 'DN']],
            ['operation', 'lending', 'দেওয়া ঋণ বা দাদন', 'Loan or dadan given', 'core.ledger', $loan + ['prefix' => 'LD']],

            // Schedules (M41.03)
            ['schedule', 'crop_task', 'ফসলের কাজ', 'Crop task', 'agri.crop_cycle', $schedule],
            ['schedule', 'reminder', 'রিমাইন্ডার', 'Reminder', 'core.operation', $schedule],
            ['schedule', 'lease_due', 'লিজের টাকা', 'Lease payment due', 'agri.farm', $schedule],
            ['schedule', 'loan_due', 'ঋণের কিস্তি', 'Loan instalment due', 'core.ledger', $schedule],
            // Batch 21: M13.10, M33.03, M38.01.
            ['schedule', 'instalment_due', 'কেনার কিস্তি', 'Purchase instalment due', 'core.ledger', $schedule],
            ['schedule', 'asset_service', 'সম্পদের সার্ভিস', 'Service of an asset', 'core.asset', $schedule],
            ['schedule', 'animal_care', 'পশু ও মাছের টিকা ও যত্ন', 'Vaccine and care of animals', 'agri.livestock', $schedule],
            // Batch 35 (M57.03).
            ['schedule', 'care_task', 'টিকা ও ওষুধের তালিকার দিন', 'Day of a vaccine or medicine plan', 'agri.livestock', $schedule],
            ['schedule', 'dairy_breeding', 'গাভীর প্রজনন ও বাচ্চার দিন', 'Breeding and calving days of cows', 'agri.livestock', $schedule],
            // Batch 43 (M74.01): lessons of a batch, worked out and never stored.
            ['schedule', 'class_time', 'কোচিংয়ের ক্লাসের সময়', 'Lesson times of a coaching centre', 'education.coaching', $schedule],
            // Batch 44 (M76.01): the hours of a doctor's chamber, worked out and never stored.
            ['schedule', 'chamber_time', 'চেম্বারের সময়', 'Hours of a chamber', 'health.chamber', $schedule],
            // Batch 45 (M78.03): the next day of a vaccine at a vet clinic.
            ['schedule', 'vet_vaccine', 'পশুর টিকার দিন', 'Vaccine day of an animal', 'health.vet', $schedule],
            ['schedule', 'garage_service', 'গাড়ির পরের সার্ভিস', 'Next service of a vehicle', 'service.garage', $schedule], // batch 47 (M84.05)
            ['schedule', 'daily_target', 'চালকের দৈনিক জমা', 'Daily deposit of a driver', 'transport.collection', $schedule],
            // Batch 27 (M44.03).
            // Batch 30 (M48.02, M49.02): regular dues.
            ['schedule', 'subscription', 'মাসিক চাঁদা', 'Regular subscription', 'community.mosque', $schedule],
            ['schedule', 'saving', 'সদস্যের সঞ্চয়', 'Savings of a member', 'community.association', $schedule],
            ['schedule', 'member_loan', 'সদস্যের ঋণের কিস্তি', 'Instalments of a member\'s loan', 'community.association', $schedule],
            // Batch 31 (M50.02, M50.04): what a flat pays.
            ['schedule', 'flat_charge', 'ফ্ল্যাটের সার্ভিস চার্জ', 'Service charge of a flat', 'community.building', $schedule],
            ['schedule', 'flat_reserve', 'রিজার্ভ ফান্ডের চাঁদা', 'Reserve fund of a flat', 'community.building', $schedule],
            ['schedule', 'flat_extra', 'ফ্ল্যাটের বাড়তি পাওনা', 'Extra due of a flat', 'community.building', $schedule],
            // Batch 32 (M52.03): the day to pay in, and the day a DPS, FDR or certificate ends.
            ['schedule', 'home_saving_pay', 'সঞ্চয়ের কিস্তি', 'Instalment of savings', 'home.personal', $schedule],
            ['schedule', 'home_saving_end', 'সঞ্চয়ের মেয়াদ শেষ', 'End of savings', 'home.personal', $schedule],
            // Batch 34 (M56.03): regular work of the to-do list.
            ['schedule', 'my_task', 'নিয়মিত কাজ', 'Regular work', 'home.assistant', $schedule],
            ['schedule', 'travel_due', 'যাত্রার কিস্তি', 'Instalment for a journey', 'service.travel', $schedule],
            // Batch 40 (M68.01): the day of a booked event.
            ['schedule', 'event_day', 'অনুষ্ঠানের দিন', 'Day of an event', 'service.events', $schedule],

            // Documents (M34); none is sensitive in R1
            ['document', 'land_deed', 'দলিল', 'Land deed', 'core.document', $archive],
            ['document', 'khatian', 'খতিয়ান', 'Record of rights', 'core.document', $archive],
            ['document', 'porcha', 'পর্চা', 'Porcha', 'core.document', $archive],
            ['document', 'mutation', 'নামজারি', 'Mutation', 'core.document', $archive],
            ['document', 'land_tax_receipt', 'খাজনার রসিদ (দাখিলা)', 'Land tax receipt', 'core.document', $archive],
            ['document', 'lease_agreement', 'লিজ চুক্তি', 'Lease agreement', 'core.document', $archive],
            ['document', 'borga_agreement', 'বর্গা চুক্তি', 'Sharecropping agreement', 'core.document', $archive],
            ['document', 'trade_license', 'ট্রেড লাইসেন্স', 'Trade licence', 'core.document', $archive],
            ['document', 'other', 'অন্যান্য', 'Other', 'core.document', $archive],

            // Activities (M41.02)
            ['activity', 'land_preparation', 'জমি তৈরি (চাষ, মই)', 'Land preparation', 'agri.crop_cycle', $activity(true, null)],
            ['activity', 'seedbed', 'বীজতলা', 'Seedbed', 'agri.crop_cycle', $activity(true, 'area')],
            ['activity', 'sowing', 'বপন', 'Sowing', 'agri.crop_cycle', $activity(true, 'area')],
            ['activity', 'transplanting', 'রোপণ', 'Transplanting', 'agri.crop_cycle', $activity(true, 'area')],
            ['activity', 'irrigation', 'সেচ', 'Irrigation', 'agri.crop_cycle', $activity(true, 'time')],
            ['activity', 'fertilizer', 'সার দেওয়া', 'Fertilizer application', 'agri.crop_cycle', $activity(true, null)],
            ['activity', 'pesticide', 'বালাইনাশক দেওয়া', 'Pesticide application', 'agri.crop_cycle', $activity(true, null)],
            ['activity', 'weeding', 'নিড়ানি', 'Weeding', 'agri.crop_cycle', $activity(true, null)],
            ['activity', 'labour_attendance', 'শ্রমিকের হাজিরা', 'Labour attendance', 'agri.labor', $activity(false, 'labour')],
            ['activity', 'machine_use', 'যন্ত্র ব্যবহার', 'Machine use', 'agri.labor', $activity(false, 'time')],
            // Batch 24 (M37.06): written on the pages of accidents and fines only.
            ['activity', 'vehicle_accident', 'গাড়ির দুর্ঘটনা', 'Vehicle accident', 'transport.vehicle', $activity(false, null) + ['system_only' => true]],
            ['activity', 'traffic_fine', 'গাড়ির জরিমানা বা মামলা', 'Traffic fine or case', 'transport.vehicle', $activity(false, null) + ['system_only' => true]],
            ['activity', 'other', 'অন্যান্য কাজ', 'Other work', 'agri.crop_cycle', $activity(true, null)],

            // Vouchers (M13 and the modules that post them)
            ['voucher', 'sale', 'বিক্রি', 'Sale', 'core.sales', $voucher('SL', ['item', 'charge', 'payment'])],
            ['voucher', 'collection', 'টাকা পেলাম', 'Money received', 'core.sales', $voucher('CL', ['payment'])],
            ['voucher', 'sale_return', 'বিক্রি ফেরত', 'Sales return', 'core.sales', $voucher('SR', ['item', 'payment'])],
            ['voucher', 'purchase', 'কেনা', 'Purchase', 'core.purchase', $voucher('PU', ['item', 'account', 'charge', 'payment'])],
            ['voucher', 'supplier_payment', 'টাকা দিলাম', 'Money paid', 'core.purchase', $voucher('SP', ['payment'])],
            ['voucher', 'purchase_return', 'কেনা ফেরত', 'Purchase return', 'core.purchase', $voucher('PR', ['item', 'payment'])],
            ['voucher', 'expense', 'খরচ', 'Expense', 'core.ledger', $voucher('EX', ['account', 'payment'])],
            ['voucher', 'income', 'আয়', 'Income', 'core.ledger', $voucher('IN', ['account', 'payment'])],
            ['voucher', 'transfer', 'টাকা স্থানান্তর', 'Transfer', 'core.ledger', $voucher('TR', ['account', 'payment', 'charge'])],
            ['voucher', 'cash_count', 'ক্যাশ মেলানো', 'Cash count', 'core.ledger', $voucher('CA', ['account', 'payment'])],
            ['voucher', 'opening_balance', 'শুরুর হিসাব', 'Opening balance', 'core.ledger', $voucher('OB', ['account', 'item'])],
            ['voucher', 'loan_received', 'ঋণ বা দাদন নিলাম', 'Loan or dadan received', 'core.ledger', $voucher('LR', ['payment', 'charge'])],
            ['voucher', 'loan_repayment', 'ঋণ শোধ', 'Loan repayment', 'core.ledger', $voucher('LP', ['payment', 'charge'])],
            ['voucher', 'loan_given', 'ঋণ বা দাদন দিলাম', 'Loan or dadan given', 'core.ledger', $voucher('LG', ['payment'])],
            ['voucher', 'loan_recovery', 'ঋণ ফেরত পেলাম', 'Loan recovered', 'core.ledger', $voucher('LC', ['payment', 'charge'])],
            ['voucher', 'owner_contribution', 'মালিক টাকা দিলেন', 'Owner put in money', 'core.ledger', $voucher('OC', ['payment'])],
            ['voucher', 'owner_drawing', 'মালিক টাকা নিলেন', 'Owner took money', 'core.ledger', $voucher('OD', ['payment'])],
            ['voucher', 'inter_business', 'নিজের অন্য ব্যবসার সাথে লেনদেন', 'Inter-business transfer', 'core.ledger', $voucher('IB', ['payment'])],
            ['voucher', 'wage_bill', 'মজুরির হিসাব', 'Wage bill', 'agri.labor', $voucher('WB', ['account'])],
            ['voucher', 'wage_payment', 'মজুরি দিলাম', 'Wage payment', 'agri.labor', $voucher('WY', ['payment'])],
            ['voucher', 'wage_advance', 'মজুরির অগ্রিম', 'Wage advance', 'agri.labor', $voucher('WA', ['payment'])],
            ['voucher', 'advance_return', 'অগ্রিম ফেরত', 'Advance returned', 'agri.labor', $voucher('AR', ['payment'])],
            ['voucher', 'stock_adjustment', 'মজুদ সমন্বয়', 'Stock adjustment', 'core.inventory', $voucher('SA', ['item'])],
            ['voucher', 'input_use', 'উপকরণ ব্যবহার', 'Input use', 'agri.crop_cycle', $voucher('IU', ['item'])],
            ['voucher', 'harvest', 'ফসল তোলা', 'Harvest', 'agri.harvest', $voucher('HV', ['item'])],
            ['voucher', 'crop_other_use', 'ফসলের অন্য ব্যবহার', 'Other use of crop', 'agri.harvest', $voucher('OU', ['item'])],

            // Items and the business record (fields hang on these)
            ['item', 'crop', 'ফসল', 'Crop', 'core.master', []],
            ['item', 'crop_variety', 'ফসলের জাত', 'Crop variety', 'core.master', []],
            ['business', 'farm', 'কৃষক / খামার', 'Farmer / Farm', 'core.business', []],
        ];
    }

    /** @return list<array> arguments of field() */
    private function fields(): array
    {
        $borga = ['field' => 'ownership', 'in' => ['borga']];
        $lease = ['field' => 'ownership', 'in' => ['lease']];
        $seasons = self::options(['rabi' => ['রবি', 'Rabi'], 'kharif1' => ['খরিফ-১', 'Kharif-1'], 'kharif2' => ['খরিফ-২', 'Kharif-2']]);
        $riceSeasons = self::options(['rabi' => ['রবি', 'Rabi'], 'kharif1' => ['খরিফ-১', 'Kharif-1'], 'kharif2' => ['খরিফ-২', 'Kharif-2'], 'boro' => ['বোরো', 'Boro'], 'aus' => ['আউশ', 'Aus'], 'aman' => ['আমন', 'Aman']]);
        $shareOf = self::options(['main_only' => ['শুধু মূল ফসল', 'Main crop only'], 'main_and_by_products' => ['মূল ফসল ও খড়সহ অন্যান্য', 'Main crop and by-products']]);
        $other = ['অন্যান্য', 'Other'];

        return [
            // asset / land (M05)
            ['asset', 'land', 'area_value', 'জমির পরিমাণ', 'Area', 'number', ['required' => true, 'min' => 0.0001, 'max' => 100000, 'decimals' => 4], 'agri.farm', 10],
            ['asset', 'land', 'area_unit', 'একক', 'Unit', 'select', ['required' => true, 'options' => self::options(['decimal' => ['শতাংশ', 'Decimal'], 'katha' => ['কাঠা', 'Katha'], 'bigha' => ['বিঘা', 'Bigha'], 'acre' => ['একর', 'Acre'], 'hectare' => ['হেক্টর', 'Hectare'], 'sqft' => ['বর্গফুট', 'Square feet']]), 'dimension' => 'area'], 'agri.farm', 20],
            ['asset', 'land', 'area_dec', 'শতাংশে', 'In decimals', 'number', ['system' => true, 'decimals' => 4], 'agri.farm', 30],
            ['asset', 'land', 'area_factor', 'মাপের হার', 'Factor used', 'number', ['system' => true, 'decimals' => 6], 'agri.farm', 35],
            ['asset', 'land', 'share_pct', 'মালিকের ভাগ (%)', 'Landlord share (%)', 'number', ['required' => true, 'min' => 0, 'max' => 100, 'decimals' => 2, 'visible_if' => $borga], 'agri.farm', 40],
            ['asset', 'land', 'share_applies_to', 'কিসের ভাগ', 'Share of', 'select', ['required' => true, 'options' => $shareOf, 'visible_if' => $borga, 'default' => 'main_only'], 'agri.farm', 45],
            ['asset', 'land', 'landlord_pays', 'মালিক যে খরচ দেন', 'Costs the landlord bears', 'multi_select', ['options' => self::options(['seed' => ['বীজ', 'Seed'], 'fertilizer' => ['সার', 'Fertilizer'], 'pesticide' => ['বালাইনাশক', 'Pesticide'], 'irrigation' => ['সেচ', 'Irrigation'], 'tilling' => ['চাষ', 'Tilling'], 'other' => $other]), 'visible_if' => $borga], 'agri.farm', 46],
            ['asset', 'land', 'lease_from', 'লিজ শুরু', 'Lease from', 'date', ['visible_if' => $lease], 'agri.farm', 50],
            ['asset', 'land', 'lease_to', 'লিজ শেষ', 'Lease to', 'date', ['visible_if' => $lease, 'min_field' => 'lease_from'], 'agri.farm', 60],
            ['asset', 'land', 'rent_timing', 'কখন দিতে হয়', 'Paid', 'select', ['required' => true, 'options' => self::options(['advance' => ['মেয়াদের শুরুতে', 'In advance'], 'in_arrears' => ['মেয়াদের শেষে', 'At the end']]), 'visible_if' => $lease, 'default' => 'advance'], 'agri.farm', 65],
            ['asset', 'land', 'terms_note', 'অন্য শর্ত', 'Other terms', 'text', ['max_length' => 250, 'visible_if' => ['field' => 'ownership', 'in' => ['lease', 'borga']]], 'agri.farm', 66],
            ['asset', 'land', 'land_class', 'জমির ধরন', 'Land level', 'select', ['options' => self::options(['high' => ['উঁচু', 'High'], 'medium_high' => ['মাঝারি উঁচু', 'Medium high'], 'medium_low' => ['মাঝারি নিচু', 'Medium low'], 'low' => ['নিচু', 'Low']])], 'agri.farm', 70],
            ['asset', 'land', 'soil_type', 'মাটির ধরন', 'Soil', 'select', ['options' => self::options(['loam' => ['দোআঁশ', 'Loam'], 'clay' => ['এঁটেল', 'Clay'], 'sandy' => ['বেলে', 'Sandy'], 'clay_loam' => ['এঁটেল দোআঁশ', 'Clay loam'], 'sandy_loam' => ['বেলে দোআঁশ', 'Sandy loam'], 'silt' => ['পলি', 'Silt']])], 'agri.farm', 80],
            ['asset', 'land', 'irrigation_source', 'সেচের উৎস', 'Irrigation source', 'select', ['options' => self::options(['dtw' => ['গভীর নলকূপ', 'Deep tube well'], 'stw' => ['অগভীর নলকূপ', 'Shallow tube well'], 'surface' => ['নদী বা খাল', 'River or canal'], 'pond' => ['পুকুর', 'Pond'], 'rain' => ['বৃষ্টিনির্ভর', 'Rain-fed'], 'other' => $other])], 'agri.farm', 90],
            ['asset', 'land', 'mouza', 'মৌজা', 'Mouza', 'text', ['max_length' => 80], 'agri.farm', 100],
            ['asset', 'land', 'dag_no', 'দাগ নম্বর', 'Plot (dag) no.', 'text', ['max_length' => 40], 'agri.farm', 110],
            ['asset', 'land', 'khatian_no', 'খতিয়ান নম্বর', 'Khatian no.', 'text', ['max_length' => 40], 'agri.farm', 120],
            ['asset', 'land', 'papers_absent', 'কাগজ নেই', 'Paper not available', 'multi_select', ['system' => true, 'options' => self::options(['land_deed' => ['দলিল', 'Land deed'], 'khatian' => ['খতিয়ান', 'Record of rights'], 'porcha' => ['পর্চা', 'Porcha'], 'mutation' => ['নামজারি', 'Mutation'], 'land_tax_receipt' => ['খাজনার রসিদ', 'Land tax receipt'], 'lease_agreement' => ['লিজ চুক্তি', 'Lease agreement'], 'borga_agreement' => ['বর্গা চুক্তি', 'Sharecropping agreement']])], 'agri.farm', 200],

            // asset / machine (M07)
            ['asset', 'machine', 'machine_kind', 'যন্ত্রের ধরন', 'Machine type', 'select', ['required' => true, 'options' => self::options(['power_tiller' => ['পাওয়ার টিলার', 'Power tiller'], 'tractor' => ['ট্রাক্টর', 'Tractor'], 'pump' => ['সেচ পাম্প', 'Irrigation pump'], 'sprayer' => ['স্প্রে মেশিন', 'Sprayer'], 'thresher' => ['মাড়াই যন্ত্র', 'Thresher'], 'harvester' => ['কম্বাইন হারভেস্টার', 'Combine harvester'], 'other' => $other])], 'agri.labor', 10],
            ['asset', 'machine', 'brand', 'ব্র্যান্ড', 'Brand', 'text', ['max_length' => 60], 'agri.labor', 20],
            ['asset', 'machine', 'model', 'মডেল', 'Model', 'text', ['max_length' => 60], 'agri.labor', 30],
            ['asset', 'machine', 'horsepower', 'হর্সপাওয়ার', 'Horsepower', 'number', ['min' => 0, 'max' => 1000, 'decimals' => 1], 'agri.labor', 40, [], 'যেমন ট্রাক্টর ৪৫, পাওয়ার টিলার ১২', 'For example tractor 45, power tiller 12'],
            ['asset', 'machine', 'pump_size_inch', 'পাম্পের মাপ (ইঞ্চি)', 'Pump size (inch)', 'number', ['min' => 0.5, 'max' => 12, 'decimals' => 1, 'visible_if' => ['field' => 'machine_kind', 'in' => ['pump']]], 'agri.labor', 45, [], 'পাইপের মুখের মাপ, যেমন ২ বা ৩ ইঞ্চি', 'Outlet size, for example 2 or 3 inch'],
            ['asset', 'machine', 'rents_out', 'ভাড়া দেওয়া হয়', 'Rented out to others', 'bool', [], 'agri.labor', 50],

            // asset / pond (M30, fish farms)
            ['asset', 'pond', 'water_area', 'পানির জায়গা', 'Water area', 'unit', ['required' => true, 'dimension' => 'area', 'unit' => 'decimal', 'min' => 0.5, 'max' => 10000, 'decimals' => 2], 'agri.fish', 10, ['fish', 'farm'], 'সাধারণত শতাংশে, যেমন ৬৬ শতাংশ', 'Usually in decimals (শতাংশ), for example 66'],
            ['asset', 'pond', 'avg_depth_ft', 'গড় গভীরতা (ফুট)', 'Average depth (ft)', 'number', ['min' => 1, 'max' => 30, 'decimals' => 1], 'agri.fish', 20, ['fish', 'farm']],
            ['asset', 'pond', 'fish_kinds', 'কোন মাছ চাষ হয়', 'Fish raised', 'multi_select', ['options' => self::options(['rui' => ['রুই', 'Rohu'], 'katla' => ['কাতলা', 'Catla'], 'mrigel' => ['মৃগেল', 'Mrigal'], 'pangas' => ['পাঙাশ', 'Pangas'], 'tilapia' => ['তেলাপিয়া', 'Tilapia'], 'koi' => ['কৈ', 'Climbing perch'], 'shing' => ['শিং', 'Stinging catfish'], 'other' => $other])], 'agri.fish', 30, ['fish', 'farm']],
            ['asset', 'pond', 'water_source', 'পানির উৎস', 'Water source', 'select', ['options' => self::options(['rain' => ['বৃষ্টি', 'Rain'], 'stw' => ['অগভীর নলকূপ', 'Shallow tube well'], 'canal' => ['খাল বা নদী', 'Canal or river'], 'other' => $other])], 'agri.fish', 40, ['fish', 'farm']],

            // operation / crop_cycle (M06)
            ['operation', 'crop_cycle', 'season', 'মৌসুম', 'Season', 'select', ['required' => true, 'options' => $riceSeasons], 'agri.crop_cycle', 10],
            ['operation', 'crop_cycle', 'sowing_method', 'বপনের ধরন', 'Planting method', 'select', ['options' => self::options(['direct' => ['সরাসরি বপন', 'Direct seeding'], 'transplant' => ['চারা রোপণ', 'Transplanting']])], 'agri.crop_cycle', 20],
            ['operation', 'crop_cycle', 'seed_source', 'বীজের উৎস', 'Seed source', 'select', ['options' => self::options(['own' => ['নিজের', 'Own'], 'bought' => ['কেনা', 'Bought'], 'govt' => ['সরকারি', 'Government']])], 'agri.crop_cycle', 30],
            ['operation', 'crop_cycle', 'area_used_value', 'চাষের জমি', 'Area cultivated', 'number', ['min' => 0.0001, 'decimals' => 4], 'agri.crop_cycle', 40],
            ['operation', 'crop_cycle', 'area_used_unit', 'একক', 'Unit', 'select', ['options' => self::options(['decimal' => ['শতাংশ', 'Decimal'], 'katha' => ['কাঠা', 'Katha'], 'bigha' => ['বিঘা', 'Bigha'], 'acre' => ['একর', 'Acre']]), 'dimension' => 'area'], 'agri.crop_cycle', 50],
            ['operation', 'crop_cycle', 'area_used_dec', 'শতাংশে', 'In decimals', 'number', ['system' => true, 'decimals' => 4], 'agri.crop_cycle', 60],
            ['operation', 'crop_cycle', 'crop_year', 'ফসল বছর', 'Crop year', 'number', ['system' => true, 'decimals' => 0], 'agri.crop_cycle', 70],
            ['operation', 'crop_cycle', 'share_pct', 'মালিকের ভাগ (%)', "Landlord's share (%)", 'number', ['required' => true, 'min' => 0, 'max' => 100, 'decimals' => 2, 'visible_if' => ['field' => 'party_id']], 'agri.crop_cycle', 80],
            ['operation', 'crop_cycle', 'share_applies_to', 'কিসের ভাগ', 'Share of', 'select', ['options' => $shareOf, 'visible_if' => ['field' => 'party_id']], 'agri.farm', 90],
            ['operation', 'crop_cycle', 'irrigation_hours_agreed', 'চুক্তির সেচ (ঘণ্টা)', 'Irrigation hours agreed', 'number', ['min' => 0, 'max' => 2000, 'decimals' => 1, 'unit' => 'hour'], 'agri.crop_cycle', 95, ['farm'], 'পাম্প মালিকের সাথে পুরো মৌসুমে কত ঘণ্টা সেচের কথা হয়েছে। প্রতিবারের সেচ "সেচ" কাজে লিখুন।', 'Hours agreed with the pump owner for the whole season. Enter each watering as an irrigation activity.'],

            // activity (M06, M07)
            ['activity', 'land_preparation', 'method', 'কীভাবে', 'Method', 'select', ['options' => self::options(['tiller' => ['টিলার', 'Tiller'], 'tractor' => ['ট্রাক্টর', 'Tractor'], 'plough' => ['লাঙল', 'Plough'], 'ladder' => ['মই', 'Ladder']])], 'agri.crop_cycle', 10],
            ['activity', 'land_preparation', 'passes', 'কয়বার', 'Passes', 'integer', ['min' => 1, 'max' => 10], 'agri.crop_cycle', 20],
            ['activity', 'irrigation', 'method', 'সেচের পদ্ধতি', 'Method', 'select', ['options' => self::options(['own_pump' => ['নিজের পাম্প', 'Own pump'], 'bought_water' => ['পানি কেনা', 'Bought water'], 'canal' => ['খাল', 'Canal'], 'rain' => ['বৃষ্টি', 'Rain']])], 'agri.crop_cycle', 10],
            ['activity', 'fertilizer', 'method', 'প্রয়োগ', 'Method', 'select', ['options' => self::options(['broadcast' => ['ছিটিয়ে', 'Broadcast'], 'side_dress' => ['গোড়ায়', 'Side dressing'], 'spray' => ['স্প্রে', 'Spray']])], 'agri.crop_cycle', 10],
            ['activity', 'pesticide', 'target_problem', 'কোন সমস্যার জন্য', 'Target pest or disease', 'text', ['max_length' => 80], 'agri.crop_cycle', 10],
            ['activity', 'labour_attendance', 'work', 'কী কাজ', 'Work done', 'text', ['max_length' => 80], 'agri.labor', 10],
            ['activity', 'labour_attendance', 'pay_basis', 'মজুরির ধরন', 'Pay basis', 'select', ['required' => true, 'options' => self::options(['day' => ['দিন হিসাবে', 'By the day'], 'contract' => ['চুক্তিতে', 'On contract']]), 'default' => 'day'], 'agri.labor', 20],
            ['activity', 'labour_attendance', 'day_portion', 'পুরো বা অর্ধেক দিন', 'Full or half day', 'select', ['options' => self::options(['full' => ['পুরো দিন', 'Full day'], 'half' => ['অর্ধেক দিন', 'Half day']]), 'visible_if' => ['field' => 'pay_basis', 'in' => ['day']]], 'agri.labor', 30],
            ['activity', 'labour_attendance', 'headcount', 'কয়জন', 'People', 'integer', ['min' => 1, 'max' => 50, 'default' => 1], 'agri.labor', 40],
            ['activity', 'machine_use', 'use_kind', 'কীভাবে ব্যবহার', 'How used', 'select', ['required' => true, 'options' => self::options(['own_use' => ['নিজের কাজে', 'Own use'], 'hire_in' => ['ভাড়া করা যন্ত্র', 'Hired in'], 'hire_out' => ['অন্যকে ভাড়া', 'Hired out']])], 'agri.labor', 2],
            ['activity', 'machine_use', 'work_kind', 'কাজের ধরন', 'Kind of work', 'select', ['required' => true, 'options' => self::options(['tilling' => ['চাষ', 'Tilling'], 'irrigation' => ['সেচ', 'Irrigation'], 'threshing' => ['মাড়াই', 'Threshing'], 'harvesting' => ['ফসল কাটা', 'Harvesting'], 'spraying' => ['স্প্রে', 'Spraying'], 'carrying' => ['মাল বহন', 'Carrying'], 'other' => $other])], 'agri.labor', 5],
            ['activity', 'machine_use', 'work', 'কী কাজ', 'Work done', 'text', ['max_length' => 80], 'agri.labor', 10],
            ['activity', 'other', 'title', 'কাজের নাম', 'Work name', 'text', ['required' => true, 'max_length' => 80], 'agri.crop_cycle', 10],

            // item (M04)
            ['item', '*', 'brand', 'ব্র্যান্ড', 'Brand', 'text', ['max_length' => 60], 'core.master', 10],
            ['item', '*', 'pack_size', 'প্যাকেটের মাপ', 'Pack size', 'text', ['max_length' => 30], 'core.master', 20],
            ['item', 'crop', 'seasons', 'কোন মৌসুমে হয়', 'Seasons grown', 'multi_select', ['options' => $seasons], 'core.master', 10],
            ['item', 'crop_variety', 'seasons', 'কোন মৌসুমে হয়', 'Seasons grown', 'multi_select', ['options' => $seasons], 'core.master', 10],
            ['item', 'crop_variety', 'duration_days', 'জীবনকাল (দিন)', 'Days to harvest', 'integer', ['min' => 20, 'max' => 400], 'core.master', 20],

            // party (M10): no mobile, national ID or bank number here, ever
            ['party', '*', 'trade_name', 'প্রতিষ্ঠানের নাম', 'Trade name', 'text', ['max_length' => 100], 'core.party', 10],
            ['party', '*', 'market_name', 'হাট বা বাজার', 'Market', 'text', ['max_length' => 80], 'core.party', 20],

            // voucher
            ['voucher', 'sale', 'market_name', 'কোন হাটে', 'Market', 'text', ['max_length' => 80], 'core.sales', 10],
            ['voucher', 'purchase', 'supplier_memo_no', 'দোকানের মেমো নম্বর', 'Supplier memo no.', 'text', ['max_length' => 40, 'ai_fillable' => true], 'core.purchase', 10],
            ['voucher', 'harvest', 'grade', 'মান', 'Grade', 'select', ['options' => self::options(['a' => ['ভালো', 'Good'], 'b' => ['মাঝারি', 'Medium'], 'c' => ['নিম্ন', 'Low']])], 'agri.harvest', 10],
            ['voucher', 'harvest', 'moisture_pct', 'আর্দ্রতা (%)', 'Moisture (%)', 'number', ['min' => 0, 'max' => 100, 'decimals' => 1], 'agri.harvest', 20],
            ['voucher', 'expense', 'receipt_no', 'রসিদ নম্বর', 'Receipt no.', 'text', ['max_length' => 40, 'ai_fillable' => true], 'core.ledger', 10],
            ['voucher', 'income', 'receipt_no', 'রসিদ নম্বর', 'Receipt no.', 'text', ['max_length' => 40, 'ai_fillable' => true], 'core.ledger', 10],

            // business / farm settings (memo_phone left out: a phone number is sensitive)
            ['business', 'farm', 'document_language', 'মেমোর ভাষা', 'Document language', 'select', ['required' => true, 'options' => self::options(['bn' => ['বাংলা', 'Bangla'], 'en' => ['ইংরেজি', 'English']]), 'default' => 'bn'], 'core.business', 10],
            ['business', 'farm', 'reversal_needs_owner_approval', 'বাতিলে মালিকের অনুমোদন', 'Reversal needs owner approval', 'bool', ['default' => false], 'core.business', 20],
            ['business', 'farm', 'low_stock_alert', 'মজুদ কমলে জানাও', 'Low-stock alert', 'bool', ['default' => true], 'core.inventory', 30],
            ['business', 'farm', 'expiry_alert_days', 'মেয়াদ শেষের কত দিন আগে জানাবে', 'Warn days before expiry', 'integer', ['min' => 0, 'max' => 180, 'default' => 30], 'core.inventory', 35],
            ['business', 'farm', 'crop_display_unit', 'ফসল দেখানোর একক', 'Unit to show crops in', 'select', ['options' => self::options(['kg' => ['কেজি', 'kg'], 'maund' => ['মণ', 'Maund'], 'quintal' => ['কুইন্টাল', 'Quintal'], 'ton' => ['টন', 'Ton']]), 'dimension' => 'mass', 'default' => 'maund'], 'core.business', 40],
            ['business', 'farm', 'dues_summary_weekday', 'সাপ্তাহিক পাওনা-দেনার খবর', 'Weekly dues summary', 'select', ['options' => self::options(['0' => ['শনিবার', 'Saturday'], '1' => ['রবিবার', 'Sunday'], '2' => ['সোমবার', 'Monday'], '3' => ['মঙ্গলবার', 'Tuesday'], '4' => ['বুধবার', 'Wednesday'], '5' => ['বৃহস্পতিবার', 'Thursday'], '6' => ['শুক্রবার', 'Friday']])], 'core.ledger', 45],
            ['business', 'farm', 'area_display_unit', 'জমি দেখানোর একক', 'Unit to show land in', 'select', ['options' => self::options(['decimal' => ['শতাংশ', 'Decimal'], 'katha' => ['কাঠা', 'Katha'], 'bigha' => ['বিঘা', 'Bigha'], 'acre' => ['একর', 'Acre']]), 'dimension' => 'area', 'default' => 'decimal'], 'core.business', 50],
            ['business', 'farm', 'farming_since', 'কত সাল থেকে চাষ করছেন', 'Farming since', 'integer', ['min' => 1940, 'max' => 2100], 'agri.farm', 100],
            ['business', 'farm', 'family_workers', 'পরিবারের কয়জন খামারে কাজ করেন', 'Family members working on the farm', 'integer', ['min' => 0, 'max' => 50], 'agri.farm', 110],
            ['business', 'farm', 'usual_market', 'সাধারণত কোন হাটে বিক্রি করেন', 'Usual market', 'text', ['max_length' => 80], 'agri.farm', 120],
            ['business', 'farm', 'farm_note', 'খামার সম্পর্কে', 'About the farm', 'long_text', ['max_length' => 500], 'agri.farm', 130],
            ['business', 'farm', 'memo_footer', 'মেমোর নিচের লেখা', 'Memo footer', 'text', ['max_length' => 120, 'default' => 'কেনার জন্য ধন্যবাদ'], 'core.sales', 150],
            ['business', 'farm', 'memo_show_total_due', 'মোট বাকি দেখান', 'Show total due', 'bool', ['default' => true], 'core.sales', 160],
        ];
    }
}
