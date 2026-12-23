<?php

namespace App\Modules\Labour\Support;

use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Database\Eloquent\Model;

/**
 * Read-only links from the labour and machinery screens to the shared farm
 * records of batch 3: assets (Agent B, app/Models/Asset), operations and
 * activities (Agent C, app/Models/Operation, app/Models/Activity), by the
 * shared-table contract (uuid id, business_id, asset_type, code, name,
 * status; operation_type, code, title, status, asset_id; activity_type,
 * done_on, operation_id).
 *
 * Every method answers an empty list or null while those models are not
 * there yet, so the labour pages still open (a crop cycle is optional on
 * every form here). Queries name the business column themselves, so they
 * stay inside the open business whether or not the model has the
 * business scope.
 */
class FarmLinks
{
    public const ASSET = 'App\\Models\\Asset';

    public const OPERATION = 'App\\Models\\Operation';

    public const ACTIVITY = 'App\\Models\\Activity';

    public static function has(string $class): bool
    {
        return class_exists($class);
    }

    /** A query on one of the shared models, kept inside the open business. */
    private static function query(string $class): \Illuminate\Database\Eloquent\Builder
    {
        /** @var class-string<Model> $class */
        return $class::query()->where((new $class)->qualifyColumn('business_id'), CurrentBusiness::id());
    }

    /** Crop cycles that may take new entries online (not in a final status): id => "CC-… আমন ২০২৬". @return array<string, string> */
    public static function openCycles(?string $keep = null): array
    {
        if (! self::has(self::OPERATION)) {
            return [];
        }

        $closed = (array) LabourSettings::get('closed_operation_statuses');

        return self::query(self::OPERATION)
            ->where('operation_type', 'crop_cycle')
            ->where(fn ($q) => $q->whereNotIn('status', $closed)->when($keep, fn ($q2) => $q2->orWhere('id', $keep)))
            ->orderByDesc('starts_on')
            ->limit(200)
            ->get()
            ->mapWithKeys(fn (Model $op) => [(string) $op->getKey() => self::operationLabel($op)])
            ->all();
    }

    /** The operation of the open business, or null. */
    public static function operation(?string $id): ?Model
    {
        if (! $id || ! self::has(self::OPERATION)) {
            return null;
        }

        return self::query(self::OPERATION)->whereKey($id)->first();
    }

    /** True when the operation is in a final status (FR-M07.02-10). */
    public static function isClosed(?Model $operation): bool
    {
        return $operation !== null && in_array($operation->status, (array) LabourSettings::get('closed_operation_statuses'), true);
    }

    /** A row of a contractor's site (batch 28, M45.03) is changed on the pages of that module: it has a trade, overtime or a gang these pages do not know. */
    public static function isSite(?string $operationId): bool
    {
        return self::operation($operationId)?->operation_type === \App\Models\Operation::PROJECT;
    }

    public static function operationLabel(?Model $op): string
    {
        if ($op === null) {
            return '';
        }

        return trim(($op->code ? $op->code.' · ' : '').($op->title ?? ''));
    }

    /** Active assets of some types (land plots, machines): id => "PL-001 উত্তরের জমি". @return array<string, string> */
    public static function assets(array $types, ?string $keep = null, array $ownerships = []): array
    {
        if (! self::has(self::ASSET)) {
            return [];
        }

        return self::query(self::ASSET)
            ->whereIn('asset_type', $types)
            ->when($ownerships !== [], fn ($q) => $q->whereIn('ownership', $ownerships))
            ->where(fn ($q) => $q->where('status', 'active')->when($keep, fn ($q2) => $q2->orWhere('id', $keep)))
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Model $a) => [(string) $a->getKey() => self::assetLabel($a)])
            ->all();
    }

    /** One asset of the open business, or null. */
    public static function asset(?string $id, ?array $types = null): ?Model
    {
        if (! $id || ! self::has(self::ASSET)) {
            return null;
        }

        return self::query(self::ASSET)
            ->when($types, fn ($q) => $q->whereIn('asset_type', $types))
            ->whereKey($id)->first();
    }

    public static function assetLabel(?Model $asset): string
    {
        if ($asset === null) {
            return '';
        }

        return trim(($asset->code ? $asset->code.' ' : '').($asset->name ?? ''));
    }

    /** Recent activities to link a row to (optional): id => "১২-১২-২০২৬ · নিড়ানি · CC-…". @return array<string, string> */
    public static function recentActivities(?string $operationId = null, ?string $keep = null): array
    {
        if (! self::has(self::ACTIVITY)) {
            return [];
        }

        $since = now('Asia/Dhaka')->subDays(60)->toDateString();

        return self::query(self::ACTIVITY)
            ->where(fn ($q) => $q->where('done_on', '>=', $since)->when($keep, fn ($q2) => $q2->orWhere('id', $keep)))
            ->when($operationId, fn ($q) => $q->where('operation_id', $operationId))
            ->orderByDesc('done_on')
            ->limit(100)
            ->get()
            ->mapWithKeys(fn (Model $a) => [(string) $a->getKey() => self::activityLabel($a)])
            ->all();
    }

    public static function activity(?string $id): ?Model
    {
        if (! $id || ! self::has(self::ACTIVITY)) {
            return null;
        }

        return self::query(self::ACTIVITY)->whereKey($id)->first();
    }

    public static function activityLabel(?Model $activity): string
    {
        if ($activity === null) {
            return '';
        }

        $date = $activity->done_on ? Display::date(\Illuminate\Support\Carbon::parse($activity->done_on)) : '';
        $type = __('workers.activity_types.'.$activity->activity_type);
        $type = str_starts_with($type, 'workers.') ? (string) $activity->activity_type : $type;

        return mb_trim($date.' · '.$type.($activity->notes ? ' · '.\Illuminate\Support\Str::limit((string) $activity->notes, 30) : ''), ' ·');
    }
}
