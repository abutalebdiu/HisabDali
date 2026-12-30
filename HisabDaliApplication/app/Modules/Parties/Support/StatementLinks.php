<?php

namespace App\Modules\Parties\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Models\PartyReminderLog;
use App\Modules\Parties\Models\PartyStatementLink;
use App\Modules\Sms\Models\SmsMessage;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * M10.05 The link in a statement SMS (monthly_statement.channel = link): a
 * page with the account of that one party, without a login. Short, because an
 * SMS is paid by its letters: /h/ and 11 letters of 57 (over 64 bits, only
 * hashed here and in the SMS log). It works for statement_link.days, and not
 * at all once the owner switches the link off, the party is archived, says no
 * to SMS or gets another mobile number (Party::booted), the business is not
 * active, or somebody presses "stop". The page never says why.
 *
 * Only writer of party_statement_links. Added by hand (batch 50).
 */
final class StatementLinks
{
    /** Letters nobody mixes up when typing them from a phone. */
    private const LETTERS = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const LENGTH = 11;

    /** What stands in the preview, and stays in the SMS log, in place of the code: as many letters. */
    public const COVER = 'xxxxxxxxxxx';

    /** Has the owner chosen that a statement goes with a link? */
    public static function on(Business $business): bool
    {
        return PartiesSettings::statement($business)['channel'] === 'link';
    }

    /** The address as it goes in the SMS; without a code the one for counting the letters. */
    public static function url(string $code = self::COVER): string
    {
        return route('party_statement.short', $code);
    }

    /** The text of a statement for the preview: with a link of the same length where one will go. */
    public static function sample(Business $business, int $due, DateTimeInterface $date): string
    {
        return PartySms::monthlyText($business, $due, $date, self::on($business) ? self::url() : null);
    }

    /** Sends a statement: with a link of its own when the owner has chosen so, else the short text. */
    public static function send(Business $business, Party $party, int $due, DateTimeInterface $date, string $kind, ?string $userId, ?string $oldest): PartyReminderLog
    {
        $deliver = fn (string $body) => PartySms::deliver($business, $party, $body, $kind, 'statement', null, $userId, $due, $oldest);

        if (! self::on($business) || ! $party->canGetSms()) {
            return $deliver(PartySms::monthlyText($business, $due, $date));
        }

        [$link, $code] = self::make($party, $userId);
        $log = $deliver(PartySms::monthlyText($business, $due, $date, self::url($code)));

        // Nobody has a link of an SMS that did not go.
        $log->wentOut() || $link->delete();

        // Whoever may read the SMS log may not open the account with it.
        if ($log->sms_message_id !== null && ($sms = SmsMessage::withoutGlobalScope('business')->find($log->sms_message_id)) !== null) {
            $sms->forceFill(['body' => str_replace($code, self::COVER, $sms->body)])->save();
        }

        return $log;
    }

    /** @return array{0: PartyStatementLink, 1: string} the row and the code, which is told only here */
    public static function make(Party $party, ?string $userId): array
    {
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        }

        $link = new PartyStatementLink;
        $link->forceFill(['business_id' => $party->business_id, 'party_id' => $party->getKey(), 'code_hash' => self::hash($code), 'expires_at' => now()->addDays((int) PartiesSettings::get('statement_link.days')), 'created_by' => $userId])->save();

        return [$link, $code];
    }

    /**
     * What the page shows, or null: every reason is the same page.
     *
     * @return array{business: Business, party: Party, until: \Carbon\CarbonInterface, from: string, to: string, opening: int, net: int, rows: list<array<string, mixed>>}|null
     */
    public static function open(string $code): ?array
    {
        $link = PartyStatementLink::withoutGlobalScope('business')->live()->where('code_hash', self::hash($code))->with(['party', 'owningBusiness'])->first();
        [$party, $business] = [$link?->party, $link?->owningBusiness];

        if ($party === null || $business === null || $business->status !== 'active' || $party->status !== Party::ACTIVE || $party->sms_opt_out || ! self::on($business)) {
            return null;
        }

        $to = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $from = CarbonImmutable::parse($to)->subDays((int) PartiesSettings::get('statement_link.shows_days'))->toDateString();

        return ['business' => $business, 'party' => $party, 'until' => $link->expires_at, 'from' => $from, 'to' => $to]
            + PartyStatement::of((string) $business->getKey(), (string) $party->getKey(), $from, $to, (int) PartiesSettings::get('statement_link.rows'));
    }

    /** The last day a link of this party still works, or null. */
    public static function until(Party $party): ?Carbon
    {
        $at = PartyStatementLink::withoutGlobalScope('business')->live()->where('party_id', $party->getKey())->max('expires_at');

        return $at === null ? null : Carbon::parse($at, 'UTC');
    }

    /** @return int links that worked until now */
    public static function stop(Party $party): int
    {
        return PartyStatementLink::withoutGlobalScope('business')->live()->where('party_id', $party->getKey())->update(['stopped_at' => now(), 'updated_at' => now()]);
    }

    /** The owner switched the link off: none of the old ones comes back when he switches it on again. */
    public static function stopAll(Business $business): int
    {
        return PartyStatementLink::withoutGlobalScope('business')->live()->where('business_id', $business->getKey())->update(['stopped_at' => now(), 'updated_at' => now()]);
    }

    /** The job of the night: links that are over are nobody's use. */
    public static function purge(): int
    {
        return PartyStatementLink::withoutGlobalScope('business')->where(fn ($q) => $q->where('expires_at', '<=', now())->orWhereNotNull('stopped_at'))->delete();
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
