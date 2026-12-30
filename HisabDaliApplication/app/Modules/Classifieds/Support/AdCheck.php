<?php

namespace App\Modules\Classifieds\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\AdWriter\Support\AdDrafts;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Models\AdField;
use App\Support\Display;
use App\Support\Site\Upazilas;
use Illuminate\Support\Collection;

/**
 * M80.02 What still stands between a draft and sending it: every rule of
 * SRS 8.3 and of the category, read from what is saved. A draft may be half
 * done; the look before sending lists what this finds, and Ads::send() asks
 * it again. Added by hand (batch 19).
 */
final class AdCheck
{
    /** @return array<string, string> field => what to do, ready to show; empty when it can be sent */
    public static function problems(Ad $ad, User $user): array
    {
        $out = [];
        $say = function (string $field, string $key, array $values = []) use (&$out) {
            $out[$field] ??= (string) __('classifieds.need.'.$key, $values);
        };

        // Fresh from the tree: it may have been closed since the draft was begun.
        $category = AdTree::pick((string) $ad->ad_category_id);

        if ($category === null) {
            $say('category', $ad->ad_category_id === null ? 'category' : 'category_closed');
        }

        self::title($ad, $say);
        self::description($ad, $say);
        self::place($ad, $say);
        self::contact($ad, $user, $say);

        if ($category !== null) {
            self::category($ad, $category, $say);
        }

        if ($ad->business_id !== null && ! self::businesses($user)->has((string) $ad->business_id)) {
            $say('business', 'business');
        }

        // M80.17 (batch 48): what the AI filled is read by the person first.
        foreach (AdDrafts::unread($ad) as $field) {
            $say(strtr($field, ['brand_name' => 'brand', 'model_name' => 'model']), 'ai_unread');
        }

        if (($word = AdText::banned(self::words($ad))) !== null) {
            $say('description', 'banned', ['word' => $word]);
        }

        return $out;
    }

    /** Everything a reader would see in words. */
    public static function words(Ad $ad): string
    {
        return implode(' | ', array_filter([$ad->title, $ad->description, $ad->brand_name, $ad->model_name, $ad->area, ...array_filter((array) $ad->details, is_string(...))]));
    }

    /** Businesses a person may post for: their own that are not closed. @return Collection<string, string> id => name */
    public static function businesses(User $user): Collection
    {
        return Business::query()->where('owner_id', $user->getKey())->where('status', '!=', 'closed')->orderBy('name')->get()
            ->mapWithKeys(fn (Business $b) => [(string) $b->getKey() => (string) $b->name]);
    }

    /** Is this a value the field takes (already with English digits)? */
    public static function fits(AdField $field, string $value): bool
    {
        return match ($field->type) {
            'number' => preg_match('/^\d{1,9}(\.\d{1,2})?$/', $value) === 1,
            'year' => preg_match('/^\d{4}$/', $value) === 1 && (int) $value >= (int) AdSettings::get('year_from') && (int) $value <= (int) now('Asia/Dhaka')->year + 1,
            'yes_no' => in_array($value, ['1', '0'], true),
            'choice' => isset($field->choiceList()[$value]),
            default => mb_strlen($value) <= 120,
        };
    }

    // -------------------------------------------------------------- inside

    private static function title(Ad $ad, callable $say): void
    {
        [$least, $most] = (array) AdSettings::get('title');
        $length = mb_strlen((string) $ad->title);

        if ($length < $least || $length > $most) {
            $say('title', 'title', ['least' => Display::number($least), 'most' => Display::number($most)]);
        } elseif (AdText::hasContact((string) $ad->title, strict: true)) {
            $say('title', 'title_contact');
        }
    }

    private static function description(Ad $ad, callable $say): void
    {
        [$least, $most] = (array) AdSettings::get('description');
        $length = mb_strlen((string) $ad->description);

        if ($length < $least || $length > $most) {
            $say('description', 'description', ['least' => Display::number($least), 'most' => Display::number($most)]);
        } elseif (AdText::hasContact((string) $ad->description)) {
            $say('description', 'description_contact');
        }
    }

    private static function place(Ad $ad, callable $say): void
    {
        if ($ad->district === null) {
            $say('district', 'district');
        } elseif (! Upazilas::valid($ad->district, $ad->upazila)) {
            $say('upazila', 'upazila');
        }

        if (trim((string) $ad->area) === '') {
            $say('area', 'area');
        } elseif (AdText::hasContact((string) $ad->area)) {
            $say('area', 'text_contact');
        }
    }

    private static function contact(Ad $ad, User $user, callable $say): void
    {
        if (mb_strlen(trim((string) $ad->contact_name)) < 2) {
            $say('name', 'name');
        }

        if ($ad->contact_mode === 'phone_chat' && ! $ad->contactProved($user)) {
            $say('mobile', $ad->contact_mobile === null ? 'mobile' : 'mobile_code');
        }
    }

    private static function category(Ad $ad, AdCategory $category, callable $say): void
    {
        $conditions = AdTree::conditions($category);

        if ($conditions !== [] && ! isset($conditions[$ad->condition])) {
            $say('condition', 'condition');
        }

        if ($ad->price_paisa === null) {
            $say('price', 'price');
        } elseif (! in_array($ad->price_type, AdTree::priceTypes($category), true)) {
            $say('price_type', 'price_type');
        }

        if (AdTree::brands($category)->isNotEmpty() && $ad->ad_brand_id === null && trim((string) $ad->brand_name) === '') {
            $say('brand', 'brand');
        }

        foreach (['brand_name' => 'brand', 'model_name' => 'model'] as $column => $field) {
            if (AdText::hasContact((string) $ad->{$column})) {
                $say($field, 'text_contact');
            }
        }

        $details = (array) $ad->details;

        foreach (AdTree::fields($category) as $field) {
            $value = (string) ($details[$field->key] ?? '');

            if ($value === '') {
                $field->is_required && $say('details.'.$field->key, 'field', ['field' => $field->label()]);
            } elseif (! self::fits($field, $value)) {
                $say('details.'.$field->key, 'field_wrong', ['field' => $field->label()]);
            } elseif ($field->type === 'text' && AdText::hasContact($value)) {
                $say('details.'.$field->key, 'text_contact');
            }
        }

        $have = $ad->photos()->count();
        $least = AdTree::minPhotos($category);

        if ($have < $least) {
            $say('photos', 'photos', ['least' => Display::number($least), 'have' => Display::number($have)]);
        } elseif ($have > (int) AdSettings::get('max_photos')) {
            $say('photos', 'photos_many', ['most' => Display::number((int) AdSettings::get('max_photos'))]);
        }
    }
}
