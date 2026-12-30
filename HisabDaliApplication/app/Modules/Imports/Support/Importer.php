<?php

namespace App\Modules\Imports\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Imports\Models\Import;
use App\Modules\Imports\Models\ImportRow;
use App\Modules\Imports\Support\Kinds\AccountsKind;
use App\Modules\Imports\Support\Kinds\ImportKind;
use App\Modules\Imports\Support\Kinds\ItemsKind;
use App\Modules\Imports\Support\Kinds\ListingsKind;
use App\Modules\Imports\Support\Kinds\PartiesKind;
use App\Modules\Items\Models\Item;
use App\Modules\Listings\Support\ListingException;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Models\StockEntry;
use App\Modules\Stock\Support\Adjustments;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * M26.10 Import from Excel or CSV (SRS R1 Part 7 §7.10). Added by hand.
 *
 *     $import = Importer::upload($business, 'parties_opening_dues', $path, 'বাকির-খাতা.csv', ['opening_date' => '2026-11-30']);
 *     Importer::match($import, ['name' => 0, 'mobile' => 1, 'role' => 2, 'due' => 3, 'side' => 4]);   // runs preview()
 *     Importer::confirm($import, $import->preview_token);   // all rows or none (BR-M26.10-01)
 *     Importer::undo($import, 'ভুল ফাইল দেওয়া হয়েছিল');      // within undo_days (BR-M26.10-02)
 *
 *  1. upload(): reads the file (SheetReader; untrusted data, never run),
 *     keeps a copy on the private disk under businesses/{id}/imports/, and
 *     the header and every data row in imports / import_rows; the columns
 *     are matched by header name in Bangla or English (autoMatch).
 *  2. match(): checks the column matching (every required column once, one
 *     file column used once) and runs preview().
 *  3. preview(): checks every row with the kind's rules (ok, create, or
 *     error with the column and message) and issues a new preview token.
 *  4. confirm(): only with a fresh token and 0 error rows; in one
 *     transaction it checks the rows again (the books may have changed),
 *     posts them through the kind (Items + OpeningStock, Parties +
 *     Vouchers::create, Vouchers::create) and keeps the ids it made in
 *     imports.created_records; any refusal rolls everything back.
 *  5. undo(): within undo_days and only when nothing later uses a created
 *     item or party (MSG-M26.10-03): reverses the opening vouchers and
 *     stock papers, archives the items and parties it made.
 *  6. purgeFiles(): deletes files older than file_keep_days (the rows stay).
 */
final class Importer
{
    /** kind => handler class. */
    public const KINDS = [
        'items_opening_stock' => ItemsKind::class,
        'parties_opening_dues' => PartiesKind::class,
        'account_opening_balances' => AccountsKind::class,
        // Batch 12 (M15.10): drafts of online products.
        'listings' => ListingsKind::class,
    ];

    /** Kinds the person signed in may bring in here: a switched-off module's kind is not offered (batch 12). @return list<string> */
    public static function kindsFor(Business $business): array
    {
        return array_values(array_filter(array_keys(self::KINDS), fn (string $k) => self::kind($k)->allowed($business)));
    }

    public static function kind(string $key): ImportKind
    {
        $class = self::KINDS[$key] ?? null;

        if ($class === null) {
            throw new ImportException('unknown_kind', __('imports.errors.unknown_kind'));
        }

        return app($class);
    }

    public static function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk((string) ImportSettings::get('disk'));
    }

    /**
     * Read and keep an uploaded file.
     *
     * @param  array{opening_date?: ?string, store_id?: ?string}  $options
     */
    public static function upload(Business $business, string $kind, string $path, string $originalName, array $options, ?string $userId = null, ?string $extension = null): Import
    {
        $handler = self::kind($kind);
        $userId ??= Auth::id();
        $extension = strtolower($extension ?? pathinfo($originalName, PATHINFO_EXTENSION));

        if (! in_array($extension, (array) ImportSettings::get('extensions'), true)) {
            throw new ImportException('bad_type', __('imports.errors.bad_type'));
        }

        $size = (int) (@filesize($path) ?: 0);
        if ($size > ImportSettings::maxBytes()) {
            throw new ImportException('too_large', __('imports.errors.too_large', ['max' => (int) ImportSettings::get('max_kb')]));
        }

        $sheet = SheetReader::read($path, $extension, $kind);
        $id = (string) Str::uuid7();
        $stored = 'businesses/'.$business->getKey().'/'.ImportSettings::get('folder').'/'.now('Asia/Dhaka')->format('Y/m').'/'.$id.'.'.$extension;
        $stream = fopen($path, 'rb');

        try {
            if ($stream === false || ! self::disk()->writeStream($stored, $stream)) {
                throw new ImportException('unreadable', __('imports.errors.unreadable'));
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        try {
            return DB::transaction(function () use ($business, $kind, $handler, $id, $stored, $originalName, $extension, $size, $path, $sheet, $options, $userId) {
                $import = new Import;
                $import->forceFill([
                    'id' => $id,
                    'business_id' => $business->getKey(),
                    'kind' => $kind,
                    'status' => Import::UPLOADED,
                    'original_name' => mb_substr(basename(str_replace('\\', '/', $originalName)), 0, 200),
                    'file_path' => $stored,
                    'file_ext' => $extension,
                    'size_bytes' => $size,
                    'sha256' => hash_file('sha256', $path) ?: null,
                    'headers' => $sheet['headers'],
                    'column_map' => self::autoMatch($handler, $sheet['headers']),
                    'opening_date' => $options['opening_date'] ?? now('Asia/Dhaka')->toDateString(),
                    'store_id' => $handler->usesStore() ? ($options['store_id'] ?? null) : null,
                    'row_count' => count($sheet['rows']),
                    'created_by' => $userId,
                ])->save();

                $now = now();
                foreach (array_chunk($sheet['rows'], 500) as $chunk) {
                    DB::table('import_rows')->insert(array_map(fn (array $r) => [
                        'id' => (string) Str::uuid7(),
                        'import_id' => $id,
                        'business_id' => $business->getKey(),
                        'row_no' => $r['row_no'],
                        'cells' => json_encode($r['cells'], JSON_UNESCAPED_UNICODE),
                        'created_at' => $now,
                    ], $chunk));
                }

                Audit::record('core.security.import.uploaded', $import,
                    summary: __('imports.audit.uploaded', ['file' => $import->original_name, 'kind' => __('imports.options.kind.'.$kind, [], 'bn'), 'n' => $import->row_count], 'bn'),
                    meta: ['kind' => $kind, 'rows' => $import->row_count, 'size_bytes' => $size, 'sha256' => $import->sha256],
                    business: $business);

                return $import;
            });
        } catch (\Throwable $e) {
            self::disk()->delete($stored);

            throw $e;
        }
    }

    /**
     * Match columns to file headers by name (Bangla or English label, key,
     * imports.header_aliases). @param  list<string>  $headers
     *
     * @return array<string, int|null>
     */
    public static function autoMatch(ImportKind $handler, array $headers): array
    {
        $names = $handler->headerNames();
        $map = [];
        $used = [];

        foreach ($names as $column => $wanted) {
            $map[$column] = null;

            foreach ($headers as $i => $header) {
                if (! isset($used[$i]) && in_array(ImportKind::normal((string) $header), $wanted, true)) {
                    $map[$column] = $i;
                    $used[$i] = true;
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * Refusals of a column matching (§7.10 column_map). @param  array<string, mixed>  $map
     *
     * @return array<string, string> column => message
     */
    public static function mapErrors(Import $import, array $map): array
    {
        $handler = self::kind($import->kind);
        $count = count((array) $import->headers);
        $errors = [];
        $seen = [];

        foreach ($handler->columns() as $column => $required) {
            $value = $map[$column] ?? null;

            if ($value === null || $value === '') {
                if ($required) {
                    $errors[$column] = __('imports.errors.column_required', ['column' => $handler->label($column)]);
                }

                continue;
            }

            if (! is_numeric($value) || (int) $value < 0 || (int) $value >= $count) {
                $errors[$column] = __('imports.errors.column_bad');

                continue;
            }

            if (isset($seen[(int) $value])) {
                $errors[$column] = __('imports.errors.column_twice', ['header' => ((array) $import->headers)[(int) $value] ?? '']);
            }

            $seen[(int) $value] = true;
        }

        return $errors;
    }

    /** Save the column matching and run the preview. @param  array<string, mixed>  $map */
    public static function match(Import $import, array $map): Import
    {
        self::editable($import);

        if (($errors = self::mapErrors($import, $map)) !== []) {
            throw new ImportException('bad_map', reset($errors), ['errors' => $errors]);
        }

        $clean = [];
        foreach (array_keys(self::kind($import->kind)->columns()) as $column) {
            $value = $map[$column] ?? null;
            $clean[$column] = $value === null || $value === '' ? null : (int) $value;
        }

        $import->column_map = $clean;
        $import->save();

        return self::preview($import);
    }

    /** Check every row (BR-M26.10-01), store the results and a new token. */
    public static function preview(Import $import): Import
    {
        self::editable($import);
        $business = Business::query()->findOrFail($import->business_id);
        $results = self::checkRows($business, $import);
        $counts = ['ok' => 0, 'create' => 0, 'error' => 0];
        $updates = [];

        foreach ($results as $id => $result) {
            $counts[$result['result']] = ($counts[$result['result']] ?? 0) + 1;
            $updates[] = [$id, $result];
        }

        DB::transaction(function () use ($import, $updates, $counts) {
            foreach (array_chunk($updates, 500) as $chunk) {
                foreach ($chunk as [$id, $r]) {
                    DB::table('import_rows')->where('id', $id)->update([
                        'result' => $r['result'],
                        'errors' => json_encode($r['errors'], JSON_UNESCAPED_UNICODE),
                        'values' => json_encode($r['values'], JSON_UNESCAPED_UNICODE),
                        'note' => $r['note'] === null ? null : mb_substr($r['note'], 0, 250),
                    ]);
                }
            }

            $import->forceFill([
                'status' => Import::PREVIEWED,
                'ok_count' => $counts['ok'],
                'create_count' => $counts['create'],
                'error_count' => $counts['error'],
                'preview_token' => Str::random(40),
                'previewed_at' => now(),
            ])->save();
        });

        return $import;
    }

    /**
     * Post every row, or none (BR-M26.10-01). Refuses a stale or wrong token
     * and a preview with errors; a row that fails the second check refuses
     * the whole import (has_errors) and nothing is posted.
     */
    public static function confirm(Import $import, string $token, ?string $userId = null): Import
    {
        $userId ??= Auth::id();

        if ($import->status !== Import::PREVIEWED) {
            throw new ImportException('not_previewed', __('imports.errors.not_previewed'));
        }

        if (! $import->previewFresh() || ! hash_equals((string) $import->preview_token, $token)) {
            throw new ImportException('stale_preview', __('imports.errors.stale_preview'));
        }

        if ($import->error_count > 0) {
            throw new ImportException('has_errors', __('imports.has_errors', ['count' => Display::number($import->error_count)]));
        }

        $business = Business::query()->findOrFail($import->business_id);
        $handler = self::kind($import->kind);

        return DB::transaction(function () use ($import, $business, $handler, $token, $userId) {
            $import = Import::withoutGlobalScope('business')->whereKey($import->getKey())->lockForUpdate()->firstOrFail();

            if ($import->status !== Import::PREVIEWED || ! hash_equals((string) $import->preview_token, $token)) {
                throw new ImportException('stale_preview', __('imports.errors.stale_preview'));
            }

            // One opening at a time per business, the same lock as the M13.08 page.
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['opening:'.$business->getKey()]);
            }

            // The second check: the books, items and parties may have changed since the preview.
            $results = self::checkRows($business, $import);
            $bad = array_filter($results, fn ($r) => $r['result'] === ImportRow::ERROR);

            if ($bad !== []) {
                throw new ImportException('has_errors', __('imports.has_errors', ['count' => Display::number(count($bad))]), ['recheck' => true]);
            }

            $rows = ImportRow::withoutGlobalScope('business')->where('import_id', $import->getKey())->orderBy('row_no')->get();
            foreach ($rows as $row) {
                $row->values = $results[$row->id]['values'];
            }

            $done = $handler->post($business, $import, $rows->all(), $userId);

            foreach ($done['records'] as $rowNo => [$type, $id]) {
                DB::table('import_rows')->where('import_id', $import->getKey())->where('row_no', $rowNo)
                    ->update(['record_type' => $type, 'record_id' => $id]);
            }

            $created = array_merge(['items' => [], 'parties' => [], 'vouchers' => [], 'stock_entries' => []], $done['created']);
            $said = $import->kind === 'listings' ? 'created_listings' : 'created';

            $import->forceFill([
                'status' => Import::DONE,
                'created_records' => $created,
                'confirmed_at' => now(),
                'confirmed_by' => $userId,
                'preview_token' => null,
            ])->save();

            Audit::record('core.security.import.created', $import,
                summary: __('imports.audit.'.$said, [
                    'file' => $import->original_name, 'n' => $import->row_count,
                    'items' => count($created['items']), 'parties' => count($created['parties']), 'vouchers' => count($created['vouchers']) + count($created['stock_entries']),
                    'listings' => count($created['listings'] ?? []),
                ], 'bn'),
                meta: ['kind' => $import->kind, 'rows' => $import->row_count, 'created' => array_map('count', $created)],
                business: $business);

            return $import;
        });
    }

    /**
     * What stops an undo: names of created items and parties that a later
     * voucher, stock paper, stock movement or ledger line uses (BR-M26.10-02).
     *
     * @return list<string>
     */
    public static function blockers(Import $import): array
    {
        $vouchers = $import->createdIds('vouchers');
        $entries = $import->createdIds('stock_entries');
        $items = $import->createdIds('items');
        $parties = $import->createdIds('parties');
        $names = [];

        if ($items !== []) {
            $used = DB::table('voucher_lines')->whereIn('item_id', $items)
                ->when($vouchers !== [], fn ($q) => $q->whereNotIn('voucher_id', $vouchers))->pluck('item_id')->all();
            $stockType = (new StockEntry)->getMorphClass();
            $moved = DB::table('stock_movements')->whereIn('item_id', $items)
                ->where(fn ($q) => $q->where('source_type', '!=', $stockType)->when($entries !== [], fn ($w) => $w->orWhereNotIn('source_id', $entries)))
                ->pluck('item_id')->all();
            $ids = array_values(array_unique([...$used, ...$moved]));

            if ($ids !== []) {
                $names = [...$names, ...Item::withoutGlobalScope('business')->whereIn('id', $ids)->orderBy('name')->pluck('name')->all()];
            }
        }

        if ($parties !== []) {
            $onVoucher = DB::table('vouchers')->whereIn('party_id', $parties)
                ->when($vouchers !== [], fn ($q) => $q->whereNotIn('id', $vouchers))->pluck('party_id')->all();
            $onLine = DB::table('voucher_lines')->whereIn('party_id', $parties)
                ->when($vouchers !== [], fn ($q) => $q->whereNotIn('voucher_id', $vouchers))->pluck('party_id')->all();
            $onLedger = DB::table('ledger_lines')->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')
                ->whereIn('ledger_lines.party_id', $parties)
                ->where(fn ($q) => $q->whereNull('ledger_entries.voucher_id')->when($vouchers !== [], fn ($w) => $w->orWhereNotIn('ledger_entries.voucher_id', $vouchers)))
                ->pluck('ledger_lines.party_id')->all();
            $ids = array_values(array_unique([...$onVoucher, ...$onLine, ...$onLedger]));

            if ($ids !== []) {
                $names = [...$names, ...Party::withoutGlobalScope('business')->whereIn('id', $ids)->orderBy('name')->pluck('name')->all()];
            }
        }

        return $names;
    }

    /**
     * Undo a done import (BR-M26.10-02): reverse its opening vouchers and
     * stock papers, archive the items and parties it made. All or nothing.
     */
    public static function undo(Import $import, string $reason, ?string $userId = null): Import
    {
        $userId ??= Auth::id();
        $reason = trim($reason);
        [$min, $max] = ImportSettings::range('undo_reason');

        if (mb_strlen($reason) < $min || mb_strlen($reason) > $max) {
            throw new ImportException('reason_required', __('imports.errors.reason', ['min' => $min, 'max' => $max]));
        }

        if (! $import->isDone()) {
            throw new ImportException('not_done', __('imports.errors.not_done'));
        }

        if (! $import->withinUndoWindow()) {
            throw new ImportException('undo_window', __('imports.errors.undo_window', ['days' => Display::number((int) ImportSettings::get('undo_days'))]));
        }

        if (($names = self::blockers($import)) !== []) {
            $max = (int) ImportSettings::get('blocker_list_max');
            $list = implode(', ', array_slice($names, 0, $max)).(count($names) > $max ? ' …' : '');

            throw new ImportException('cannot_undo', __('imports.cannot_undo', ['list' => $list]), ['names' => $names]);
        }

        $business = Business::query()->findOrFail($import->business_id);

        return DB::transaction(function () use ($import, $business, $reason, $userId) {
            $import = Import::withoutGlobalScope('business')->whereKey($import->getKey())->lockForUpdate()->firstOrFail();

            if (! $import->isDone()) {
                throw new ImportException('not_done', __('imports.errors.not_done'));
            }

            foreach (Voucher::withoutGlobalScope('business')->whereIn('id', $import->createdIds('vouchers'))->orderByDesc('number')->get() as $voucher) {
                if ($voucher->isPosted()) {
                    Vouchers::reverse($voucher, $reason, $userId);
                }
            }

            foreach (StockEntry::withoutGlobalScope('business')->whereIn('id', $import->createdIds('stock_entries'))->get() as $entry) {
                if (! $entry->isReversed()) {
                    Adjustments::reverse($entry, $reason, userId: $userId);
                }
            }

            $now = now();
            Item::withoutGlobalScope('business')->whereIn('id', $import->createdIds('items'))->where('status', Item::ACTIVE)
                ->update(['status' => Item::ARCHIVED, 'archived_at' => $now, 'updated_at' => $now]);
            Party::withoutGlobalScope('business')->whereIn('id', $import->createdIds('parties'))->where('status', Party::ACTIVE)
                ->update(['status' => Party::ARCHIVED, 'archived_at' => $now, 'updated_at' => $now]);

            // Batch 12: what only the kind knows of (the drafts of online products).
            $more = self::kind($import->kind)->undo($business, $import, $userId);

            $import->forceFill([
                'created_records' => array_merge((array) $import->created_records, $more),
                'status' => Import::UNDONE,
                'undone_at' => $now,
                'undone_by' => $userId,
                'undo_reason' => $reason,
            ])->save();

            Audit::record('core.security.import.reversed', $import,
                summary: __('imports.audit.reversed', ['file' => $import->original_name, 'reason' => $reason], 'bn'),
                meta: ['reason' => $reason, 'created' => array_map('count', (array) $import->created_records)],
                business: $business);

            return $import;
        });
    }

    /** Delete files older than file_keep_days (§7.10); the rows stay. Returns how many. */
    public static function purgeFiles(): int
    {
        $before = now()->subDays((int) ImportSettings::get('file_keep_days'));
        $count = 0;

        \App\Support\Privacy\Retention::free(Import::withoutGlobalScope('business'), 'documents', 'business_id')->whereNotNull('file_path')->where('created_at', '<', $before)
            ->orderBy('created_at')->chunkById(200, function ($imports) use (&$count) {
                foreach ($imports as $import) {
                    self::disk()->delete($import->file_path);
                    $import->forceFill(['file_path' => null, 'file_deleted_at' => now()])->save();
                    $count++;
                }
            });

        return $count;
    }

    /** The person's text for any refusal of an import, a voucher, the ledger or the stock; null for other errors. */
    public static function message(\Throwable $e): ?string
    {
        // Vouchers::message covers VoucherException, PostingException and StockException.
        return match (true) {
            $e instanceof ImportException => $e->getMessage(),
            $e instanceof ListingException => $e->userMessage(),
            default => Vouchers::message($e),
        };
    }

    /**
     * Rows as [column => cell] by the column map, checked by the kind.
     *
     * @return array<string, array{result: string, errors: list<array<string, string>>, values: array<string, mixed>, note: ?string}> row id => result
     */
    private static function checkRows(Business $business, Import $import): array
    {
        $handler = self::kind($import->kind);
        $map = (array) $import->column_map;
        $rows = ImportRow::withoutGlobalScope('business')->where('import_id', $import->getKey())->orderBy('row_no')->get(['id', 'row_no', 'cells']);
        $input = [];
        $ids = [];

        foreach ($rows as $row) {
            $cells = (array) $row->cells;
            $values = [];

            foreach (array_keys($handler->columns()) as $column) {
                $index = $map[$column] ?? null;
                $values[$column] = $index === null ? '' : (string) ($cells[(int) $index] ?? '');
            }

            $input[] = ['row_no' => $row->row_no, 'values' => $values];
            $ids[$row->row_no] = $row->id;
        }

        $checked = $handler->check($business, $import, $input);
        $out = [];

        foreach ($checked as $rowNo => $result) {
            $out[$ids[$rowNo]] = $result;
        }

        return $out;
    }

    /** An import is changed only before it is confirmed. */
    private static function editable(Import $import): void
    {
        if (! in_array($import->status, [Import::UPLOADED, Import::PREVIEWED], true)) {
            throw new ImportException('not_editable', __('imports.errors.not_editable'));
        }
    }
}
