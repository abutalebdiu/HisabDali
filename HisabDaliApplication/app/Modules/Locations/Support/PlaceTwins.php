<?php

namespace App\Modules\Locations\Support;

use App\Models\Upazila;
use Illuminate\Support\Collection;

/**
 * M03.02, M03.09 Upazilas that may be one place written twice: one of the
 * list, and one an admin added by hand in another spelling. Two of one
 * district are shown side by side when they have the same English name, the
 * same centre or nearly the same Bangla letters. It only says "maybe": an
 * admin looks and puts them together on the page "change". On the list the
 * app ships no pair is alike by these rules. Added by hand (batch 51).
 */
final class PlaceTwins
{
    /** Letters that are taken for one another. */
    private const SAME = [
        "\u{09A1}\u{09BC}" => 'র', "\u{09A2}\u{09BC}" => 'র', "\u{09DC}" => 'র', "\u{09DD}" => 'র', "\u{09AF}\u{09BC}" => 'য', "\u{09DF}" => 'য', 'জ' => 'য',
        'ী' => 'ি', 'ূ' => 'ু', 'ঈ' => 'ই', 'ঊ' => 'উ', 'ণ' => 'ন', 'ঞ' => 'ন', 'ষ' => 'স', 'শ' => 'স', 'ৎ' => 'ত', 'ং' => 'ঙ', 'ঃ' => '', 'ঁ' => '', '্' => '', 'ো' => '',
    ];

    /**
     * Active upazilas of one district, or of the whole country, that may be the same. "from" is the one to put into "to":
     * the one without a code of the list, else the younger one.
     *
     * @return Collection<int, array{from: Upazila, to: Upazila, why: list<string>}>
     */
    public static function pairs(?string $districtId = null): Collection
    {
        $out = collect();
        $all = Upazila::query()->active()->where('type', 'upazila')->when($districtId !== null, fn ($q) => $q->where('district_id', $districtId))
            ->with('district')->orderByRaw('geo_code is null')->orderBy('created_at')->orderBy('id')->get();

        foreach ($all->groupBy('district_id') as $some) {
            foreach ($some->values() as $i => $to) {
                foreach ($some->values()->slice($i + 1) as $from) {
                    $why = self::alike(self::facts($to), self::facts($from));
                    $why === [] || $out->push(['from' => $from, 'to' => $to, 'why' => $why]);
                }
            }
        }

        return $out;
    }

    /**
     * Why two places of one district may be the same: "english", "centre", "letters"; [] when nothing says so.
     *
     * @param  array{0: string, 1: ?string, 2: mixed, 3: mixed}  $a  Bangla name, English name, lat, lng
     * @param  array{0: string, 1: ?string, 2: mixed, 3: mixed}  $b
     * @return list<string>
     */
    public static function alike(array $a, array $b): array
    {
        $why = [];
        $en = fn (?string $s) => preg_replace('/\b(upazila|sadar)\b|[^a-z]/', '', mb_strtolower((string) $s));

        // "Tangail" beside "Tangail Sadar" is one; so is the same word with other spaces.
        $en($a[1]) !== '' && $en($a[1]) === $en($b[1]) && $why[] = 'english';

        if ($a[2] !== null && $b[2] !== null && $a[3] !== null && $b[3] !== null
            && max(abs((float) $a[2] - (float) $b[2]), abs((float) $a[3] - (float) $b[3])) < (float) config('hisabdali.locations.twin_degrees', 0.005)) {
            $why[] = 'centre';
        }

        $bare = fn (string $s) => self::fold((string) preg_replace('/\s*সদর\s*$/u', '', $s));
        ($bare($a[0]) !== '' && $bare($a[0]) === $bare($b[0]) || self::oneApart(self::fold($a[0]), self::fold($b[0]))) && $why[] = 'letters';

        return $why;
    }

    /** @return array{0: string, 1: ?string, 2: mixed, 3: mixed} */
    private static function facts(Upazila $u): array
    {
        return [(string) $u->name_bn, $u->name_en, $u->lat, $u->lng];
    }

    private static function fold(string $name): string
    {
        return (string) preg_replace('/[^\p{Bengali}]+/u', '', strtr($name, self::SAME));
    }

    /** At most one letter more, less or other, in names of four letters and more. */
    private static function oneApart(string $a, string $b): bool
    {
        [$x, $y] = [mb_str_split($a), mb_str_split($b)];

        if (count($x) > count($y)) {
            [$x, $y] = [$y, $x];
        }

        if (count($x) < 4 || count($y) - count($x) > 1) {
            return false;
        }

        for ($i = 0; $i < count($x) && $x[$i] === $y[$i]; $i++);
        $skip = count($y) === count($x) ? 1 : 0;

        return array_slice($x, $i + $skip) === array_slice($y, $i + 1);
    }
}
