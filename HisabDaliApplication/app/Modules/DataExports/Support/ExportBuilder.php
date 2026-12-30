<?php

namespace App\Modules\DataExports\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\DataExports\Models\DataExport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * M26.07 The export job's work (export.build, SRS §3 "Job" steps 1–5).
 * Added by hand; BuildDataExport (the queued job) and DataExports::purge()
 * call run().
 *
 *  1. queued → running (a row in any other state is left alone, so a retry
 *     or a second worker does nothing); a business export whose requester
 *     is no longer the Owner is cancelled instead (FR-M26.07-13).
 *  2. Reads every set inside one REPEATABLE READ, READ ONLY transaction on
 *     PostgreSQL (one snapshot; as_of = its start). Inside an outer
 *     transaction (tests) it reads in that one.
 *  3. Writes the files in batches of export.batch_rows rows:
 *       business xlsx: export_<slug>-<id4>_<YYYYMMDD-HHMM>.xlsx (summary first);
 *       business full: a ZIP with that Excel file, csv/<set>.csv (UTF-8 with
 *         BOM), json/<set>.json, README_bn.txt, README_en.txt, manifest.json
 *         and, when asked, attachments/<document id>.<ext>; split into parts
 *         of at most export.part_max_mb;
 *       personal: my-data_<stamp>.zip with my_data.xlsx, my_data.json, the
 *         two READMEs and manifest.json.
 *     The files go to the private disk under exports/<export id>/part<n>.<ext>.
 *  4. running → ready with ready_at, expires_at (+ export.file_days), size,
 *     SHA-256 and the parts; the person is told (NTF-32 stand-in: Notice).
 *  5. Any error: failed with an error code, the person is told; more than
 *     export.failure_alert_per_hour failures in an hour are logged for the
 *     admins (NTF-10 stand-in). A row cancelled while it ran keeps
 *     "cancelled" and its files are deleted.
 */
final class ExportBuilder
{
    public static function run(string $exportId): ?DataExport
    {
        /** @var DataExport|null $export */
        $export = DB::transaction(function () use ($exportId) {
            $row = DataExport::query()->lockForUpdate()->find($exportId);

            if ($row === null || $row->status !== 'queued') {
                return null;
            }

            $row->forceFill(['status' => 'running', 'started_at' => now(), 'attempts' => (int) $row->attempts + 1])->save();

            return $row;
        });

        if ($export === null) {
            return null;
        }

        $export->loadMissing(['user', 'business']);

        if ($export->scope === 'business' && ! DataExports::isOwner($export->user, $export->business)) {
            DataExports::cancelBySystem($export, 'owner_lost');

            return $export->fresh();
        }

        $dir = sys_get_temp_dir().'/hdexport-'.$export->getKey().'-'.Str::random(6);
        @mkdir($dir, 0700, true);
        $stored = [];

        try {
            $built = self::snapshot(fn () => $export->scope === 'business'
                ? self::business($export, $export->business, $dir)
                : self::personal($export, $export->user, $dir));

            $stored = self::package($export, $built, $dir);

            $ready = DB::transaction(function () use ($export, $built, $stored) {
                $row = DataExport::query()->lockForUpdate()->find($export->getKey());

                if ($row === null || $row->status !== 'running') {
                    return null;
                }

                $first = $stored[0];
                $row->forceFill([
                    'status' => 'ready',
                    'ready_at' => now(),
                    'expires_at' => now()->addDays((int) ExportSettings::get('file_days')),
                    'as_of' => $built['as_of'],
                    'file_path' => $first['path'],
                    'file_name' => $first['name'],
                    'file_size_bytes' => array_sum(array_column($stored, 'size')),
                    'sha256' => $first['sha256'],
                    'parts' => $stored,
                    'rows_total' => $built['rows_total'],
                    'modules_excluded' => $built['excluded'],
                    'checks' => $built['checks'],
                    'error_code' => null,
                ])->save();

                return $row;
            });

            if ($ready === null) {
                DataExports::deleteFiles($stored);

                return $export->fresh();
            }

            DataExports::readied($ready);

            return $ready;
        } catch (Throwable $e) {
            DataExports::deleteFiles($stored);
            DataExports::fail($export, self::errorCode($e));

            if (! app()->runningUnitTests()) {
                report($e);
            }

            return $export->fresh();
        } finally {
            self::removeDir($dir);
        }
    }

    /** "export_rahim-f001_20261221-2000" or "my-data_20261221-2000" (BR-M26.07-08, FR-M26.07-14). */
    public static function fileBase(DataExport $export, CarbonImmutable $at): string
    {
        $stamp = $at->setTimezone('Asia/Dhaka')->format('Ymd-Hi');

        if ($export->scope === 'personal') {
            return 'my-data_'.$stamp;
        }

        $slug = Str::limit(Str::slug(Str::ascii((string) $export->business?->name)), 30, '');
        $slug = trim((string) preg_replace('/[^a-z0-9-]/', '', $slug), '-') ?: 'business';
        $id = str_replace('-', '', (string) $export->business_id);

        return 'export_'.$slug.'-'.substr($id, -4).'_'.$stamp;
    }

    /** @return array<string, mixed> */
    private static function business(DataExport $export, Business $b, string $dir): array
    {
        $lang = $export->language;
        $asOf = CarbonImmutable::now();
        $full = $export->format === 'full';
        ['sets' => $sets, 'excluded' => $excluded] = ExportSets::business($b);
        $checks = ExportChecks::run($b);
        $base = self::fileBase($export, $asOf);
        $xlsx = new XlsxWriter(fn (int $n) => ' ('.self::digits((string) $n, $lang).')', (int) ExportSettings::get('sheet_max_rows'));
        $files = [];
        $counts = [];

        if ($full) {
            @mkdir($dir.'/csv', 0700, true);
            @mkdir($dir.'/json', 0700, true);
        }

        foreach ($sets as $set) {
            $rows = self::writeSet($set, 'business', $lang, $xlsx, $full ? $dir.'/csv/'.$set['key'].'.csv' : null, $full ? $dir.'/json/'.$set['key'].'.json' : null);
            $counts[$set['key']] = ['label' => $set[$lang], 'rows' => $rows];

            if ($full) {
                $files[] = ['name' => 'csv/'.$set['key'].'.csv', 'path' => $dir.'/csv/'.$set['key'].'.csv', 'rows' => $rows];
                $files[] = ['name' => 'json/'.$set['key'].'.json', 'path' => $dir.'/json/'.$set['key'].'.json', 'rows' => $rows];
            }
        }

        $checks[] = ExportChecks::voucherCount($b, (int) ($counts['vouchers']['rows'] ?? 0));
        ExportChecks::alert($b, $checks);

        $period = DB::table('ledger_lines')->where('business_id', $b->getKey())->selectRaw('MIN(entry_date) AS f, MAX(entry_date) AS t')->first();
        self::summary($xlsx, $lang, [
            'title' => $b->name,
            'as_of' => $asOf,
            'period' => $period && $period->f ? [substr((string) $period->f, 0, 10), substr((string) $period->t, 0, 10)] : null,
            'counts' => $counts,
            'excluded' => $excluded,
            'checks' => $checks,
            'balances' => self::balances($b),
        ]);

        $excelName = $base.'.xlsx';
        $xlsx->save($dir.'/'.$excelName);
        array_unshift($files, ['name' => $excelName, 'path' => $dir.'/'.$excelName, 'rows' => array_sum(array_column($counts, 'rows'))]);

        $attachments = $full && $export->include_attachments ? self::attachments($b) : [];
        $rowsTotal = array_sum(array_column($counts, 'rows'));

        if ($full) {
            $files = [...$files, ...self::readmes($dir, $lang, $asOf, $excluded, 'business')];
            $files[] = self::manifest($dir, $export, $asOf, $files, $excluded, $checks);
        }

        return ['as_of' => $asOf, 'base' => $base, 'single' => ! $full, 'files' => $files, 'attachments' => $attachments,
            'excluded' => $excluded, 'checks' => $checks, 'rows_total' => $rowsTotal];
    }

    /** @return array<string, mixed> */
    private static function personal(DataExport $export, User $u, string $dir): array
    {
        $lang = $export->language;
        $asOf = CarbonImmutable::now();
        $sets = ExportSets::personal($u);
        $xlsx = new XlsxWriter(fn (int $n) => ' ('.self::digits((string) $n, $lang).')', (int) ExportSettings::get('sheet_max_rows'));
        $counts = [];
        $parts = [];
        @mkdir($dir.'/json', 0700, true);

        foreach ($sets as $set) {
            $path = $dir.'/json/'.$set['key'].'.json';
            $rows = self::writeSet($set, 'personal', $lang, $xlsx, null, $path);
            $counts[$set['key']] = ['label' => $set[$lang], 'rows' => $rows];
            $parts[$set['key']] = $path;
        }

        self::summary($xlsx, $lang, ['title' => $u->name, 'as_of' => $asOf, 'period' => null, 'counts' => $counts, 'excluded' => [], 'checks' => [], 'balances' => []]);
        $xlsx->save($dir.'/my_data.xlsx');

        // my_data.json: one object, one key per set, each the set's rows.
        $json = fopen($dir.'/my_data.json', 'w');
        fwrite($json, '{"format_version":1,"as_of":'.json_encode($asOf->setTimezone('Asia/Dhaka')->toIso8601String()));

        foreach ($parts as $key => $path) {
            fwrite($json, ','.json_encode($key).':');
            $in = fopen($path, 'r');
            stream_copy_to_stream($in, $json);
            fclose($in);
        }

        fwrite($json, '}');
        fclose($json);

        $rowsTotal = array_sum(array_column($counts, 'rows'));
        $files = [
            ['name' => 'my_data.xlsx', 'path' => $dir.'/my_data.xlsx', 'rows' => $rowsTotal],
            ['name' => 'my_data.json', 'path' => $dir.'/my_data.json', 'rows' => $rowsTotal],
            ...self::readmes($dir, $lang, $asOf, [], 'personal'),
        ];
        $files[] = self::manifest($dir, $export, $asOf, $files, [], []);

        return ['as_of' => $asOf, 'base' => self::fileBase($export, $asOf), 'single' => false, 'files' => $files, 'attachments' => [],
            'excluded' => [], 'checks' => [], 'rows_total' => $rowsTotal];
    }

    /** One set to its sheet, CSV and JSON. Returns the rows written. */
    private static function writeSet(array $set, string $scope, string $lang, XlsxWriter $xlsx, ?string $csvPath, ?string $jsonPath): int
    {
        $jsonKeys = ExportSets::jsonKeys($set);
        $headings = ExportSets::headings($set, $scope, $jsonKeys);
        $xlsx->sheet((string) $set[$lang], $headings);

        $csv = $csvPath ? fopen($csvPath, 'w') : null;
        $json = $jsonPath ? fopen($jsonPath, 'w') : null;

        if ($csv) {
            fwrite($csv, "\xEF\xBB\xBF");
            \App\Support\Csv::put($csv, $headings);
        }

        if ($json) {
            fwrite($json, '[');
        }

        $moneyHeadings = array_map(fn ($c) => preg_replace('/_paisa$/', '', (string) $c), [...(array) $set['money'], ...array_filter($set['columns'], fn ($c) => str_ends_with((string) $c, '_paisa'))]);
        $rows = 0;

        foreach ($set['query']->lazy((int) ExportSettings::get('batch_rows')) as $record) {
            $clean = ExportSets::clean($set, (array) $record, $scope);
            $flat = ExportSets::flat($clean, $headings);
            $cells = [];

            foreach ($headings as $i => $heading) {
                $value = $flat[$i];
                $cells[] = in_array($heading, $moneyHeadings, true) && $value !== null ? XlsxWriter::money((string) $value) : $value;
            }

            $xlsx->row($cells);

            if ($csv) {
                \App\Support\Csv::put($csv, array_map(fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : $v, $flat));
            }

            if ($json) {
                fwrite($json, ($rows > 0 ? ',' : '').json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
            }

            $rows++;
        }

        if ($csv) {
            fclose($csv);
        }

        if ($json) {
            fwrite($json, ']');
            fclose($json);
        }

        return $rows;
    }

    /** The first sheet (BR-M26.07-02 sheet 1), in the chosen language, moved to the front. */
    private static function summary(XlsxWriter $xlsx, string $lang, array $data): void
    {
        $t = fn (string $key, array $r = []) => __('data_exports.summary.'.$key, $r, $lang);
        $xlsx->sheet($t('sheet'), [$t('item'), $t('value'), $t('result')]);

        $xlsx->row([$t('name'), $data['title'], null]);
        $xlsx->row([$t('as_of'), $data['as_of']->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'), null]);

        if ($data['period'] !== null) {
            $xlsx->row([$t('period'), $data['period'][0].' — '.$data['period'][1], null]);
        }

        $xlsx->row([$t('unsent'), null, null]);

        foreach ($data['counts'] as $count) {
            $xlsx->row([$t('rows_in', ['sheet' => $count['label']]), XlsxWriter::number((string) $count['rows']), null]);
        }

        if ($data['excluded'] !== []) {
            $xlsx->row([__('data_exports.msg.modules_left_out', ['modules' => implode(', ', $data['excluded'])], $lang), null, null]);
        }

        foreach ($data['balances'] as $balance) {
            $xlsx->row([$balance['code'].' '.($lang === 'en' ? $balance['name_en'] : $balance['name_bn']), XlsxWriter::money($balance['balance']), $t('side_'.$balance['side'])]);
        }

        foreach ($data['checks'] as $check) {
            $values = array_diff_key($check, ['key' => 1, 'result' => 1]);
            $label = __('data_exports.checks.'.$check['key'], [], $lang).(isset($check['account']) ? ' '.$check['account'] : '');
            $xlsx->row([$label, implode(' / ', array_map(fn ($k, $v) => $k.': '.$v, array_keys($values), $values)), __('data_exports.checks.'.($check['result'] === 'ok' ? 'ok' : 'mismatch'), [], $lang)]);
        }

        $xlsx->moveCurrentToFront();
    }

    /** Cash, bank and mobile money accounts and the summary accounts, with their balances. @return list<array<string, string>> */
    private static function balances(Business $b): array
    {
        $codes = array_map('strval', (array) ExportSettings::get('summary_accounts'));

        return DB::table('accounts as a')
            ->leftJoinSub(DB::table('ledger_lines')->where('business_id', $b->getKey())->groupBy('account_id')
                ->selectRaw('account_id, COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c'), 's', 's.account_id', '=', 'a.id')
            ->where('a.business_id', $b->getKey())
            ->where(fn ($q) => $q->where('a.is_payment_account', true)->orWhereIn('a.code', $codes))
            ->orderBy('a.code')
            ->get(['a.code', 'a.name_bn', 'a.name_en', 'a.normal_balance', 's.d', 's.c'])
            ->map(function ($a) {
                $balance = (int) $a->d - (int) $a->c;

                return [
                    'code' => (string) $a->code,
                    'name_bn' => (string) $a->name_bn,
                    'name_en' => (string) $a->name_en,
                    'balance' => ExportSets::taka(abs($balance)),
                    'side' => $balance >= 0 ? 'debit' : 'credit',
                ];
            })->all();
    }

    /** Documents' files for attachments/ (BR-M26.07-06). @return list<array{name: string, disk_path: string, size: int}> */
    private static function attachments(Business $b): array
    {
        if (! Schema::hasTable('documents')) {
            return [];
        }

        // Papers of travellers are sealed on the disk (batch 27): their bytes are no use to anybody here, they open on their own page only.
        return DB::table('documents')->where('business_id', $b->getKey())->whereNotNull('file_path')->whereNull('purged_at')->where('sealed', false)
            ->orderBy('created_at')->get(['id', 'file_path', 'size_bytes'])
            ->map(fn ($d) => [
                'name' => 'attachments/'.$d->id.'.'.(strtolower((string) pathinfo((string) $d->file_path, PATHINFO_EXTENSION)) ?: 'bin'),
                'disk_path' => (string) $d->file_path,
                'size' => (int) $d->size_bytes,
            ])->all();
    }

    /** @return list<array{name: string, path: string, rows: int}> */
    private static function readmes(string $dir, string $lang, CarbonImmutable $asOf, array $excluded, string $scope): array
    {
        $out = [];

        foreach (['bn', 'en'] as $l) {
            $text = __('data_exports.readme.'.$scope, [
                'as_of' => $asOf->setTimezone('Asia/Dhaka')->format('Y-m-d H:i'),
                'modules' => $excluded === [] ? __('data_exports.readme.none', [], $l) : implode(', ', $excluded),
                'support' => DataExports::supportPhone() ?: '—',
            ], $l);
            file_put_contents($dir.'/README_'.$l.'.txt', "\xEF\xBB\xBF".$text."\n");
            $out[] = ['name' => 'README_'.$l.'.txt', 'path' => $dir.'/README_'.$l.'.txt', 'rows' => 0];
        }

        return $out;
    }

    /** manifest.json: every file with its rows and SHA-256, modules left out, checks. */
    private static function manifest(string $dir, DataExport $export, CarbonImmutable $asOf, array $files, array $excluded, array $checks): array
    {
        $manifest = [
            'format_version' => 1,
            'scope' => $export->scope,
            'business_id' => $export->business_id,
            'as_of' => $asOf->setTimezone('Asia/Dhaka')->toIso8601String(),
            'files' => array_map(fn ($f) => ['name' => $f['name'], 'rows' => $f['rows'], 'sha256' => hash_file('sha256', $f['path'])], $files),
            'modules_excluded' => $excluded,
            'checks' => $checks,
        ];
        file_put_contents($dir.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return ['name' => 'manifest.json', 'path' => $dir.'/manifest.json', 'rows' => 0];
    }

    /**
     * Zip (or not) and store. @return list<array{n: int, path: string, name: string, size: int, sha256: string, downloads: int}>
     */
    private static function package(DataExport $export, array $built, string $dir): array
    {
        $disk = Storage::disk((string) ExportSettings::get('disk'));
        $folder = trim((string) ExportSettings::get('folder'), '/').'/'.$export->getKey();
        $local = [];

        if ($built['single']) {
            $local[] = ['path' => $built['files'][0]['path'], 'ext' => 'xlsx'];
        } else {
            $max = ExportSettings::partMaxBytes();
            $n = 1;
            $zip = self::openZip($dir.'/part1.zip');
            $size = 0;

            foreach ($built['files'] as $file) {
                $zip->addFile($file['path'], $file['name']);
                $size += (int) filesize($file['path']);
            }

            if ($built['attachments'] !== []) {
                $source = Storage::disk((string) config('hisabdali.documents.disk', 'local'));
                @mkdir($dir.'/att', 0700, true);

                foreach ($built['attachments'] as $i => $attachment) {
                    $stream = $source->readStream($attachment['disk_path']);

                    if ($stream === null || $stream === false) {
                        continue;
                    }

                    $tmp = $dir.'/att/'.$i;
                    $out = fopen($tmp, 'w');
                    stream_copy_to_stream($stream, $out);
                    fclose($out);
                    fclose($stream);
                    $bytes = (int) filesize($tmp);

                    if ($size > 0 && $size + $bytes > $max) {
                        $zip->close();
                        $local[] = ['path' => $dir.'/part'.$n.'.zip', 'ext' => 'zip'];
                        $n++;
                        $zip = self::openZip($dir.'/part'.$n.'.zip');
                        $size = 0;
                    }

                    $zip->addFile($tmp, $attachment['name']);
                    $size += $bytes;
                }
            }

            $zip->close();
            $local[] = ['path' => $dir.'/part'.$n.'.zip', 'ext' => 'zip'];
        }

        $count = count($local);
        $stored = [];

        foreach ($local as $i => $part) {
            $n = $i + 1;
            $key = $folder.'/part'.$n.'.'.$part['ext'];
            $in = fopen($part['path'], 'r');
            $ok = $disk->writeStream($key, $in);

            if (is_resource($in)) {
                fclose($in);
            }

            if ($ok === false) {
                throw new RuntimeException('storage');
            }

            $stored[] = [
                'n' => $n,
                'path' => $key,
                'name' => $built['base'].($count > 1 ? '_part'.$n : '').'.'.$part['ext'],
                'size' => (int) filesize($part['path']),
                'sha256' => (string) hash_file('sha256', $part['path']),
                'downloads' => 0,
            ];
        }

        return $stored;
    }

    private static function openZip(string $path): ZipArchive
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('zip');
        }

        return $zip;
    }

    /** One REPEATABLE READ, READ ONLY snapshot on PostgreSQL (job step 1). */
    private static function snapshot(callable $work): mixed
    {
        if (DB::getDriverName() !== 'pgsql' || DB::transactionLevel() > 0) {
            return $work();
        }

        return DB::transaction(function () use ($work) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');

            return $work();
        });
    }

    private static function errorCode(Throwable $e): string
    {
        return match (true) {
            in_array($e->getMessage(), ['zip', 'storage'], true) => $e->getMessage(),
            $e instanceof \Illuminate\Database\QueryException => 'database',
            default => 'internal',
        };
    }

    private static function digits(string $value, string $lang): string
    {
        return $lang === 'bn' ? strtr($value, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']) : $value;
    }

    private static function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }

        @rmdir($dir);
    }
}
