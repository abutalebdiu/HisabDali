<?php

namespace App\Modules\EntityTypes\Support;

use App\Models\FieldDefinition;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Support\Site\BusinessGuide;

/**
 * M31.06 Helpers for the type and field editor (PG-D13). Added by hand.
 *
 * - sensitive(): BR-M31.06-07 / FR-M26.01-07, keys and labels that would hold
 *   a mobile number, national ID or bank or wallet number are refused;
 * - coreColumns(): real columns of an entity, which a field key may not reuse;
 * - parseOptions() / optionsText(): select options as lines
 *   "key | বাংলা | English", with "| বাদ" (or "| retired") at the end for a retired option;
 * - moduleOptions(), businessTypeOptions(): choices for the forms.
 */
class DefinitionRules
{
    /** Words that mark a retired option at the end of its line. */
    public const RETIRED_WORDS = ['বাদ', 'retired'];

    public static function sensitive(string $key, string $labelBn = '', string $labelEn = ''): bool
    {
        $patterns = (array) config('hisabdali.entity_types.sensitive_keys', ['mobile', 'phone', 'nid', 'national_id', 'bank_account', 'account_no', 'bkash', 'nagad', 'wallet']);
        $labels = (array) config('hisabdali.entity_types.sensitive_labels', ['মোবাইল', 'ফোন নম্বর', 'জাতীয় পরিচয়পত্র', 'এনআইডি', 'ব্যাংক হিসাব নম্বর', 'mobile number', 'phone number', 'national id', 'nid number', 'bank account']);
        $key = mb_strtolower($key);

        foreach ($patterns as $pattern) {
            // "nid" matches worker_nid and nid_last4, but not "humidity".
            if (preg_match('/(^|_)'.preg_quote((string) $pattern, '/').'($|_)/', $key) === 1 || (strlen((string) $pattern) > 4 && str_contains($key, (string) $pattern))) {
                return true;
            }
        }

        $text = mb_strtolower($labelBn.' '.$labelEn);

        foreach ($labels as $label) {
            if (str_contains($text, mb_strtolower((string) $label))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> core columns of an entity (not allowed as field keys) */
    public static function coreColumns(string $entity): array
    {
        $all = (array) config('hisabdali.entity_types.core_columns', []);
        $common = ['id', 'business_id', 'type', 'type_key', 'name', 'status', 'attributes', 'meta', 'settings', 'data', 'created_at', 'updated_at', 'created_by', 'updated_by', 'archived_at', 'deleted_at'];

        $byEntity = [
            'asset' => ['asset_type', 'ownership', 'lat', 'lng', 'location_id'],
            'party' => ['mobile', 'village', 'address', 'notes', 'trade_name', 'opening_side', 'opening_amount', 'opening_date'],
            'item' => ['item_type', 'name_en', 'category_id', 'code', 'base_unit_id', 'pack_unit_id', 'pack_factor', 'buy_price', 'sell_price', 'details'],
            'operation' => ['operation_type', 'party_id', 'asset_id', 'item_id', 'planned_start_on', 'planned_end_on', 'started_on', 'ended_on', 'planned_qty', 'planned_amount'],
            'activity' => ['activity_type', 'operation_id', 'asset_id', 'done_on', 'qty', 'unit_id', 'note'],
            'schedule' => ['schedule_type', 'operation_id', 'party_id', 'amount', 'due_on'],
            'voucher' => ['voucher_type', 'voucher_no', 'party_id', 'amount', 'voucher_date', 'ref_voucher_id'],
            'document' => ['doc_type', 'title', 'expires_on', 'file_key'],
            'business' => ['owner_id', 'district', 'upazila', 'address', 'trial_ends_on'],
            'module_settings' => [],
        ];

        return array_values(array_unique([...$common, ...($byEntity[$entity] ?? []), ...(array) ($all[$entity] ?? [])]));
    }

    /**
     * "key | বাংলা | English" lines into options. A fourth part "বাদ" or
     * "retired" marks a retired option. Returns null when a line is not
     * in this shape.
     *
     * @return list<array{key: string, label_bn: string, label_en: string, retired?: bool}>|null
     */
    public static function parseOptions(?string $text): ?array
    {
        $rows = [];

        foreach (preg_split('/\R/u', (string) $text) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $parts = array_map('trim', explode('|', $line));

            if (count($parts) < 3 || count($parts) > 4 || $parts[0] === '' || $parts[1] === '' || $parts[2] === '') {
                return null;
            }

            $row = ['key' => mb_strtolower($parts[0]), 'label_bn' => $parts[1], 'label_en' => $parts[2]];

            if (isset($parts[3]) && $parts[3] !== '') {
                if (! in_array(mb_strtolower($parts[3]), self::RETIRED_WORDS, true)) {
                    return null;
                }

                $row['retired'] = true;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /** Options back into lines for the edit form. */
    public static function optionsText(array $options): string
    {
        return implode("\n", array_map(
            fn (array $o) => $o['key'].' | '.($o['label_bn'] ?? '').' | '.($o['label_en'] ?? '').(! empty($o['retired']) ? ' | বাদ' : ''),
            array_values(array_filter($options, 'is_array')),
        ));
    }

    /** Plan modules, code => "M05 · জমি ও খামার". @return array<string, string> */
    public static function moduleOptions(): array
    {
        $out = [];

        foreach (array_keys(ModuleCatalog::names()) as $code) {
            $out[$code] = ModuleCatalog::label($code);
        }

        return $out;
    }

    /** Business types, key => name in the page language, in their order. @return array<string, string> */
    public static function businessTypeOptions(): array
    {
        $en = app()->getLocale() === 'en';
        $rows = BusinessTypeCatalog::all();

        if ($rows->isNotEmpty()) {
            return $rows->map(fn ($t) => $en ? $t->name_en : $t->name_bn)->all();
        }

        $out = [];

        foreach (BusinessGuide::all() as $t) {
            $out[$t['code']] = $en ? $t['en'] : $t['bn'];
        }

        return $out;
    }

    /** Business type names for a list of keys, "সব ব্যবসা" when the list is empty. */
    public static function businessTypeNames(array $keys): string
    {
        if ($keys === []) {
            return __('field_definitions.all_business_types');
        }

        $names = self::businessTypeOptions();

        return implode(', ', array_map(fn ($k) => $names[$k] ?? $k, $keys));
    }

    /** Field keys of the entity that clash with $key: the same key on "*" or on any type (MSG-M31.06-06). */
    public static function keyTaken(string $entity, string $typeKey, string $fieldKey, ?string $exceptId = null): bool
    {
        return FieldDefinition::query()
            ->whereNull('business_id')
            ->where('entity', $entity)
            ->where('field_key', $fieldKey)
            ->when($typeKey !== FieldDefinition::ALL_TYPES, fn ($q) => $q->whereIn('type_key', [$typeKey, FieldDefinition::ALL_TYPES]))
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();
    }
}
