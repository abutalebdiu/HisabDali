<?php

namespace App\Modules\AdWriter\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\AdWriter\Models\AdAiDraft;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdPhoto;
use App\Modules\Classifieds\Support\AdCheck;
use App\Modules\Classifieds\Support\AdMarket;
use App\Modules\Classifieds\Support\AdPhotos;
use App\Modules\Classifieds\Support\AdPicture;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\Classifieds\Support\AdText;
use App\Modules\Privacy\Support\Age;
use App\Modules\Privacy\Support\Consents;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M80.17 "ছবি দেখে লিখে দাও" on the form of an ad: with AdReplies the only
 * writer of ad_ai_drafts.
 *
 *  - ask() claims the row first (one for each form_key and one at a time for
 *    an ad), so that two presses ask once and cost once; what comes back is
 *    gone over by AdGuess and AdWords;
 *  - the answer only stands on the form (onForm()), nothing of the ad is
 *    changed before the person saves it; empty fields are filled, a title or
 *    a text the person wrote stays and the other one is offered (take());
 *  - every filled field stays "open" until the person changed it or ticked
 *    that they read it (saved()); with an open field the ad cannot be sent
 *    (AdCheck asks openFields()).
 *
 * The price is never the AI's: takePrice() puts the middle of what others ask
 * (AdMarket). Added by hand (batch 48).
 */
final class AdDrafts
{
    /** Why the AI cannot be asked now (lang ad_writer.no_ai.*), or null. */
    public static function whyNot(User $user, Ad $ad): ?string
    {
        return match (true) {
            ! AdWriterSettings::on(AdWriterSettings::WRITER) => 'off',
            Age::why($user) !== null => Age::why($user),
            ! Consents::allowsAi($user) => 'consent',
            AdPayers::choices($user, AdWriterSettings::WRITER) === [] => 'nobody_pays',
            $ad->photos()->doesntExist() => 'photos',
            default => null,
        };
    }

    /**
     * Shows the pictures of the draft to the AI. What goes wrong there stands on the row; what cannot begin is thrown.
     *
     * @throws AdWriterException off, minor, consent, nobody_pays, photos, payer, banned
     */
    public static function ask(Ad $ad, User $user, ?string $payer, ?string $words, string $formKey): AdAiDraft
    {
        if (($why = self::whyNot($user, $ad)) !== null) {
            throw new AdWriterException($why);
        }

        $pays = AdPayers::pick($user, $payer);
        $said = trim(AdCheck::words($ad).' '.$words);

        // A forbidden thing stays forbidden, and nobody pays for asking.
        if (($word = AdText::banned($said)) !== null) {
            throw new AdWriterException('banned', ['word' => $word]);
        }

        [$draft, $new] = DB::transaction(function () use ($ad, $user, $pays, $words, $formKey) {
            $row = Ads::draft($ad);
            $old = AdAiDraft::query()->where('user_id', $user->getKey())->where('form_key', $formKey)->first()
                ?? AdAiDraft::query()->where('ad_id', $row->getKey())->where('kind', AdAiDraft::WRITER)->where('state', AdAiDraft::WAITING)->where('created_at', '>', now()->subMinutes(2))->first();

            if ($old !== null) {
                return [$old, false];
            }

            $draft = new AdAiDraft;
            $draft->forceFill(['ad_id' => $row->getKey(), 'user_id' => $user->getKey(), 'business_id' => $pays?->getKey(), 'kind' => AdAiDraft::WRITER, 'form_key' => $formKey,
                'words' => $words === null || trim($words) === '' ? null : mb_substr(trim($words), 0, (int) AdWriterSettings::get('words_max'))])->save();

            return [$draft, true];
        });

        if (! $new) {
            return $draft;
        }

        $answer = ['state' => AdAiDraft::FAILED, 'error' => 'failed'];

        try {
            $answer = self::fromAi($draft, $ad, $user, $pays, $said);
        } catch (Throwable $e) {
            report($e);
        }

        return DB::transaction(function () use ($draft, $answer) {
            $row = AdAiDraft::query()->lockForUpdate()->findOrFail($draft->getKey());
            $row->state === AdAiDraft::WAITING && $row->forceFill($answer)->save();

            return $row;
        });
    }

    /** The last one that stands on the form or was kept; one that failed or was thrown away changes nothing. @param list<string> $states */
    public static function last(Ad $ad, array $states = [AdAiDraft::PROPOSED, AdAiDraft::KEPT]): ?AdAiDraft
    {
        return AdAiDraft::query()->where('ad_id', $ad->getKey())->where('kind', AdAiDraft::WRITER)->whereIn('state', $states)->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    /** What was proposed, put on this copy of the ad for the form; the ad itself is not changed. */
    public static function onForm(Ad $ad, ?AdAiDraft $draft): Ad
    {
        if ($draft?->state !== AdAiDraft::PROPOSED) {
            return $ad;
        }

        $values = array_intersect_key((array) $draft->proposed, array_flip((array) $draft->filled));
        $ad->forceFill(self::columns($ad, $values))->unsetRelation('category')->load('category.parent');

        return $ad;
    }

    /** Fields the AI filled that nobody has looked at yet: of what is on the form, or of what is saved. @return list<string> */
    public static function openFields(Ad $ad, ?AdAiDraft $draft = null): array
    {
        $draft ??= self::last($ad);

        return match ($draft?->state) {
            AdAiDraft::PROPOSED => (array) $draft->filled,
            AdAiDraft::KEPT => (array) $draft->open,
            default => [],
        };
    }

    /** For AdCheck: what stands in the way of sending. @return list<string> */
    public static function unread(Ad $ad): array
    {
        return $ad->isDraft() ? (array) self::last($ad, [AdAiDraft::KEPT])?->open : [];
    }

    /** The form was saved: what was changed or ticked is no longer open. @param list<string> $seen names of fields, or "all" */
    public static function saved(Ad $ad, array $seen): void
    {
        $draft = self::last($ad);

        if ($draft === null) {
            return;
        }

        $was = self::openFields($ad, $draft);
        $kept = [];

        foreach ((array) $draft->filled as $field) {
            $kept[$field] = self::value($ad, $field) === (string) ($draft->proposed[$field] ?? '');
        }

        $open = in_array('all', $seen, true) ? [] : array_values(array_filter($was, fn (string $f) => ($kept[$f] ?? false) && ! in_array($f, $seen, true)));
        $draft->forceFill(['state' => AdAiDraft::KEPT, 'kept' => $kept, 'open' => $open])->save();

        $still = collect(['title', 'description'])->contains(fn (string $f) => in_array($f, (array) $draft->filled, true) && AdWords::isStill((string) $draft->proposed[$f], (string) $ad->{$f}));
        $ad->ai_words === $still || Ads::save($ad, ['ai_words' => $still]);
    }

    /** The title or the text that was only offered goes into the ad, to be read like the others. */
    public static function take(Ad $ad, string $field): void
    {
        $draft = self::last($ad);
        $offered = $draft === null ? null : (self::offers($ad, $draft)[$field] ?? null);

        if ($offered === null) {
            return;
        }

        $was = self::openFields($ad, $draft);
        $draft->forceFill(['state' => AdAiDraft::KEPT, 'filled' => array_values(array_unique([...(array) $draft->filled, $field])), 'open' => array_values(array_unique([...$was, $field])), 'kept' => [$field => true] + (array) $draft->kept])->save();
        Ads::save($ad, [$field => $offered, 'ai_words' => true]);
    }

    /** What the person does not want: gone from the form, or, when it was saved already, left as it is without a mark. */
    public static function drop(Ad $ad): void
    {
        $draft = self::last($ad);
        $draft?->state === AdAiDraft::PROPOSED && $draft->forceFill(['state' => AdAiDraft::DROPPED])->save();
    }

    /** A title or a text beside the person's own. @return array<string, string> */
    public static function offers(Ad $ad, AdAiDraft $draft): array
    {
        $texts = array_intersect_key((array) $draft->proposed, ['title' => 1, 'description' => 1]);

        return array_filter(array_diff_key($texts, array_flip((array) $draft->filled)), fn (string $v, string $f) => $v !== (string) $ad->{$f}, ARRAY_FILTER_USE_BOTH);
    }

    /** The middle of what others ask for the same goes into the price. @return bool was there one? */
    public static function takePrice(Ad $ad): bool
    {
        $range = $ad->category === null ? null : AdMarket::range($ad);
        $range === null || Ads::save($ad, ['price_paisa' => $range['middle']]);

        return $range !== null;
    }

    /** The nightly job: what was proposed is kept for so many days. @return int how many went */
    public static function run(): int
    {
        return \App\Support\Privacy\Retention::free(AdAiDraft::query(), 'ai_inputs', 'business_id', ['user_id'])->where('created_at', '<', \App\Support\Privacy\Retention::before('ai_inputs', now()->subDays((int) AdWriterSettings::get('keep_days'))))->delete();
    }

    /** The pictures that would go to the AI, the first ones of the ad. @return \Illuminate\Support\Collection<int, AdPhoto> */
    public static function pictures(Ad $ad): \Illuminate\Support\Collection
    {
        return $ad->photos()->limit(AdWriterSettings::photos())->get();
    }

    // -------------------------------------------------------------- inside

    /** @return array<string, mixed> columns of the row */
    private static function fromAi(AdAiDraft $draft, Ad $ad, User $user, ?Business $pays, string $said): array
    {
        $pictures = [];

        foreach (self::pictures($ad) as $photo) {
            // Drawn once more and smaller: nothing but the picture goes along.
            $picture = AdPicture::read((string) AdPhotos::disk()->get($photo->path));
            $picture === null || $pictures[] = ['mime' => 'image/jpeg', 'bytes' => $picture->jpeg((int) AdWriterSettings::get('photo_side'), mark: false)['bytes']];
        }

        if ($pictures === []) {
            return ['state' => AdAiDraft::FAILED, 'error' => 'photos'];
        }

        $lists = AdGuess::lists($ad);
        $result = AdPayers::ask($pays, $user, AdWriterSettings::WRITER, [
            'text' => $draft->words ?? (string) __('ad_writer.log_text', [], 'bn'),
            'title' => (string) $ad->title === '' ? null : (string) $ad->title,
        ] + $lists, ['json' => true, 'required_keys' => ['result'], 'client_request_id' => (string) $draft->form_key, 'pictures' => $pictures, 'timeout' => (int) AiSettings::get('pictures.timeout_seconds')]);

        if (! $result->ok) {
            return ['state' => AdAiDraft::FAILED, 'error' => mb_substr((string) $result->error, 0, 40), 'ai_call_id' => $result->callId];
        }

        $json = (array) $result->json;

        if (in_array($json['result'] ?? null, ['unclear', 'forbidden'], true)) {
            return ['state' => AdAiDraft::FAILED, 'error' => (string) $json['result'], 'ai_call_id' => $result->callId];
        }

        ['proposed' => $proposed, 'unsure' => $unsure] = AdGuess::read($json, $ad, $said);

        if ($proposed === []) {
            return ['state' => AdAiDraft::FAILED, 'error' => 'unclear', 'ai_call_id' => $result->callId];
        }

        if (AdText::banned(implode(' | ', array_diff_key($proposed, ['category' => 1, 'brand' => 1, 'model' => 1]))) !== null) {
            return ['state' => AdAiDraft::FAILED, 'error' => 'forbidden', 'ai_call_id' => $result->callId];
        }

        // What an earlier proposal filled and nobody has read yet may be written anew, and is not lost when the new one says nothing about it.
        $before = self::last($ad, [AdAiDraft::KEPT]);
        $unread = array_values(array_filter((array) $before?->open, fn (string $f) => self::value($ad, $f) === (string) ($before->proposed[$f] ?? '')));
        $proposed += array_intersect_key((array) $before?->proposed, array_flip($unread));
        $filled = array_values(array_filter(array_keys($proposed), fn (string $f) => in_array($f, $unread, true) || self::isEmpty($ad, $f)));

        return ['state' => AdAiDraft::PROPOSED, 'error' => null, 'proposed' => $proposed, 'filled' => $filled, 'unsure' => $unsure, 'ai_call_id' => $result->callId];
    }

    private static function isEmpty(Ad $ad, string $field): bool
    {
        return match ($field) {
            'brand', 'brand_name' => $ad->ad_brand_id === null && blank($ad->brand_name),
            // A model of another brand than the person's own would be wrong.
            'model', 'model_name' => $ad->ad_model_id === null && blank($ad->model_name) && $ad->ad_brand_id === null && blank($ad->brand_name),
            default => self::value($ad, $field) === '',
        };
    }

    private const COLUMNS = ['category' => 'ad_category_id', 'brand' => 'ad_brand_id', 'model' => 'ad_model_id'];

    private static function value(Ad $ad, string $field): string
    {
        return str_starts_with($field, 'details.') ? (string) (((array) $ad->details)[substr($field, 8)] ?? '') : (string) $ad->{self::COLUMNS[$field] ?? $field};
    }

    /** @param array<string, string> $values @return array<string, mixed> columns of ads */
    private static function columns(Ad $ad, array $values): array
    {
        $out = [];
        $details = (array) $ad->details;

        foreach ($values as $field => $value) {
            str_starts_with($field, 'details.') ? $details[substr($field, 8)] = $value : $out[self::COLUMNS[$field] ?? $field] = $value;
        }

        return $out + ['details' => $details];
    }
}
