<?php

namespace App\Modules\QrMessages\Support;

use App\Modules\QrMessages\Models\QrMessage;
use App\Modules\QrMessages\Models\QrMessageBlock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M35.04 Whom a business or HisabDali does not want to hear: the only writer
 * of qr_message_blocks. A block holds for the message's link, for the
 * account if there was one, and, for that business alone, for the network
 * until midnight (a mobile network is shared by many people).
 *
 * A business must not learn from it who wrote: its pages only ask about the
 * message itself (has()), never whether two messages come from the same
 * person or whether there is an account. Added by hand (batch 23).
 */
final class QrMessageBlocks
{
    /** Is this sender kept away from the business (or from everybody)? */
    public static function stops(string $businessId, ?string $userId, ?string $network, ?string $messageId = null): bool
    {
        $any = array_filter(['user_id' => $userId, 'network_hash' => $network, 'qr_message_id' => $messageId]);

        return $any !== [] && QrMessageBlock::query()->where(fn ($q) => $q->where('business_id', $businessId)->orWhereNull('business_id'))
            ->where(function ($q) use ($any) {
                foreach ($any as $column => $value) {
                    $q->orWhere($column, $value);
                }
            })->exists();
    }

    /** Did the business block from this very message? */
    public static function has(QrMessage $message): bool
    {
        return QrMessageBlock::query()->where('qr_message_id', $message->getKey())->whereNotNull('business_id')->exists();
    }

    /** Did HisabDali stop this sender from this very message? */
    public static function stopped(QrMessage $message): bool
    {
        return QrMessageBlock::query()->where('qr_message_id', $message->getKey())->whereNull('business_id')->exists();
    }

    /** @internal under the message's lock, inside QrMessages or QrMessageReports */
    public static function put(QrMessage $message, bool $support, string $byId): bool
    {
        return DB::table('qr_message_blocks')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'business_id' => $support ? null : $message->business_id, 'qr_message_id' => $message->getKey(),
            'user_id' => $message->user_id, 'network_hash' => $support ? null : $message->network_hash, 'made_by' => $byId, 'created_at' => now(),
        ]) > 0;
    }

    /** @internal as put() */
    public static function take(QrMessage $message, bool $support): bool
    {
        return QrMessageBlock::query()->where('qr_message_id', $message->getKey())->when($support, fn ($q) => $q->whereNull('business_id'), fn ($q) => $q->whereNotNull('business_id'))->delete() > 0;
    }

    /** The job of each night: networks of earlier days mean nothing any more; what holds nobody goes, and so does the business's own block once its message is gone. */
    public static function clean(string $before): void
    {
        QrMessageBlock::query()->whereNotNull('network_hash')->where('created_at', '<', $before)->update(['network_hash' => null]);
        QrMessageBlock::query()->whereNull('qr_message_id')->whereNull('network_hash')->where(fn ($q) => $q->whereNull('user_id')->orWhereNotNull('business_id'))->delete();
    }
}
