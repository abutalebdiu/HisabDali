<?php

namespace App\Modules\Ledger\Support;

use RuntimeException;

/**
 * Why the posting service refused a request (SRS R1 Part 2b M13.11 §10).
 * One class with a reason instead of one class per case; the caller maps
 * the reason to its API error:
 *
 *  - user-facing:  period_locked → PERIOD_LOCKED, business_suspended →
 *    BUSINESS_SUSPENDED, already_reversed / reversal_of_reversal /
 *    not_original → INVALID_TRANSITION, reason_required, future_date;
 *  - bugs in the caller (SERVER_ERROR with NTF-10, isBug() true):
 *    unbalanced, conflict, account_missing, foreign_reference,
 *    party_required, bad_amount, bad_line, too_few_lines, too_many_lines,
 *    bad_source.
 *
 * message() gives the Bangla or English text from lang "ledger.posting.*".
 */
class PostingException extends RuntimeException
{
    public const PERIOD_LOCKED = 'period_locked';

    /** A month of a mess that is finished (M54.05, batch 51). */
    public const MONTH_CLOSED = 'month_closed';

    public const BUSINESS_SUSPENDED = 'business_suspended';

    public const FUTURE_DATE = 'future_date';

    public const UNBALANCED = 'unbalanced';

    public const CONFLICT = 'conflict';

    public const ACCOUNT_MISSING = 'account_missing';

    public const FOREIGN_REFERENCE = 'foreign_reference';

    public const PARTY_REQUIRED = 'party_required';

    public const BAD_AMOUNT = 'bad_amount';

    public const BAD_LINE = 'bad_line';

    public const TOO_FEW_LINES = 'too_few_lines';

    public const TOO_MANY_LINES = 'too_many_lines';

    public const BAD_SOURCE = 'bad_source';

    public const ALREADY_REVERSED = 'already_reversed';

    public const REVERSAL_OF_REVERSAL = 'reversal_of_reversal';

    public const NOT_ORIGINAL = 'not_original';

    public const REASON_REQUIRED = 'reason_required';

    /** Reasons that mean a programming error in the calling module, not a user mistake. */
    private const BUGS = [
        self::UNBALANCED, self::CONFLICT, self::ACCOUNT_MISSING, self::FOREIGN_REFERENCE, self::PARTY_REQUIRED,
        self::BAD_AMOUNT, self::BAD_LINE, self::TOO_FEW_LINES, self::TOO_MANY_LINES, self::BAD_SOURCE,
    ];

    /** @param array<string, mixed> $context details for logs and the message (never amounts in NTF-10) */
    public function __construct(public readonly string $reason, public readonly array $context = [], string $detail = '')
    {
        parent::__construct($reason.($detail !== '' ? ': '.$detail : ''));
    }

    public function isBug(): bool
    {
        return in_array($this->reason, self::BUGS, true);
    }

    /** Text for the person, in the page language. */
    public function message(): string
    {
        // A day reads the way the pages write one: ৩০-০৬-২০২৬.
        $replace = array_map(fn ($v) => ! is_scalar($v) ? '' : (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v)
            ? \App\Support\Display::date(\Carbon\CarbonImmutable::parse((string) $v)) : (string) $v), $this->context);

        return $this->isBug()
            ? __('ledger.posting.failed', ['trace' => substr(md5($this->getMessage()), 0, 8)])
            : __('ledger.posting.'.$this->reason, $replace);
    }
}
