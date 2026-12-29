<?php

namespace App\Modules\BrickSeasons\Support;

use App\Models\Business;
use App\Modules\BrickDadons\Support\Sardars;
use App\Modules\WorkWages\Support\People;
use App\Modules\WorkWages\Support\Trades;

/**
 * M72.01 By whom bricks were made, loaded or taken out: a sardar with his
 * team (a supplier, also without HR), or somebody of the staff while HR
 * (M79) is on. Nobody else is offered, and the people of a sardar are never
 * named. Added by hand (batch 42).
 */
final class Hands
{
    /** Sardars first, then the staff. @return array<string, string> party id => name */
    public static function options(Business $b): array
    {
        return array_map(fn (string $name) => (string) __('brick_seasons.sardar_name', ['name' => $name]), Sardars::options($b)) + People::options($b, Trades::BRICK);
    }

    /** @return array{party_id: ?string, contract: bool} @throws BrickException person */
    public static function pick(Business $b, ?string $partyId): array
    {
        if (blank($partyId)) {
            return ['party_id' => null, 'contract' => false];
        }

        $id = strtolower((string) $partyId);

        return match (true) {
            isset(Sardars::options($b)[$id]) => ['party_id' => $id, 'contract' => true],
            isset(People::options($b, Trades::BRICK)[$id]) => ['party_id' => $id, 'contract' => false],
            default => throw Seasons::no('person', [], 'party_id'),
        };
    }
}
