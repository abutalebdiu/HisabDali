<?php

namespace App\Modules\SalonReminders\Support;

use App\Models\Business;
use App\Modules\SalonReminders\Models\SalonReminderRule as Rule;
use App\Modules\SalonServices\Models\SalonService;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M42.06 The only writer of salon_reminder_rules. A single rule (the day
 * before, no visit for long ...) is there for every salon and gets a row when
 * it is first changed; "after a service" is added by hand. Added by hand
 * (batch 26).
 */
final class ReminderRules
{
    /** All of them in the order of the page, those nobody changed as they start. @return Collection<int, Rule> */
    public static function of(Business $business): Collection
    {
        $rows = self::rows($business)->with('service')->orderBy('created_at')->orderBy('id')->get()->groupBy('kind');

        return collect(Rule::KINDS)->flatMap(fn (string $kind) => $rows->get($kind) ?? ($kind === Rule::AFTER_SERVICE ? [] : [self::fresh($business, $kind)]))->values();
    }

    /** @return Collection<int, Rule> */
    public static function running(Business $business): Collection
    {
        return self::rows($business)->with('service')->where('is_on', true)->orderBy('created_at')->orderBy('id')->get();
    }

    /** By the kind of a single rule or the id of one "after a service". */
    public static function find(Business $business, string $ref): ?Rule
    {
        if (in_array($ref, Rule::SINGLE, true)) {
            return self::rows($business)->where('kind', $ref)->first() ?? self::fresh($business, $ref);
        }

        return Str::isUuid($ref) ? self::rows($business)->with('service')->where('kind', Rule::AFTER_SERVICE)->whereKey($ref)->first() : null;
    }

    public static function fresh(Business $business, string $kind): Rule
    {
        return (new Rule)->forceFill(['business_id' => $business->getKey(), 'kind' => $kind, 'n' => (int) ReminderSettings::get('n.'.$kind)[2]]);
    }

    /**
     * @param  array{n: int, is_on: bool, by_sms: bool, text_bn: ?string, text_en: ?string, service_id?: ?string}  $values
     *
     * @throws ReminderException there, too_many, service, unknown_word, too_long
     */
    public static function save(Business $business, Rule $rule, array $values, ?string $userId): Rule
    {
        $values = array_intersect_key($values, array_flip(['n', 'is_on', 'by_sms', 'text_bn', 'text_en', 'service_id']));

        foreach (['bn', 'en'] as $locale) {
            $text = trim((string) ($values['text_'.$locale] ?? ''));
            // The software's own words are not kept: they may get better.
            $values['text_'.$locale] = $text === '' || $text === ReminderWords::start($rule->kind, $locale) ? null : $text;
            self::check($business, $rule->kind, $text, $locale);
        }

        if ($rule->kind !== Rule::AFTER_SERVICE) {
            unset($values['service_id']);
        } elseif (($values['service_id'] ?? null) !== null && ! SalonService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($values['service_id'])->exists()) {
            throw new ReminderException('service', [], 'service_id');
        }

        try {
            return DB::transaction(function () use ($business, $rule, $values, $userId) {
                Business::query()->whereKey($business->getKey())->lockForUpdate()->firstOrFail();
                $new = ! $rule->exists;

                if ($new && $rule->kind === Rule::AFTER_SERVICE && self::rows($business)->where('kind', $rule->kind)->count() >= ($most = (int) ReminderSettings::get('after_service_max'))) {
                    throw new ReminderException('too_many', ['max' => Display::number($most)], 'service_id');
                }

                $rule->forceFill($values + ($new ? ['created_by' => $userId] : []))->save();
                $rule->load('service');
                self::audit($business, $rule, $rule->is_on ? 'rule_on' : 'rule_off');

                return $rule;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ReminderException('there', [], 'service_id');
        }
    }

    public static function turn(Business $business, Rule $rule, bool $on, ?string $userId): void
    {
        self::save($business, $rule, ['is_on' => $on, 'n' => $rule->n, 'by_sms' => $rule->by_sms, 'text_bn' => $rule->text_bn, 'text_en' => $rule->text_en, 'service_id' => $rule->service_id], $userId);
    }

    /** Only "after a service"; the others are switched off. */
    public static function drop(Business $business, Rule $rule): void
    {
        $rule->delete();
        self::audit($business, $rule, 'rule_gone');
    }

    /** The most parts an SMS of the rules that go by SMS can need. */
    public static function mostParts(Business $business): int
    {
        $locale = ReminderSettings::locale($business);

        return (int) self::running($business)->where('by_sms', true)->map(fn (Rule $r) => ReminderWords::mostParts($business, ReminderWords::template($r->kind, $r, $locale), $locale))->max();
    }

    /** "চুল কাটার ৩০ দিন পর" for lists and the audit log. */
    public static function label(Rule $rule, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $n = $locale === 'bn' ? strtr((string) $rule->n, array_combine(range('0', '9'), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'])) : (string) $rule->n;

        return (string) __('salon_reminders.rule.'.$rule->kind, ['n' => $n, 'service' => $rule->service?->label($locale) ?? __('salon_reminders.any_service', [], $locale)], $locale);
    }

    private static function check(Business $business, string $kind, string $text, string $locale): void
    {
        if ($text === '') {
            return;
        }

        if (($unknown = ReminderWords::unknown($kind, $text)) !== []) {
            throw new ReminderException('unknown_word', ['words' => implode(', ', array_map(fn ($w) => '{'.$w.'}', $unknown))], 'text_'.$locale);
        }

        $most = (int) ReminderSettings::get('sms_segments');

        if (($parts = ReminderWords::mostParts($business, $text, $locale)) > $most) {
            throw new ReminderException('too_long', ['max' => Display::number($most), 'parts' => Display::number($parts)], 'text_'.$locale);
        }
    }

    private static function audit(Business $business, Rule $rule, string $what): void
    {
        Audit::record('service.salon.reminder.'.$what, $business, summary: __('salon_reminders.audit.'.$what, ['rule' => self::label($rule, 'bn')], 'bn'), business: $business);
    }

    /** @return Builder<Rule> */
    private static function rows(Business $business): Builder
    {
        return Rule::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }
}
