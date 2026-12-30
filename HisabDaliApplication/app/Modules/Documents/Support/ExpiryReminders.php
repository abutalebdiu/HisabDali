<?php

namespace App\Modules\Documents\Support;

use App\Models\Business;
use App\Models\Document;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Documents\Models\DocumentReminder;
use App\Modules\Home\Support\Home;
use App\Modules\ModuleRegistry\Support\BusinessModules;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Notifications\Support\Render;
use App\Modules\Parties\Models\Party;
use App\Modules\RentTerms\Support\Deeds;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * M34.02 The daily expiry reminders (config documents.expiry.job_time,
 * Asia/Dhaka). Added by hand (batch 11).
 *
 * For every active business that has reminders on, each paper of
 * ExpiryList whose step is reached (ExpiryMath::step with the owner's days,
 * else the type's, else the general ones) is reminded once per last day and
 * step:
 *
 *  - in the app, and by push for those who have push on for reminders:
 *    the members who may change documents and see the paper's record. One
 *    push a day per business, however many papers there are;
 *  - by e-mail, when the owner switched it on: the same people, those who
 *    have an e-mail address, one mail a day with all their papers;
 *  - by SMS, when the owner switched it on: one SMS a day to the owner,
 *    taken from the business's own SMS balance (M22.06). With no balance
 *    nothing goes and the row says so; the reminder in the app is there.
 *
 * The row in document_reminders is written first; its unique key makes a
 * second run harmless. Papers of the Seller Center's licences are left to
 * its own reminders (LicencePapers). Several rows of the same paper (same
 * record, type, number and last day) count as one.
 */
final class ExpiryReminders
{
    /** @return array{businesses: int, papers: int, sms: int, emails: int} */
    public static function run(?string $today = null): array
    {
        $today ??= DocumentSettings::today();
        $sum = ['businesses' => 0, 'papers' => 0, 'sms' => 0, 'emails' => 0];
        $until = CarbonImmutable::parse($today)->addDays((int) DocumentSettings::get('max_days'))->toDateString();
        $since = CarbonImmutable::parse($today)->subDays((int) DocumentSettings::get('ended_catch_up_days'))->toDateString();

        Business::query()->where('status', 'active')
            ->whereIn('id', Document::query()->withoutGlobalScope('business')->select('business_id')->active()
                ->whereNull('renewed_at')->whereBetween('expires_on', [$since, $until]))
            ->lazyById(100)
            ->each(function (Business $business) use ($today, $since, $until, &$sum) {
                try {
                    $done = self::forBusiness($business, $today, $since, $until);
                } catch (Throwable $e) {
                    Log::warning('documents.expiry job failed', ['business_id' => $business->getKey(), 'error' => $e->getMessage()]);

                    return;
                }

                $sum['businesses'] += $done['papers'] > 0 ? 1 : 0;
                foreach (['papers', 'sms', 'emails'] as $key) {
                    $sum[$key] += $done[$key];
                }
            });

        return $sum;
    }

    /** @return array{papers: int, sms: int, emails: int} */
    private static function forBusiness(Business $business, string $today, string $since, string $until): array
    {
        $out = ['papers' => 0, 'sms' => 0, 'emails' => 0];

        // Batch 49 (M31.03): nothing while the owner has papers switched off, and nothing is caught up later.
        if (BusinessModules::closed($business, 'M34')) {
            return $out;
        }

        $choices = DocumentSettings::forBusiness($business);

        if (! $choices['enabled'] || ($due = self::due($business, $choices, $today, $since, $until)) === []) {
            return $out;
        }

        $owners = DocumentOwners::map(array_column($due, 'document'), (string) $business->getKey());
        $people = self::people($business);
        $sent = [];

        foreach ($due as $item) {
            $owner = $owners[$item['document']->documentable_type.':'.$item['document']->documentable_id] ?? null;

            if ($owner === null || ! ($row = self::claim($item, $today))) {
                continue;
            }

            $ids = self::whoSees($business, $people, $owner, $item['document']);

            try {
                self::notify($business, $item, $owner, $ids, $today);
            } catch (Throwable $e) {
                Log::warning('documents.expiry reminder failed', ['document_id' => $item['document']->getKey(), 'error' => $e->getMessage()]);
                // Tomorrow's run tries this step again.
                $row->delete();

                continue;
            }

            $row->forceFill(['told' => count($ids)])->save();
            $sent[] = $item + ['owner' => $owner, 'row' => $row, 'ids' => $ids];
        }

        $out['papers'] = count($sent);

        if ($sent !== [] && $choices['email']) {
            $out['emails'] = self::email($business, $sent, $people);
        }

        // Batch 27 (M44.02): a paper of a traveller is told in the app and by mail, never by SMS.
        $bySms = array_values(array_filter($sent, fn (array $i) => $i['document']->documentable_type !== 'traveller'));

        if ($bySms !== [] && $choices['sms']) {
            $out['sms'] = self::sms($business, $bySms) ? 1 : 0;
        }

        return $out;
    }

    /**
     * Papers whose step is reached and not reminded yet, soonest end first.
     *
     * @return list<array{document: Document, step: int, left: int}>
     */
    private static function due(Business $business, array $choices, string $today, string $since, string $until): array
    {
        $id = (string) $business->getKey();
        $query = Document::query()->withoutGlobalScope('business')->where('documents.business_id', $id)
            ->current()->whereNull('page_of_id')->where('kind', '!=', Document::PHOTO)
            ->where('expiry_watch', true)->whereBetween('expires_on', [$since, $until]);
        DocumentVisibility::openOwners($query, $id);
        LicencePapers::withoutReplaced($query, $id);
        LicencePapers::withoutReminded($query, $business);
        // Batch 34 (M55.02): the end of a rent agreement is told by the landlord's own notice.
        Deeds::withoutReminded($query, $business);

        $out = [];
        $same = [];

        foreach (ExpiryList::ordered($query)->get() as $document) {
            $end = $document->expires_on->format('Y-m-d');
            $left = ExpiryMath::daysLeft($today, $end);
            $step = ExpiryMath::step($left, DocumentSettings::daysFor($choices, (string) $document->kind));

            if ($step === null || ($step === 0 && ! $choices['ended'])) {
                continue;
            }

            $paper = implode('|', [$document->documentable_type, $document->documentable_id, $document->kind, $document->number, $end]);

            if (isset($same[$paper])) {
                continue;
            }

            $same[$paper] = true;
            $out[] = ['document' => $document, 'step' => $step, 'left' => $left];
        }

        if ($out === []) {
            return [];
        }

        $done = DocumentReminder::query()->withoutGlobalScope('business')->where('business_id', $id)
            ->whereIn('document_id', array_map(fn ($i) => $i['document']->getKey(), $out))->get()
            ->mapWithKeys(fn (DocumentReminder $r) => [$r->document_id.'|'.$r->expires_on->format('Y-m-d').'|'.$r->step => true]);

        return array_values(array_filter($out, fn ($i) => ! $done->has($i['document']->getKey().'|'.$i['document']->expires_on->format('Y-m-d').'|'.$i['step'])));
    }

    /** Writes the log row, or null when another run already did. */
    private static function claim(array $item, string $today): ?DocumentReminder
    {
        $document = $item['document'];
        $id = (string) Str::uuid7();
        $now = now();

        $inserted = DB::table('document_reminders')->insertOrIgnore([
            'id' => $id, 'business_id' => $document->business_id, 'document_id' => $document->getKey(),
            'expires_on' => $document->expires_on->format('Y-m-d'), 'step' => $item['step'], 'run_on' => $today,
            'days_left' => $item['left'], 'told' => 0, 'emails' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return $inserted > 0 ? DocumentReminder::query()->withoutGlobalScope('business')->find($id) : null;
    }

    /**
     * Active members who may change documents. @return array<string, User>
     */
    private static function people(Business $business): array
    {
        $ids = Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('status', Membership::ACTIVE)->whereNotNull('user_id')->pluck('user_id');
        $key = (string) DocumentSettings::get('reminder_permission');

        return User::query()->whereIn('id', $ids)->where('status', 'active')->get()
            ->filter(fn (User $u) => ReportAccess::holds($business, $u, $key))
            ->keyBy(fn (User $u) => (string) $u->getKey())->all();
    }

    /** Those who may also see the record the paper belongs to. @param  array<string, User>  $people @return list<string> */
    private static function whoSees(Business $business, array $people, Model $owner, Document $document): array
    {
        $keys = DocumentOwners::viewKeys($owner);

        return array_values(array_map('strval', array_keys(array_filter($people, function (User $user) use ($business, $keys, $owner, $document) {
            // Batch 34 (M55.01, M55.02): a person kept for a private role, and the agreement of a tenant.
            $holds = fn (string $key) => ReportAccess::holds($business, $user, $key);

            if (! Deeds::mayOpen($document, $holds) || ! IdentityDocs::mayOpen($document, $holds) || ($owner instanceof Party && ! Party::query()->withoutGlobalScope('business')->shown(DocumentVisibility::partyKeys($holds), $business)->whereKey($owner->getKey())->exists())) {
                return false;
            }

            foreach ($keys as $key) {
                if (ReportAccess::holds($business, $user, $key)) {
                    return true;
                }
            }

            return false;
        }))));
    }

    /** @param  array{document: Document, step: int, left: int}  $item @param  list<string>  $ids */
    private static function notify(Business $business, array $item, Model $owner, array $ids, string $today): void
    {
        if ($ids === []) {
            return;
        }

        $title = [];
        $body = [];

        foreach (['bn', 'en'] as $locale) {
            // Render::fill reads {word} as a placeholder; typed braces must not become one.
            $title[$locale] = strtr((string) __('documents.expiry.notice.'.($item['step'] === 0 ? 'ended_title' : 'soon_title'), [], $locale), '{}', '()');
            $body[$locale] = strtr(self::line($item, $owner, $locale), '{}', '()');
        }

        $document = $item['document'];

        Notify::send($business, $ids, $item['step'] === 0 ? 'document.expired' : 'document.expiring', [
            'title' => $title,
            'body' => $body,
            '_dedupe' => $document->getKey().':'.$document->expires_on->format('Y-m-d').':'.$item['step'],
            '_push_dedupe' => $business->getKey().':documents:'.$today,
            '_subject_type' => 'document',
            '_subject_id' => (string) $document->getKey(),
        ], route('panel.documents.show', ['document' => $document, 'business' => $business->getKey()], false));
    }

    /** "ট্রেড লাইসেন্স ২০২৬ (রহিম স্টোর): মেয়াদ শেষ ৩০-০৬-২০২৭, আর ৭ দিন বাকি।" */
    private static function line(array $item, Model $owner, string $locale): string
    {
        $key = match (true) {
            $item['left'] < 0 => 'ended',
            $item['left'] === 0 => 'today',
            default => 'soon',
        };

        // Batch 34: a notice of a home, a landlord or a personal assistant names no paper and nobody; the page behind it does.
        $quiet = Home::isPrivate((string) $item['document']->business_id) ? 'home_' : '';

        return (string) __('documents.expiry.notice.'.$quiet.$key, [
            'paper' => $item['document']->displayTitle($locale),
            'owner' => $owner instanceof Business ? (string) $owner->name : DocumentOwners::label($owner),
            'date' => Render::digits($item['document']->expires_on->format('d-m-Y'), $locale),
            'days' => Render::digits((string) abs($item['left']), $locale),
        ], $locale);
    }

    /** One mail a day per person with an address, about the papers that person may see. @param  array<string, User>  $people */
    private static function email(Business $business, array $sent, array $people): int
    {
        $count = 0;
        $max = max(1, (int) DocumentSettings::get('email_max_papers'));

        foreach ($people as $userId => $user) {
            $mine = array_values(array_filter($sent, fn ($i) => in_array((string) $userId, $i['ids'], true)));

            if ($mine === [] || blank($user->email)) {
                continue;
            }

            $locale = $user->locale === 'en' ? 'en' : 'bn';
            $lines = array_map(fn ($i) => '- '.self::line($i, $i['owner'], $locale), array_slice($mine, 0, $max));

            if (count($mine) > $max) {
                $lines[] = __('documents.expiry.mail.more', ['n' => Render::digits((string) (count($mine) - $max), $locale)], $locale);
            }

            $text = __('documents.expiry.mail.intro', ['business' => $business->name], $locale)."\n\n".implode("\n", $lines)
                ."\n\n".__('documents.expiry.mail.open', ['url' => route('panel.documents.expiry', ['business' => $business->getKey()])], $locale)
                ."\n".__('documents.expiry.mail.stop', [], $locale);
            $subject = (string) __('documents.expiry.mail.subject', ['business' => $business->name], $locale);

            try {
                Mail::raw($text, fn ($message) => $message->to($user->email)->subject($subject));
            } catch (Throwable $e) {
                Log::warning('documents.expiry mail failed', ['user_id' => $userId, 'error' => $e->getMessage()]);

                continue;
            }

            $count++;
            foreach ($mine as $i) {
                $i['row']->forceFill(['emails' => $i['row']->emails + 1])->save();
            }
        }

        return $count;
    }

    /** One SMS a day to the owner, from the business's own SMS balance. */
    private static function sms(Business $business, array $sent): bool
    {
        $owner = User::query()->find($business->owner_id);

        if ($owner === null || blank($owner->mobile)) {
            return false;
        }

        $locale = $owner->locale === 'en' ? 'en' : 'bn';
        $max = max(1, (int) DocumentSettings::get('sms_max_papers'));
        $names = array_map(fn ($i) => __('documents.expiry.sms.'.($i['left'] < 0 ? 'ended' : 'soon'), [
            'paper' => Home::isPrivate($business) ? (string) __('documents.expiry.sms.home_paper', [], $locale) : $i['document']->displayTitle($locale),
            'date' => Render::digits($i['document']->expires_on->format('d-m-Y'), $locale),
        ], $locale), array_slice($sent, 0, $max));
        $body = implode(' ', $names);

        if (count($sent) > $max) {
            $body .= ' '.__('documents.expiry.sms.more', ['n' => Render::digits((string) (count($sent) - $max), $locale)], $locale);
        }

        $status = 'failed';
        $messageId = null;

        try {
            $message = BusinessSms::send($business, (string) $owner->mobile, $body, 'document_expiry');
            $messageId = $message->getKey();
            $status = match ($message->status) {
                SmsMessage::NO_BALANCE => 'no_balance',
                SmsMessage::FAILED => 'failed',
                default => 'sent',
            };
        } catch (Throwable $e) {
            Log::warning('documents.expiry sms failed', ['business_id' => $business->getKey(), 'error' => $e->getMessage()]);
        }

        foreach ($sent as $i) {
            $i['row']->forceFill(['sms_status' => $status, 'sms_message_id' => $messageId])->save();
        }

        return $status === 'sent';
    }
}
