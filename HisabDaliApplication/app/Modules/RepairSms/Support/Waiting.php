<?php

namespace App\Modules\RepairSms\Support;

use App\Models\Business;
use App\Modules\Repairs\Models\RepairTicket;
use App\Modules\Repairs\Support\RepairMoney;
use App\Modules\RepairSms\Models\RepairMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * M63.03 Whom to tell: things that are ready now and whose customers have not
 * been told, worked out from the tickets as they are at this moment. A ticket
 * is told once. For a thing that could not be repaired no SMS goes by itself:
 * that is said by a person. The page and the job of the SMS read the same
 * list. Added by hand (batch 38).
 */
final class Waiting
{
    /** @return Collection<int, WaitingItem> */
    public static function of(Business $business, ?int $limit = null): Collection
    {
        $set = ReadySettings::of($business);
        $tickets = self::ready($business)->with('party')->orderBy('ready_at')->orderBy('serial')->limit(1000)->get();

        if ($tickets->isEmpty()) {
            return collect();
        }

        $told = [];

        foreach (self::rows($business)->whereIn('ticket_id', $tickets->modelKeys())->get(['ticket_id', 'kind', 'state']) as $row) {
            $told[$row->ticket_id][$row->kind] = $row->state;
        }

        $list = $tickets->map(fn (RepairTicket $o) => [$o, self::kindOf($o)])->filter(fn ($p) => in_array($told[$p[0]->getKey()][$p[1]] ?? null, [null, RepairMessage::FAILED], true))->values();
        $list = $limit === null ? $list : $list->take($limit);
        $due = RepairMoney::figuresOf($business, $list->map(fn ($p) => $p[0]));
        $agreed = Consents::among($business, $list->map(fn ($p) => $p[0]->party_id)->filter()->unique()->values()->all());

        return $list->map(function ($p) use ($told, $due, $agreed, $set) {
            [$ticket, $kind] = $p;
            $item = new WaitingItem($ticket, $kind, self::days($ticket), $due[(string) $ticket->getKey()]['due'] ?? 0);
            $item->noSms = match (true) {
                (int) $set['sms'] !== 1 => 'off',
                $kind === RepairMessage::FAILED_REPAIR => 'not_fixed',
                $item->mobile() === null => 'no_mobile',
                (bool) $ticket->party->sms_opt_out => 'opted_out',
                ! ($agreed[(string) $ticket->party_id] ?? false) => 'not_agreed',
                isset($told[$ticket->getKey()][$kind]) => 'failed',
                default => null,
            };

            return $item;
        });
    }

    /** The ticket is still ready and it is still this that has to be said: asked again right before the customer is told. */
    public static function stands(WaitingItem $item, Business $business): bool
    {
        $ticket = self::ready($business)->whereKey($item->ticket->getKey())->first();

        return $ticket !== null && self::kindOf($ticket) === $item->kind;
    }

    /** @return Builder<RepairMessage> */
    public static function rows(Business $business): Builder
    {
        return RepairMessage::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    private static function ready(Business $business): Builder
    {
        return RepairTicket::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('state', RepairTicket::READY)->whereNotNull('ready_at')
            ->where('ready_at', '>', now()->subDays((int) ReadySettings::get('late_days')));
    }

    private static function kindOf(RepairTicket $ticket): string
    {
        return $ticket->failed() ? RepairMessage::FAILED_REPAIR : RepairMessage::READY;
    }

    private static function days(RepairTicket $ticket): int
    {
        return max(0, (int) $ticket->ready_at->setTimezone('Asia/Dhaka')->startOfDay()->diffInDays(ReadySettings::now()->startOfDay()));
    }
}
