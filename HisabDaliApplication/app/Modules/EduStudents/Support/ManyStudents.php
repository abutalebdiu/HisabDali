<?php

namespace App\Modules\EduStudents\Support;

use App\Models\Business;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\EduStudents\Models\EduGroup;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\Parties\Models\Party;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Ramsey\Uuid\Uuid;

/**
 * M73.01, M74.02 A class typed or pasted out of Excel, one student in a line:
 * name, roll, guardian, mobile. Read and shown first; saving takes the lines
 * that are clear and leaves the others to be mended. One mobile is one
 * guardian, so brothers and sisters may stand in two lines. The way of
 * CommunityPeople\Support\ManyPeople. Added by hand (batch 43).
 */
final class ManyStudents
{
    /** States that are saved: new guardian, one who is known already. */
    public const GOOD = ['new', 'known'];

    /** There already: nothing to do and nothing to mend. */
    public const DONE = ['there', 'twice'];

    /**
     * state: new; known (the guardian is written already); there (the same
     * name with the same guardian is a student now); twice (the same line
     * further up); other_name, twice_name,
     * roll_used, bad_name, bad_roll, bad_mobile, no_guardian: to be mended.
     *
     * @return list<array{line: int, text: string, name: string, roll: ?int, guardian: string, mobile: ?string, state: string, other: ?string}>
     *
     * @throws EduException many
     */
    public static function read(Business $business, EduGroup $group, ?int $year, string $text): array
    {
        $rows = [];

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line, " \r\n");
            trim((string) BanglaInput::text(str_replace("\t", ' ', $line)), ' ,;|') === '' || $rows[] = self::split($line) + ['line' => count($rows) + 1, 'text' => $line];
        }

        $max = (int) EduSettings::get('bulk_max');
        count($rows) > $max && throw new EduException('many', ['n' => EduSettings::num($max)], 'people');
        $wrong = Validator::make(['r' => $rows], ['r.*.name' => ['required', ...FieldRules::personName()], 'r.*.guardian' => ['nullable', ...FieldRules::personName()], 'r.*.mobile' => ['nullable', ...FieldRules::mobile()]])->errors();
        $byMobile = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereIn('mobile', array_values(array_unique(array_filter(array_column($rows, 'mobile')))))->get()->keyBy('mobile');
        $here = Students::query($business, $group->house)->whereNull('left_on')->with('party')->limit((int) EduSettings::get('search_max'))->get();
        $names = $here->groupBy(fn (EduStudent $s) => People::flat((string) $s->name));
        $guardians = $here->filter(fn (EduStudent $s) => $s->party?->mobile === null)->mapWithKeys(fn (EduStudent $s) => [People::flat((string) $s->party?->name) => true]);
        $rolls = Students::inGroup($business, $group->house, (string) $group->getKey())->filter(fn ($e) => $e->roll !== null && $e->year === $year)->mapWithKeys(fn ($e) => [$e->roll => true])->all();
        [$seen, $lines] = [[], []];

        foreach ($rows as $i => &$row) {
            $known = $row['mobile'] === null ? null : ($byMobile->get($row['mobile'])?->name ?? $seen[$row['mobile']] ?? null);
            $flat = People::flat($row['name']);
            $row['other'] = $known;
            $line = $flat.'|'.($row['mobile'] ?? People::flat($row['guardian']));
            $row['state'] = match (true) {
                $wrong->has("r.$i.name") || $wrong->has("r.$i.guardian") => 'bad_name',
                $row['bad_roll'] => 'bad_roll',
                $wrong->has("r.$i.mobile") => 'bad_mobile',
                $row['guardian'] === '' => 'no_guardian',
                $names->get($flat, collect())->contains(fn (EduStudent $s) => $row['mobile'] !== null ? $s->party?->mobile === $row['mobile'] : People::flat((string) $s->party?->name) === People::flat($row['guardian'])) => 'there',
                isset($lines[$line]) => 'twice',
                $known !== null && People::flat((string) $known) !== People::flat($row['guardian']) => 'other_name',
                $known === null && isset($guardians[People::flat($row['guardian'])]) => 'twice_name',
                $row['roll'] !== null && isset($rolls[$row['roll']]) => 'roll_used',
                $known !== null => 'known',
                default => 'new',
            };

            if (in_array($row['state'], self::GOOD, true)) {
                $lines[$line] = true;
                $row['roll'] !== null && $rolls[$row['roll']] = true;
                $row['mobile'] !== null ? $seen[$row['mobile']] ??= $row['guardian'] : $guardians[People::flat($row['guardian'])] = true;
            }

            unset($row['bad_roll']);
        }

        return $rows;
    }

    /**
     * Saves the lines that are clear. The office has said that it holds the
     * signed papers: one yes to keeping the data for each; SMS only when that
     * is on every paper too.
     *
     * @return array{added: int, left: string} what is left is the text to mend
     *
     * @throws EduException many, full and what Students::admit() refuses
     */
    public static function save(Business $business, EduGroup $group, ?int $year, string $text, string $relation, string $on, bool $sms, bool $over, string $formKey, string $userId): array
    {
        return DB::transaction(function () use ($business, $group, $year, $text, $relation, $on, $sms, $over, $formKey, $userId) {
            EduSettings::lock($business, $group->house);
            [$added, $left, $times] = [0, [], []];
            $rows = self::read($business, $group, $year, $text);

            // Each line has its own key: the form sent twice changes nothing and asks nothing.
            foreach ($rows as &$row) {
                $times[$row['text']] = ($times[$row['text']] ?? 0) + 1;
                $row['key'] = Uuid::uuid5($formKey, $row['text'].'#'.$times[$row['text']])->toString();
            }

            unset($row);
            $done = Students::query($business, $group->house)->whereIn('form_key', array_column($rows, 'key'))->pluck('form_key')->flip();

            foreach ($rows as $row) {
                if ($done->has($row['key']) || in_array($row['state'], self::DONE, true)) {
                    continue;
                }

                if (! in_array($row['state'], self::GOOD, true)) {
                    $left[] = $row['text'];

                    continue;
                }

                Students::admit($business, $group->house, [
                    'name' => $row['name'], 'relation' => $relation, 'guardian_name' => $row['guardian'], 'guardian_mobile' => $row['mobile'], 'groups' => [(string) $group->getKey()], 'roll' => $row['roll'], 'year' => $year,
                    'on' => $on, 'over' => $over, 'consent' => ['how' => 'paper', 'sms' => $sms && $row['mobile'] !== null], 'form_key' => $row['key'],
                ], $userId);
                $added++;
            }

            return ['added' => $added, 'left' => implode("\n", $left)];
        });
    }

    /** "১. রাফি হাসান, ১২, মোঃ করিম, ০১৭১১-০০০৪৬১", also with tabs, semicolons or |. @return array{name: string, roll: ?int, bad_roll: bool, guardian: string, mobile: ?string} */
    private static function split(string $line): array
    {
        // The number of a paper list in front of the name.
        $line = (string) preg_replace('/^\s*[0-9০-৯]{1,4}\s*(?:[.)।]\s*|\t)(?=\s*\p{L})/u', '', $line);
        $parts = array_map(fn (string $p) => trim((string) BanglaInput::text($p)), preg_split('/[,;|\t]/u', $line) ?: []);
        [$words, $roll, $mobile, $bad] = [[], null, null, false];

        foreach ($parts as $part) {
            $digits = (string) preg_replace('/[\s\-().+]+/', '', (string) BanglaInput::digits($part));

            if ($part === '') {
                continue;
            }

            if (ctype_digit($digits)) {
                if (strlen($digits) >= 9) {
                    // A sheet drops the zero in front.
                    $mobile ??= (string) BanglaInput::mobile(preg_match('/^1\d{9}$/', $digits) ? '0'.$digits : $digits);
                } elseif ($roll === null) {
                    $roll = (int) $digits;
                    $bad = $roll < 1 || $roll > (int) EduSettings::get('roll_max');
                } else {
                    $bad = true;
                }
            } else {
                $words[] = (string) People::cleanName($part);
            }
        }

        return ['name' => $words[0] ?? '', 'roll' => $roll, 'bad_roll' => $bad, 'guardian' => $words[1] ?? '', 'mobile' => $mobile];
    }
}
