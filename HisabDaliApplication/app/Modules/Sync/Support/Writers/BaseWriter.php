<?php

namespace App\Modules\Sync\Support\Writers;

use App\Models\Business;
use App\Models\User;
use App\Modules\Sync\Support\SyncErrors;
use App\Modules\Sync\Support\SyncScope;
use App\Modules\Sync\Support\SyncWriteException;
use App\Support\BanglaInput;
use App\Support\Sync\HasClientId;
use App\Support\Sync\ClientIdConflict;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ReflectionMethod;
use Throwable;

/**
 * The shared steps of every writer (see SyncWriter): pick the step from the
 * op, run it in one transaction, and turn the owning modules' rule
 * exceptions into SyncWriteException with its §3.0.3 code. A subclass
 * fills in the steps its entity allows; the rest answer UNSUPPORTED_ACTION.
 *
 * SyncInbox (Agent D) knows three ops; the SRS's six actions (M25.05
 * `action`) reach a writer as:
 *     create                      → createRecord
 *     update                      → updateRecord
 *     update with data.status = "archived" (archive)            → archiveRecord
 *     update with data.status = another status (transition)     → transitionRecord (data.on, data.reason)
 *     delete of an entity that reverses (voucher, harvest)      → reverseRecord (data.reason)
 *     delete of any other entity                                → deleteRecord
 * The push endpoint turns archive, transition and reverse into these.
 *
 * Create is idempotent on its own as well: a record that already has this
 * id or client_uuid is answered as it is (FR-ID-03; D's Idempotency answers
 * repeats before the writer is reached). Added by hand.
 */
abstract class BaseWriter implements SyncWriter
{
    /** Fields a status change may carry beside status. */
    protected const STEP_FIELDS = ['status', 'to', 'on', 'reason', 'id'];

    /** Entity key in SyncEntities. */
    abstract protected function entity(): string;

    /** Eloquent class of the entity. @return class-string<Model> */
    abstract protected function model(): string;

    /** Columns that decide module and keys. @return list<string> */
    protected function typeFields(): array
    {
        return [];
    }

    protected function createRecord(Business $b, User $u, array $data, string $clientUuid): Model
    {
        throw $this->unsupported();
    }

    protected function updateRecord(Business $b, User $u, Model $record, array $data): Model
    {
        throw $this->unsupported();
    }

    protected function archiveRecord(Business $b, User $u, Model $record, array $data): Model
    {
        throw $this->unsupported();
    }

    protected function deleteRecord(Business $b, User $u, Model $record, array $data): void
    {
        throw $this->unsupported();
    }

    protected function reverseRecord(Business $b, User $u, Model $record, string $reason, array $data): Model
    {
        throw $this->unsupported();
    }

    protected function transitionRecord(Business $b, User $u, Model $record, string $to, ?string $reason, array $data): Model
    {
        throw $this->unsupported();
    }

    /**
     * SyncInbox's callable writer: fn (op, business, user, data, clientUuid, record).
     * Throws ValidationException (field errors), ModelNotFoundException,
     * SyncWriteException (a module rule, with its code) or, for anything
     * unexpected, the original exception (SERVER_ERROR, retried).
     */
    public function __invoke(string $op, Business $business, User $user, array $data, string $clientUuid, ?Model $record = null): ?Model
    {
        try {
            return DB::transaction(fn () => $this->step($op, $business, $user, $data, strtolower($clientUuid), $record));
        } catch (ValidationException|ModelNotFoundException|AuthorizationException|ClientIdConflict|SyncWriteException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw SyncWriteException::rule($e) ?? $e;
        }
    }

    /** The step for an op (also archive, reverse and transition by name, for callers that know them). */
    protected function step(string $op, Business $b, User $u, array $data, string $clientUuid, ?Model $record): ?Model
    {
        if ($op === 'create') {
            if (! Str::isUuid($clientUuid)) {
                throw SyncWriteException::invalid(['client_uuid' => __('sync.errors.client_uuid')]);
            }

            return $this->find($b, $clientUuid) ?? $this->createRecord($b, $u, $data, $clientUuid);
        }

        $record ??= $this->find($b, (string) ($data['id'] ?? '')) ?? throw SyncWriteException::notFound();

        return match ($op) {
            'update' => $this->changed($b, $u, $record, $data),
            'delete' => $this->removed($b, $u, $record, $data),
            'archive' => $this->archiveRecord($b, $u, $record, $data),
            'reverse' => $this->reverseRecord($b, $u, $record, $this->reason($data), $data),
            'transition' => $this->transitionRecord($b, $u, $record, $this->target($data), $this->optionalReason($data), $data),
            default => throw $this->unsupported(),
        };
    }

    /** An update; a new status alone is an archive or a transition. */
    protected function changed(Business $b, User $u, Model $record, array $data): Model
    {
        $to = $data['status'] ?? null;

        if (is_string($to) && $to !== '' && $to !== (string) $record->getAttribute('status')) {
            if (array_diff_key($data, array_flip(self::STEP_FIELDS)) !== []) {
                throw SyncWriteException::invalid(['status' => __('sync.errors.status_alone')]);
            }

            return $to === 'archived'
                ? $this->archiveRecord($b, $u, $record, $data)
                : $this->transitionRecord($b, $u, $record, $to, $this->optionalReason($data), $data);
        }

        unset($data['status'], $data['to'], $data['on'], $data['reason']);

        return $this->updateRecord($b, $u, $record, $data);
    }

    /** A delete: the reversal of an entity that reverses, else the delete. */
    protected function removed(Business $b, User $u, Model $record, array $data): ?Model
    {
        if ($this->reverses()) {
            return $this->reverseRecord($b, $u, $record, $this->reason($data), $data);
        }

        $this->deleteRecord($b, $u, $record, $data);

        return null;
    }

    /** Does this entity reverse instead of delete (it has its own reverseRecord)? */
    public function reverses(): bool
    {
        return (new ReflectionMethod($this, 'reverseRecord'))->getDeclaringClass()->getName() !== self::class;
    }

    private function target(array $data): string
    {
        $to = $data['to'] ?? $data['status'] ?? null;

        if (! is_string($to) || $to === '') {
            throw SyncWriteException::invalid(['to' => __('sync.errors.to_required')]);
        }

        return $to;
    }

    private function optionalReason(array $data): ?string
    {
        $reason = isset($data['reason']) ? trim((string) BanglaInput::text((string) $data['reason'])) : '';

        return $reason === '' ? null : $reason;
    }

    public function find(Business $business, string $id): ?Model
    {
        $id = strtolower(trim($id));

        if (! Str::isUuid($id)) {
            return null;
        }

        $class = $this->model();
        /** @var Model $model */
        $model = new $class;
        $query = $model->newQueryWithoutScopes()->where($model->qualifyColumn('business_id'), $business->getKey());

        if (in_array(HasClientId::class, class_uses_recursive($class), true)) {
            $query->where(fn ($w) => $w->whereKey($id)->orWhere($model->qualifyColumn('client_uuid'), $id));
        } else {
            $query->whereKey($id);
        }

        $found = $query->first();

        // A soft-deleted record is gone for the phone.
        return $found && method_exists($found, 'trashed') && $found->trashed() ? null : $found;
    }

    public function current(Model $record): array
    {
        return SyncScope::present($this->entity(), $record);
    }

    public function describe(Model $record): array
    {
        return $record->only($this->typeFields());
    }

    // ---------------------------------------------------------------- helpers for subclasses

    /** The reason of a reverse (10–250 characters is checked by the service). */
    protected function reason(array $data): string
    {
        $reason = trim((string) BanglaInput::text((string) ($data['reason'] ?? '')));

        if ($reason === '') {
            throw SyncWriteException::invalid(['reason' => __('sync.errors.reason_required')]);
        }

        return $reason;
    }

    protected function unsupported(): SyncWriteException
    {
        return new SyncWriteException(SyncErrors::UNSUPPORTED_ACTION);
    }

    /**
     * The record as the online form would show it: raw column values, JSON
     * decoded, money also in taka under the name without _paisa (an update
     * may send only the fields it changes; these fill in the rest). A decimal
     * column loses its closing zeros ("20.0000" → "20"), as the form's rules
     * allow fewer decimals than the column holds.
     *
     * @return array<string, mixed>
     */
    protected function formValues(Model $record): array
    {
        $out = [];
        $casts = $record->getCasts();

        foreach ($record->getAttributes() as $key => $value) {
            if (is_string($value) && str_contains($value, '.') && str_starts_with((string) ($casts[$key] ?? ''), 'decimal')) {
                $value = rtrim(rtrim($value, '0'), '.');
            }

            if (is_string($value) && $value !== '' && ($value[0] === '{' || $value[0] === '[')) {
                $decoded = json_decode($value, true);
                $value = json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
            }

            $out[$key] = $value;

            if (str_ends_with($key, '_paisa') && is_numeric($value)) {
                $out[substr($key, 0, -6)] = number_format(((int) $value) / 100, 2, '.', '');
            }
        }

        unset($out['created_at'], $out['updated_at'], $out['version']);

        return $out;
    }

    /** Payload over the record's form values, for an update that sends only what changed. */
    protected function merged(Model $record, array $data, array $keep = []): array
    {
        $values = $keep === [] ? $this->formValues($record) : array_intersect_key($this->formValues($record), array_flip($keep));

        return array_replace($values, array_diff_key($data, array_flip(['id', 'business_id', 'client_uuid', 'version'])));
    }

    /** Call a private or protected method of a module's class, so its own code is reused, not copied. */
    protected function call(object|string $target, string $method, mixed ...$args): mixed
    {
        $reflection = new ReflectionMethod($target, $method);

        return $reflection->invoke($reflection->isStatic() ? null : (is_object($target) ? $target : app($target)), ...$args);
    }

    /**
     * Set the phone's id on a record just made by a service that does not
     * take one. HasClientId has already given such a record an id of its
     * own, which nobody knows yet, so it is replaced: without the phone's id
     * a later reverse or update from the phone would not find the record.
     * Saved without events: it is still the same first save (no new version).
     */
    protected function keepClientId(Model $record, string $clientUuid): Model
    {
        if (in_array(HasClientId::class, class_uses_recursive($record), true) && $record->getAttribute('client_uuid') !== $clientUuid) {
            $record->forceFill(['client_uuid' => $clientUuid])->saveQuietly();
        }

        return $record;
    }
}
