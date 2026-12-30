<?php

namespace App\Modules\Locations\Support\Import;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;

/**
 * M03.05 What the admin reads of a comparison: the difference file, the file
 * of errors (both CSV with Excel's mark, so Bangla opens well), some rows of
 * each kind for the page, and for upazilas how many businesses and people
 * have the old name in their address. Added by hand (batch 50).
 */
final class PlaceReport
{
    /** @var array<string, list<array{row: int, key: string, text: string}>> */
    public array $samples = [];

    /** @var resource */
    private $diff;

    /** @var resource */
    private $errors;

    /** @var array<string, list<string>> district id => old names */
    private array $old = [];

    public function __construct(private readonly string $id)
    {
        $this->diff = tmpfile();
        $this->errors = tmpfile();
        $this->line($this->diff, ['change', 'row', 'key', 'old_values', 'new_values', 'note'], true);
        $this->line($this->errors, ['row', 'key', 'error', ...ImportLevels::COLUMNS], true);
    }

    public function take(string $what, int $row, array $info): void
    {
        $note = $info['note'] ?? '';

        if ($what === 'error') {
            $note = implode(' ', $info['messages']);
            $this->line($this->errors, [$row, $info['key'], $note, ...array_values($info['cells'])]);
        } elseif ($what !== 'unchanged' || $note !== '') {
            $new = $what === 'new' ? array_intersect_key($info['set'], array_flip(['name_bn', 'name_en', 'geo_code', 'lat', 'lng', 'police'])) : ($info['new'] ?? []);
            $this->line($this->diff, [$what, $row ?: '', $info['key'], self::words($info['old'] ?? []), self::words($new), $note]);
        }

        if (isset($info['set']['name_bn']) && isset($info['was'])) {
            $this->old[$info['was'][0]][] = $info['was'][2];
        }

        if (($what !== 'unchanged' || $note !== '') && count($this->samples[$what] ?? []) < (int) config('hisabdali.locations.import.samples')) {
            $text = match ($what) {
                'error', 'unchanged', 'swapped', 'twin' => $note,
                'new' => (string) ($info['set']['name_en'] ?? ''),
                'missing' => (string) ($info['old']['parent'] ?? ''),
                default => self::words($info['old'] ?? []).' → '.self::words($info['new'] ?? []),
            };
            $this->samples[$what][] = ['row' => $row, 'key' => mb_substr($info['key'], 0, 150), 'text' => mb_substr($text, 0, 400)];
        }
    }

    /** @return array{diff: string, errors: string} */
    public function keep(Filesystem $disk): array
    {
        $out = [];

        foreach (['diff' => $this->diff, 'errors' => $this->errors] as $name => $handle) {
            rewind($handle);
            $disk->put($out[$name] = 'location_imports/'.$this->id.'/'.$name.'.csv', $handle);
        }

        return $out;
    }

    /** Businesses and people whose address has a name that changes. @return array{businesses: int, people: int} */
    public function users(): array
    {
        $out = ['businesses' => 0, 'people' => 0];
        $keys = $this->old === [] ? [] : DB::table('districts')->whereIn('id', array_keys($this->old))->pluck('key', 'id');

        foreach ($keys as $id => $key) {
            foreach (['businesses' => 'businesses', 'people' => 'users'] as $what => $table) {
                $out[$what] += DB::table($table)->where('district', $key)->whereIn('upazila', $this->old[$id])->count();
            }
        }

        return $out;
    }

    public function close(): void
    {
        is_resource($this->diff) && fclose($this->diff);
        is_resource($this->errors) && fclose($this->errors);
    }

    /** @param array<string, ?string> $values */
    private static function words(array $values): string
    {
        return implode('; ', array_map(fn (string $k, ?string $v) => $k.': '.($v ?? '-'), array_keys($values), $values));
    }

    /** @param resource $handle */
    private function line($handle, array $cells, bool $first = false): void
    {
        $first && fwrite($handle, "\xEF\xBB\xBF");
        // A cell that begins like a formula is made plain text for the spreadsheet.
        \App\Support\Csv::put($handle, array_map(fn ($c) => is_string($c) && preg_match('/^[=+\-@\t\r]/', $c) === 1 ? "'".$c : $c, $cells), ',', '"', '');
    }
}
