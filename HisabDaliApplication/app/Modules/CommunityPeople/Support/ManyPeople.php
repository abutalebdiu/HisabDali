<?php

namespace App\Modules\CommunityPeople\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Models\CommunityPerson;
use App\Modules\Parties\Models\Party;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Ramsey\Uuid\Uuid;

/**
 * M48.01 A list typed or pasted, one person in a line: name, mobile, village.
 * It is read and shown first; saving takes the lines that are clear and
 * leaves the others to be mended. A mobile that comes twice is one person.
 * Added by hand (batch 29).
 */
final class ManyPeople
{
    /** States that are saved. */
    public const GOOD = ['new', 'known', 'back'];

    /** States that are only told: nothing to do and nothing to mend. */
    public const DONE = ['there', 'twice'];

    /**
     * state: new; known (in M10 already); back (was on the list before);
     * there (on the list now); twice (the mobile stands further up);
     * other_name, same_name, bad_name, bad_mobile: to be mended.
     *
     * @return list<array{line: int, text: string, name: string, mobile: ?string, village: ?string, state: string, other: ?string, party_id: ?string}>
     *
     * @throws CommunityException many
     */
    public static function read(Business $business, string $kind, string $text): array
    {
        $rows = [];

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim((string) BanglaInput::text($line), " \t,;|");
            $line === '' || $rows[] = self::split($line) + ['line' => count($rows) + 1, 'text' => $line];
        }

        $max = (int) CommunitySettings::get('bulk_max');
        count($rows) > $max && throw new CommunityException('many', ['n' => Display::number($max)], 'people');
        $wrong = Validator::make(['r' => $rows], ['r.*.name' => ['required', ...FieldRules::personName()], 'r.*.mobile' => ['nullable', ...FieldRules::mobile()], 'r.*.village' => ['nullable', ...FieldRules::shortText(100)]])->errors();
        $parties = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereIn('mobile', array_values(array_unique(array_filter(array_column($rows, 'mobile')))))->get();
        $byMobile = $parties->keyBy('mobile');
        $now = PeopleList::query($business, $kind)->get();
        $former = PeopleList::query($business, $kind, true)->whereIn('parties.id', $parties->modelKeys())->pluck('parties.id')->flip();
        $nowIds = $now->keyBy(fn (Party $p) => (string) $p->getKey());
        $names = $now->groupBy(fn (Party $p) => People::flat((string) $p->name));
        [$seen, $seenNames] = [[], []];

        foreach ($rows as $i => &$row) {
            $known = $row['mobile'] === null ? null : $byMobile->get($row['mobile']);
            $flat = People::flat($row['name']);
            $twins = $names->get($flat, collect());
            $row['other'] = $known?->name;
            $row['party_id'] = $known === null ? null : (string) $known->getKey();
            $row['state'] = match (true) {
                $wrong->has("r.$i.name") || $wrong->has("r.$i.village") => 'bad_name',
                $wrong->has("r.$i.mobile") => 'bad_mobile',
                $row['mobile'] !== null && isset($seen[$row['mobile']]) => 'twice',
                $known !== null && People::flat((string) $known->name) !== $flat => 'other_name',
                $known !== null && $nowIds->has((string) $known->getKey()) => 'there',
                $known !== null && $former->has((string) $known->getKey()) => 'back',
                $known !== null => 'known',
                array_key_exists($flat, $seenNames) && ($row['mobile'] === null || $seenNames[$flat] === null),
                $twins->contains(fn (Party $p) => $row['mobile'] === null || $p->mobile === null) => 'same_name',
                default => 'new',
            };

            if (in_array($row['state'], self::GOOD, true)) {
                $seenNames[$flat] = $row['mobile'];
            }

            if ($row['mobile'] !== null && ! str_starts_with($row['state'], 'bad_')) {
                $seen[$row['mobile']] = true;
            }
        }

        return $rows;
    }

    /**
     * Saves the lines that are clear.
     *
     * @return array{added: int, left: string} what is left is the text to mend
     *
     * @throws CommunityException many
     */
    public static function save(Business $business, string $kind, string $text, ?string $since, string $formKey, string $userId): array
    {
        return DB::transaction(function () use ($business, $kind, $text, $since, $formKey, $userId) {
            People::lock($business);
            $added = 0;
            $left = [];
            $times = [];
            $rows = self::read($business, $kind, $text);

            // Each line has its own key: the form sent twice changes nothing and asks nothing.
            foreach ($rows as &$row) {
                $times[$row['text']] = ($times[$row['text']] ?? 0) + 1;
                $row['key'] = Uuid::uuid5($formKey, $row['text'].'#'.$times[$row['text']])->toString();
            }

            unset($row);
            $done = CommunityPerson::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('form_key', array_column($rows, 'key'))->pluck('form_key')->flip();

            foreach ($rows as $row) {
                if ($done->has($row['key']) || in_array($row['state'], self::DONE, true)) {
                    continue;
                }

                if (in_array($row['state'], self::GOOD, true)) {
                    People::add($business, $kind, ['party_id' => $row['party_id'], 'name' => $row['name'], 'mobile' => $row['mobile'], 'village' => $row['village'], 'since' => $since, 'form_key' => $row['key']], $userId);
                    $added++;
                } else {
                    $left[] = $row['text'];
                }
            }

            return ['added' => $added, 'left' => implode("\n", $left)];
        });
    }

    /** "১। মো: করিম, ০১৭১১-০০০৪৬১, উত্তর পাড়া", also with tabs, semicolons or only spaces between. @return array{name: string, mobile: ?string, village: ?string} */
    private static function split(string $line): array
    {
        // The number of a paper list in front of the name, never a mobile that stands first.
        $line = (string) preg_replace('/^[0-9০-৯]{1,4}\s*(?:[.)।:\-]\s*|\t|\s+(?=\p{L}))/u', '', $line);
        $parts = array_values(array_filter(array_map('trim', preg_split('/[,;|\t]+/u', $line) ?: []), fn (string $p) => $p !== ''));
        $mobile = null;
        $words = [];

        foreach ($parts as $part) {
            if ($mobile === null && self::digits($part)) {
                $mobile = $part;
            } elseif ($mobile === null && preg_match('/^(.*\D)\s*((?:\+|0|1|৮|8|০|১)[0-9০-৯\s\-]{8,})$/u', $part, $m) && self::digits($m[2])) {
                [$words[], $mobile] = [trim($m[1], " -:\t"), $m[2]];
            } else {
                $words[] = $part;
            }
        }

        if ($mobile !== null) {
            $plain = (string) preg_replace('/[\s\-]+/', '', (string) BanglaInput::digits($mobile));
            // A sheet drops the zero in front.
            $mobile = (string) BanglaInput::mobile(preg_match('/^1\d{9}$/', $plain) ? '0'.$plain : $plain);
        }

        $village = trim(implode(', ', array_slice($words, 1)));

        return ['name' => (string) People::cleanName($words[0] ?? ''), 'mobile' => $mobile, 'village' => $village === '' ? null : $village];
    }

    private static function digits(string $part): bool
    {
        return preg_match('/^\+?[0-9]{6,}$/', (string) preg_replace('/[\s\-().]+/', '', (string) BanglaInput::digits($part))) === 1;
    }
}
