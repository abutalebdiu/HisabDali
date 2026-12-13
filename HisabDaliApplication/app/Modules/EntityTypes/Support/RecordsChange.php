<?php

namespace App\Modules\EntityTypes\Support;

use App\Models\AuditLog;
use App\Support\Audit\Audit;
use App\Support\Fields\FieldsVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M31.06 Every saved change to a type or a field (FR-M31.06-12): in one
 * transaction the change is saved, "fields.version" goes up by one and the
 * audit event is written with the old and new definition, the reason and
 * the new version. The history on the show pages is read back from the
 * audit log. Added by hand.
 */
trait RecordsChange
{
    /**
     * @param  \Closure(): void  $save  writes the change
     * @param  \Closure(): array<string, mixed>  $after  the definition after saving
     * @param  array<string, mixed>  $before
     */
    protected function recordChange(Model $subject, string $event, string $summary, array $before, \Closure $save, \Closure $after, string $reason): int
    {
        return DB::transaction(function () use ($subject, $event, $summary, $before, $save, $after, $reason) {
            $save();
            $version = FieldsVersion::bump();

            Audit::record(
                $event,
                $subject,
                summary: $summary,
                changes: Audit::compare(self::flat($before), self::flat($after())),
                meta: ['reason' => $reason, 'fields_version' => $version],
                business: false,
            );

            return $version;
        });
    }

    /** The last changes of one type or field, newest first, from the audit log. @return Collection<int, AuditLog> */
    protected function history(string $subjectType, string $id): Collection
    {
        return AuditLog::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $id)
            ->latest('created_at')
            ->limit((int) config('hisabdali.entity_types.history_rows', 20))
            ->get();
    }

    /**
     * JSON values and times as text, so the audit log keeps them readable.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function flat(array $values): array
    {
        return array_map(fn ($v) => match (true) {
            is_array($v) => json_encode($v, JSON_UNESCAPED_UNICODE),
            $v instanceof \DateTimeInterface => $v->format(DATE_ATOM),
            default => $v,
        }, $values);
    }
}
