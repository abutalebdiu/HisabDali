<?php

namespace App\Modules\FlatNotices\Support;

use App\Models\Business;
use App\Modules\FlatNotices\Models\FlatMessage;
use App\Modules\FlatNotices\Models\FlatNotice;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M50.05 SMS to the people of a building, paid from the SMS its association
 * bought (M22). Only to who agreed (the tick at the flat), in the hours of the
 * day, one for a person even with three flats, and of one thing one a day;
 * after somebody saw how many SMS it takes and said yes. The row in
 * flat_messages is taken before the message goes, so nobody gets it twice. No
 * sum and no name stands in the change log. Added by hand (batch 31).
 */
final class BuildingSms
{
    /** What a person owes stands in these, so the list of SMS hides them from who may not see charges. */
    public const DUES = 'flat_dues';

    public const NOTICE = 'flat_notice';

    /** People who own or rent a flat now, once each, by name of the flat. @return Collection<string, object{party: Party, sms_ok: bool, flats: list<string>, kinds: list<string>}> party id => row */
    public static function people(Business $business, ?Closure $which = null): Collection
    {
        return Flats::people($business)->when($which !== null, fn (Collection $c) => $c->filter($which))->groupBy(fn (object $r) => (string) $r->party->getKey())
            ->map(fn (Collection $own) => (object) ['party' => $own->first()->party, 'sms_ok' => $own->contains(fn (object $r) => $r->sms_ok), 'flats' => $own->map(fn (object $r) => $r->flat->label())->unique()->values()->all(), 'kinds' => $own->pluck('kind')->unique()->values()->all()]);
    }

    /**
     * Who of these can get one now, and what it takes from the balance.
     *
     * @param  Collection<array-key, object{party: Party, sms_ok: bool, body: string}>  $rows
     * @param  list<string>|null  $pick  ids of parties; null = everybody who can
     * @return array{ready: list<array{party: Party, body: string}>, blocks: array<string, ?string>, preview: array{count: int, segments: int, balance: int, enough: bool}}
     */
    public static function plan(Business $business, string $kind, string $ref, Collection $rows, ?array $pick = null): array
    {
        $told = self::told($business, $kind, $ref);
        [$ready, $blocks] = [[], []];
        // One telephone gets it once, also when the other one of the house is looked at in a second press.
        $mobiles = $kind === FlatMessage::DUES || $told === [] ? [] : Party::query()->withoutGlobalScope('business')->whereIn('id', array_keys($told))->pluck('mobile')->map(fn ($m) => BusinessSms::normalizeMobile($m))->filter()->flip()->map(fn () => true)->all();

        foreach ($rows as $row) {
            $id = (string) $row->party->getKey();
            $mobile = BusinessSms::normalizeMobile($row->party->mobile);
            $blocks[$id] = match (true) {
                ! $row->sms_ok => 'not_agreed',
                $mobile === null || ! $row->party->canGetSms() => 'no_mobile',
                isset($told[$id]) => 'told',
                // Husband and wife with one telephone; what each one owes stays two messages.
                $kind !== FlatMessage::DUES && isset($mobiles[$mobile]) => 'same_mobile',
                default => null,
            };

            if ($blocks[$id] === null && ($pick === null || in_array($id, $pick, true)) && count($ready) < (int) FlatSettings::get('sms_max')) {
                $mobiles[$mobile] = true;
                $ready[] = ['party' => $row->party, 'body' => $row->body];
            }
        }

        return ['ready' => $ready, 'blocks' => $blocks, 'preview' => BusinessSms::preview($business, array_map(fn (array $r) => [(string) $r['party']->mobile, $r['body']], $ready))];
    }

    /**
     * Send what plan() showed.
     *
     * @param  array{ready: list<array{party: Party, body: string}>, preview: array<string, mixed>}  $plan
     * @return array{sent: int, failed: int, empty: bool}
     *
     * @throws FlatException sms_hours, sms_nobody, sms_balance
     */
    public static function send(Business $business, string $kind, string $ref, array $plan, ?string $userId, bool $monthly = false): array
    {
        [$from, $until] = (array) FlatSettings::get('sms_hours');
        self::open() || throw self::no('sms_hours', ['from' => Display::number($from), 'until' => Display::number($until)]);
        $plan['ready'] === [] && throw self::no('sms_nobody');
        $monthly || $plan['preview']['enough'] || throw self::no('sms_balance');
        $done = ['sent' => 0, 'failed' => 0, 'empty' => false];
        // Who gets a notice for flats that owe is somebody who owes: it stands in the list of SMS as one about dues.
        $dues = $kind === FlatMessage::DUES || ($kind === FlatMessage::NOTICE && FlatNotice::query()->withoutGlobalScope('business')->whereKey($ref)->value('audience') === FlatNotice::OWING);

        foreach ($plan['ready'] as ['party' => $party, 'body' => $body]) {
            $id = (new FlatMessage)->newUniqueId();

            // Only the press that took the row sends it.
            if (FlatMessage::query()->withoutGlobalScope('business')->toBase()->insertOrIgnore(['id' => $id, 'business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'kind' => $kind, 'ref_id' => $ref, 'day' => FlatSettings::today(), 'monthly' => $monthly, 'state' => FlatMessage::SENDING, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]) !== 1) {
                continue;
            }

            $row = FlatMessage::query()->withoutGlobalScope('business')->findOrFail($id);

            try {
                $message = BusinessSms::send($business, (string) $party->mobile, $body, $dues ? self::DUES : self::NOTICE, $party, $row, $userId);
            } catch (Throwable $e) {
                Log::warning('flat_notices.sms failed', ['id' => $id, 'error' => $e->getMessage()]);
                $row->forceFill(['state' => FlatMessage::FAILED])->save();
                $done['failed']++;

                continue;
            }

            if ($message->status === SmsMessage::NO_BALANCE) {
                // Nothing went out: it can be tried again when there are SMS.
                $row->delete();
                $done['empty'] = true;

                break;
            }

            $ok = in_array($message->status, [SmsMessage::SENT, SmsMessage::DELIVERED], true);
            $row->forceFill(['state' => $ok ? FlatMessage::SENT : FlatMessage::FAILED, 'sms_message_id' => $message->getKey()])->save();
            $done[$ok ? 'sent' : 'failed']++;
        }

        $done['sent'] + $done['failed'] > 0 && Audit::record('community.building.notice.sms', $business, summary: __('flat_notices.audit.sms', ['n' => Display::number($done['sent'])], 'bn'), meta: array_diff_key($done, ['empty' => 1]) + ['kind' => $kind, 'monthly' => $monthly], business: $business);

        return $done;
    }

    /** Is it an hour in which people get SMS? */
    public static function open(): bool
    {
        [$from, $until] = (array) FlatSettings::get('sms_hours');
        $hour = CarbonImmutable::now('Asia/Dhaka')->hour;

        return $hour >= $from && $hour < $until;
    }

    /** Write something in the language of the papers of the association. @param Closure(): string $do */
    public static function words(Business $business, Closure $do): string
    {
        $was = app()->getLocale();
        app()->setLocale($business->setting('document_language') === 'en' ? 'en' : 'bn');

        try {
            return $do();
        } finally {
            app()->setLocale($was);
        }
    }

    /** May the reader of the list of SMS not see what a flat owes (SmsMessage::shownBody)? */
    public static function veiled(): bool
    {
        return ! Access::allows('community.building.charge.view');
    }

    /** Who had one of this today. @return array<string, true> */
    private static function told(Business $business, string $kind, string $ref): array
    {
        return FlatMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', $kind)->where('ref_id', $ref)->where('day', FlatSettings::today())->pluck('party_id')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = []): FlatException
    {
        return new FlatException($reason, $values, 'pick', 'flat_notices');
    }

    /** The owner's account is deleted and the association closed with it: who got what, the notices, and which flats owed go. The sums of the months stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('flat_messages')->whereIn('business_id', clone $closed)->delete();
        DB::table('flat_notices')->whereIn('business_id', clone $closed)->delete();
        DB::table('flat_month_accounts')->whereIn('business_id', clone $closed)->update(['owing' => DB::raw("owing - 'list'"), 'show_flats' => false, 'words' => null, 'close_reason' => null]);
    }
}
