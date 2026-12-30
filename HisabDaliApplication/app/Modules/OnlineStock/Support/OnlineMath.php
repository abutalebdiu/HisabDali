<?php

namespace App\Modules\OnlineStock\Support;

/**
 * M09.05 The sums of online stock. Plain PHP, whole numbers in thousandths
 * of the item's base unit, no database, so every rule can be tested on its
 * own. Added by hand (batch 11).
 *
 * Plan/02 "Stock rule": what a store holds = open + given to online (still
 * free) + reserved for orders; goods on the way are in their own store
 * (Transit) and are not counted here.
 *
 *  - fixed: the owner set a quantity apart. It shrinks when an order takes
 *    from it and is no longer for the shop counter;
 *  - shared: online may sell whatever is open, less what is kept back for
 *    the shop; the counter may sell everything that is not reserved;
 *  - off: nothing online.
 */
final class OnlineMath
{
    public const OFF = 'off';

    public const FIXED = 'fixed';

    public const SHARED = 'shared';

    /**
     * @return array{on_hand: int, reserved: int, online: int, open: int, short: int}
     *                                                                                online: an order may still take; open: the shop may sell; short: reserved beyond what is there
     */
    public static function split(int $onHand, int $reserved, string $mode, int $given = 0, int $safety = 0, int $expired = 0): array
    {
        $reserved = max(0, $reserved);
        $left = $onHand - $reserved;
        // Batch 51: what is out of date lies in the store, but no order can take it.
        $good = $left - max(0, $expired);
        $given = $mode === self::FIXED ? max(0, $given) : 0;

        return [
            'on_hand' => $onHand,
            'reserved' => $reserved,
            'online' => match ($mode) {
                self::FIXED => min($given, max(0, $good)),
                self::SHARED => max(0, $good - max(0, $safety)),
                default => 0,
            },
            'open' => max(0, $left - $given),
            'short' => max(0, $reserved - max(0, $onHand)),
        ];
    }

    /** The quantity given to online after the store fell to $onHand: never more than what is left beside the reserved goods. */
    public static function givenAfter(int $onHand, int $reserved, int $given): int
    {
        return min(max(0, $given), max(0, $onHand - max(0, $reserved)));
    }

    /**
     * Which reservations are short, the newest order first (the oldest order
     * keeps its goods).
     *
     * @param  array<string, int>  $quantities  id => reserved quantity, oldest first
     * @return array<string, int> id => short quantity (0 = covered)
     */
    public static function spreadShort(array $quantities, int $onHand): array
    {
        $left = max(0, $onHand);
        $out = [];

        foreach ($quantities as $id => $qty) {
            $covered = min($qty, $left);
            $out[$id] = $qty - $covered;
            $left -= $covered;
        }

        return $out;
    }

    /**
     * May the shop take $qty out of a store that holds $onHand?
     *
     * @param  string  $rule  refuse: only open stock; free: also what is given to online but not reserved; allow: always
     * @return string|null null = yes; "given" or "reserved" = what stands in the way
     */
    public static function blocks(int $qty, int $onHand, int $reserved, int $given, string $rule): ?string
    {
        $reserved = max(0, $reserved);
        $given = max(0, $given);

        if ($rule === 'allow' || $reserved + $given === 0 || $qty <= $onHand - $reserved - $given) {
            return null;
        }

        if ($qty <= $onHand - $reserved) {
            return $rule === 'free' ? null : 'given';
        }

        // Only the part that is there is protected: with nothing reserved the plain stock rule answers.
        return $reserved === 0 ? ($rule === 'free' ? null : 'given') : 'reserved';
    }
}
