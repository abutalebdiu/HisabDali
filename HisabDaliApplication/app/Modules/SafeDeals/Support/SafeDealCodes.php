<?php

namespace App\Modules\SafeDeals\Support;

use App\Models\User;
use App\Modules\SafeDeals\Models\SafeDeal;
use App\Support\BanglaInput;

/**
 * M80.18 The four digits that only the buyer sees, on the own page of the
 * deal, and says when the thing is in the hand. Kept encrypted, gone when it
 * was used; wrong tries are counted outside the step, after code_tries of them
 * only a new code of the buyer helps. The way of ServiceJobs\Support\JobCodes.
 * Added by hand (batch 48).
 */
final class SafeDealCodes
{
    public static function fresh(?string $old = null): string
    {
        do {
            $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        } while ($code === $old);

        return $code;
    }

    public static function isLocked(SafeDeal $deal): bool
    {
        return $deal->code_tries >= (int) SafeDealSettings::get('code_tries');
    }

    /** Before the step, outside its transaction: a wrong one counts although nothing happens. @throws SafeDealException code_wrong, code_locked */
    public static function check(SafeDeal $deal, User $seller, string $typed): string
    {
        $code = (string) preg_replace('/\D/', '', (string) BanglaInput::digits($typed));

        if ($deal->state !== SafeDeal::PAID || $deal->way !== SafeDeal::PERSON || (string) $deal->seller_id !== (string) $seller->getKey()) {
            throw new SafeDealException('moved');
        }

        // Counted before it is looked at, in one statement: many guesses sent at the same moment are no more than code_tries. A right one sets it back.
        SafeDeal::query()->whereKey($deal->getKey())->where('code_tries', '<', (int) SafeDealSettings::get('code_tries'))->increment('code_tries') === 1 || throw new SafeDealException('code_locked', field: 'code');
        $deal->refresh();

        if ($deal->code === null || ! hash_equals((string) $deal->code, $code)) {
            throw new SafeDealException(self::isLocked($deal) ? 'code_locked' : 'code_wrong', field: 'code');
        }

        return $code;
    }
}
