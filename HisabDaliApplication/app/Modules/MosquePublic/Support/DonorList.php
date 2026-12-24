<?php

namespace App\Modules\MosquePublic\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\MosqueDonations\Support\Donations;
use App\Modules\MosquePublic\Models\MosquePublicAccount;

/**
 * M48.06 Who gave in the month, for the page that everybody can open.
 *
 * Kept with a version are ids and no names. Each time the list is shown it is
 * asked again who agreed to be named (community_people.show_name): whoever
 * did not, or took it back, is "বেনামী" from that moment on. All of these stand
 * together as one line without a number of people, so that nobody can work out
 * who it was from a single sum. What leaves this class holds no id, no mobile
 * and no address. Added by hand (batch 30).
 */
final class DonorList
{
    /** A mobile, or any long number, that somebody typed into a name. */
    private const NUMBER = '/[+(]*[0-9০-৯](?:[\s().\-]*[0-9০-৯]){5,}/u';

    /**
     * What is kept with a version: one row for a person, in no order that says
     * who gave more; the sums only when they are to be shown. null = everybody
     * who gave without a name.
     *
     * @return list<array{party_id: ?string, paisa: ?int}>
     */
    public static function read(Business $business, string $ym, bool $sums): array
    {
        $by = [];

        foreach (Donations::names($business, Months::first($ym), Months::last($ym)) as $row) {
            $by[(string) $row['party_id']] = ($by[(string) $row['party_id']] ?? 0) + (int) $row['paisa'];
        }

        ksort($by);

        return array_map(fn (string $id, int $paisa) => ['party_id' => $id === '' ? null : $id, 'paisa' => $sums ? $paisa : null], array_map(strval(...), array_keys($by)), array_values($by));
    }

    /**
     * The list as it may be shown now, by name.
     *
     * @return array{named: list<array{name: string, paisa: ?int}>, others: bool, others_paisa: ?int}
     */
    public static function show(MosquePublicAccount $account): array
    {
        $rows = $account->show_donors ? (array) $account->donors : [];
        $names = self::agreed($account, array_values(array_filter(array_column($rows, 'party_id'))));
        $out = ['named' => [], 'others' => false, 'others_paisa' => null];

        foreach ($rows as $row) {
            $paisa = $account->show_sums && $row['paisa'] !== null ? (int) $row['paisa'] : null;
            $name = $names[(string) $row['party_id']] ?? '';

            if ($name !== '') {
                $out['named'][] = ['name' => $name, 'paisa' => $paisa];

                continue;
            }

            $out['others'] = true;
            $paisa === null || $out['others_paisa'] = ($out['others_paisa'] ?? 0) + $paisa;
        }

        usort($out['named'], fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        return $out;
    }

    /** Without the numbers somebody may have typed into it. */
    public static function clean(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace(self::NUMBER, ' ', $name)), " \t\n,;:()-");
    }

    /** Only who agrees at this moment. @param list<string> $ids @return array<string, string> party => name */
    private static function agreed(MosquePublicAccount $account, array $ids): array
    {
        return $ids === [] ? [] : CommunityPerson::query()->withoutGlobalScope('business')->with('party:id,business_id,name')
            ->where('business_id', $account->business_id)->whereIn('party_id', $ids)->where('show_name', true)->where('nameless', false)->get()
            ->mapWithKeys(fn (CommunityPerson $row) => [(string) $row->party_id => $row->party === null ? '' : self::clean((string) $row->party->name)])->all();
    }
}
