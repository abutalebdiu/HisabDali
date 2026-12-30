<?php

namespace App\Modules\AdWriter\Support;

use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdBrand;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Models\AdField;
use App\Modules\Classifieds\Models\AdModel;
use App\Modules\Classifieds\Support\AdCheck;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdText;
use App\Modules\Classifieds\Support\AdTree;
use App\Modules\Classifieds\Support\OptionLines;
use App\Modules\Sellers\Support\WordMatch;
use App\Support\BanglaInput;

/**
 * M80.17 What the AI is told about the lists of ads, and what of its answer
 * may stand on the form: a category only out of the open ones, a condition,
 * a brand and a model only when the lists have them (else as plain words),
 * and of the fields only those that can be seen in a picture. Everything
 * else falls away without a word. Added by hand (batch 48).
 */
final class AdGuess
{
    /** Fields that a picture or the label on the thing can show. Never age, use, warranty, papers, faults, health, who sells. */
    private const SEEN = ['colour', 'box', 'material', 'size', 'litres', 'kilos', 'tons', 'inverter', 'screen', 'smart', 'storage', 'ram', 'processor', 'power', 'hp', 'seats', 'has_gear', 'gear', 'writer', 'furnished', 'floors'];

    /**
     * The lists for the prompt: categories only while the ad has none, and the fields of its category, or of those its title may mean.
     *
     * @return array{categories: list<string>, conditions: list<string>, fields: list<string>}
     */
    public static function lists(Ad $ad): array
    {
        $category = $ad->category;
        $open = $category === null ? AdTree::open()->flatMap(fn (AdCategory $m) => [...$m->children, $m]) : collect();
        $asked = $category !== null ? [$category] : AdTree::suggest((string) $ad->title, (int) AdWriterSettings::get('suggest'));
        $conditions = collect($asked === [] ? $open->all() : $asked)->flatMap(fn (AdCategory $c) => AdTree::conditions($c));

        return [
            'categories' => $category !== null ? [$category->key.' = '.$category->name_bn]
                : $open->map(fn (AdCategory $c) => "\n- ".$c->key.' = '.($c->parent !== null ? $c->parent->name_bn.' > ' : '').$c->name_bn.' ('.$c->name_en.')')->values()->all(),
            'conditions' => $conditions->map(fn (array $n, string $key) => $key.' = '.$n['bn'])->values()->all(),
            'fields' => collect($asked)->flatMap(fn (AdCategory $c) => self::seen($c)->map(fn (AdField $f) => "\n- ".$f->key.' ('.$c->key.') = '.$f->label_bn.($f->unitLabel('bn') ? ', '.$f->unitLabel('bn') : '').match ($f->type) {
                'choice' => ': '.collect($f->choiceList())->map(fn (array $n, string $key) => $key.' = '.$n['bn'])->join(', '),
                'yes_no' => ': yes',
                default => '',
            }))->unique()->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $json  the answer
     * @param  string  $said  what the person wrote themselves
     * @return array{proposed: array<string, string>, unsure: list<string>} by the names of the form: title, description, category, condition, brand, brand_name, model, model_name, details.<key>
     */
    public static function read(array $json, Ad $ad, string $said): array
    {
        $out = [
            'title' => self::title(self::text($json['title'] ?? null), $said),
            'description' => self::description(self::text($json['description'] ?? null), $said),
        ];
        $category = $ad->category;

        if ($category === null && ($category = AdTree::pick(self::text($json['category'] ?? null))) !== null) {
            $out['category'] = (string) $category->getKey();
        }

        if ($category !== null) {
            $condition = self::text($json['condition'] ?? null);
            $out['condition'] = isset(AdTree::conditions($category)[$condition]) ? $condition : null;
            $out += self::brand($category, self::text($json['brand'] ?? null), self::text($json['model'] ?? null), $said);
            $given = is_array($json['fields'] ?? null) ? $json['fields'] : [];

            foreach (self::seen($category) as $field) {
                $out['details.'.$field->key] = self::value($field, $given[$field->key] ?? null, $said);
            }
        }

        $out = array_filter($out, fn (?string $v) => $v !== null && $v !== '');
        $unsure = array_map(fn ($u) => is_string($u) ? (isset($out['details.'.$u]) ? 'details.'.$u : $u) : '', array_slice(is_array($json['unsure'] ?? null) ? $json['unsure'] : [], 0, 20));

        return ['proposed' => $out, 'unsure' => array_values(array_intersect($unsure, array_keys($out)))];
    }

    // -------------------------------------------------------------- inside

    /** @return \Illuminate\Support\Collection<int, AdField> */
    private static function seen(AdCategory $category): \Illuminate\Support\Collection
    {
        return AdTree::fields($category)->filter(fn (AdField $f) => in_array($f->key, (array) (config('hisabdali.ad_writer.seen_fields') ?? self::SEEN), true))->values();
    }

    private static function title(string $text, string $said): ?string
    {
        [$least, $most] = (array) AdSettings::get('title');
        $text = (string) preg_replace(['/\s+/u', '/^ +|[ ।.!]+$/u'], [' ', ''], $text);

        if (mb_strlen($text) > $most) {
            $text = rtrim((string) preg_replace('/\s+\S*$/u', '', mb_substr($text, 0, $most + 1)), ' ,');
        }

        return mb_strlen($text) < $least || AdWords::ofAd($text, $said, $most) !== $text ? null : $text;
    }

    private static function description(string $text, string $said): ?string
    {
        $text = AdWords::ofAd($text, $said, (int) AdWriterSettings::get('description_max'));

        return mb_strlen($text) < (int) AdSettings::get('description')[0] ? null : $text;
    }

    /** @return array<string, string|null> */
    private static function brand(AdCategory $category, string $brand, string $model, string $said): array
    {
        $brands = AdTree::brands($category);
        $fine = fn (string $w) => $w !== '' && ! AdText::hasContact($w, strict: true) && AdWords::ofAd($w, $said, 200) === $w;

        if ($brands->isEmpty() || ! $fine($brand)) {
            return [];
        }

        $same = fn (string $a, ?string $b) => $b !== null && WordMatch::clean($a) === WordMatch::clean($b);
        $row = $brands->first(fn (AdBrand $b) => $same($brand, $b->name_en) || $same($brand, $b->name_bn));
        $out = $row === null ? ['brand_name' => mb_substr($brand, 0, 60)] : ['brand' => (string) $row->getKey()];

        if ($fine($model)) {
            $listed = $row?->models->first(fn (AdModel $m) => $same($model, $m->name));
            $out += $listed === null ? ['model_name' => mb_substr($model, 0, 80)] : ['model' => (string) $listed->getKey()];
        }

        return $out;
    }

    private static function value(AdField $field, mixed $given, string $said): ?string
    {
        if ($field->type === 'yes_no') {
            // Not to be seen is no "no".
            return in_array($given, [true, 1, '1', 'yes', 'true'], true) ? '1' : null;
        }

        $value = self::text($given);

        if ($field->type === 'choice') {
            foreach ($field->choiceList() as $key => $names) {
                if ($value === (string) $key || in_array($value, [OptionLines::label($names, 'bn'), OptionLines::label($names, 'en')], true)) {
                    return (string) $key;
                }
            }

            return null;
        }

        if (in_array($field->type, ['number', 'year'], true)) {
            // "252 লিটার" is 252.
            $value = preg_match('/^\d+(?:\.\d{1,2})?/', str_replace(',', '', (string) BanglaInput::digits($value)), $m) === 1 && (float) $m[0] > 0 ? $m[0] : '';
        } elseif (AdWords::ofAd($value, $said, 120) !== $value) {
            return null;
        }

        return $value !== '' && AdCheck::fits($field, $value) ? $value : null;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? trim((string) BanglaInput::text((string) $value)) : '';
    }
}
