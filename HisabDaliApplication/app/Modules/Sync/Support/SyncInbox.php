<?php

namespace App\Modules\Sync\Support;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Modules\Sync\Models\SyncConflict;
use App\Modules\Sync\Support\Writers\SyncWriter;
use App\Support\Audit\Audit;
use App\Support\Sync\ClientId;
use App\Support\Sync\ClientIdConflict;
use App\Support\Sync\HasClientId;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * M25.02 / M25.03 / M25.04 One incoming change from a device (sync contract,
 * batch 8). Added by hand. Idempotent on (business_id, client_uuid); never
 * throws for a bad change: it always returns a result row.
 *
 * WRITER CONTRACT (the brief's assumption, then aligned with Agent C's files):
 *  1. SyncEntities::get($entity) gives 'model', 'writer', 'push', 'actions'
 *     (action => permission key), 'module_key'; module and keys are read
 *     through SyncEntities::moduleFor() / permissionFor() with the record's
 *     type fields (SyncWriter::describe). Optional pass-through keys read here
 *     and by ConflictRule: 'conflict_class', 'merge_groups', 'merge_sets'
 *     (FR-M25.04-01). An entry without 'actions' may give 'module' and
 *     'permissions' => [op => key] instead.
 *  2. 'writer' is, in this order:
 *     a. Agent C's Writers\SyncWriter: $writer($b, $u, $change) returning
 *        ['server_id', 'version', 'record', 'flags', 'noop'], throwing only
 *        SyncWriteException; find(), current() (ConflictRule's $server) and
 *        describe() are used too. SyncInbox passes the change with 'op',
 *        'client_uuid', 'data' (for an update: the merged data) and
 *        'record_id' (the locked record's id) filled in;
 *     b. the brief's assumed object:
 *            create(Business $b, User $u, array $data, string $clientUuid): Model
 *            update(Model $record, array $data): Model
 *            delete(Model $record): void
 *        (archive / reverse / transition as $writer->{op}(Model, array));
 *     c. a callable fn (string $op, Business, User, array $data, string $clientUuid, ?Model $record): ?Model.
 *  3. client_uuid is the change's own UUID (the SRS's op_id). For a create
 *     it is also the new record's client_uuid (FR-ID-02, -03). Other ops
 *     name their record in 'record_id' (beside 'data'), or in data['id']:
 *     the server id or the record's client_uuid.
 *  4. An update may carry 'base_values' (MS3 builds, FR-M25.04-02) beside
 *     'base_version'; 'resolves_client_uuid' (the SRS's resolves_op_id)
 *     closes the conflict it settles.
 *
 * Steps:
 *  1. bad shape → rejected VALIDATION_FAILED (not stored without a valid UUID);
 *  2. Idempotency::seen() → the stored final answer, replayed (status
 *     duplicate for a change applied before; FR-M25.03-01);
 *  3. entity unknown or pull-only → rejected; module off → MODULE_DISABLED
 *     (held, not final); declared permission missing → FORBIDDEN;
 *  4. create: an existing record with this client id → duplicate (same
 *     data) or ID_CONFLICT (FR-ID-03); else writer->create(); then the
 *     look-alike check (possible_duplicate, FR-M25.03-08);
 *  5. update: lock the record (FOR UPDATE); missing → NOT_FOUND and a
 *     "deleted" conflict row; posted class → INVALID_TRANSITION; final
 *     status → INVALID_TRANSITION and a "closed" conflict row; else
 *     ConflictRule::resolve(): take_incoming / merge → writer->update(),
 *     keep_server → applied + noop, flag → conflict (VERSION_CONFLICT) with
 *     both versions and who changed each field (audit log), stored in
 *     sync_conflicts; a merge that breaks a rule → conflict merged_invalid;
 *  6. delete: missing or already closed → applied + noop; a posted entry
 *     already reversed → INVALID_TRANSITION with who reversed it
 *     (FR-M25.04-08, superseded); else the writer's delete;
 *     archive / reverse / transition: missing → NOT_FOUND, reversed first →
 *     INVALID_TRANSITION with who, final status → INVALID_TRANSITION, else
 *     the writer (its service checks the transition);
 *  7. errors: SyncWriteException keeps its code (VALIDATION_FAILED,
 *     PERIOD_LOCKED, INSUFFICIENT_STOCK, INVALID_TRANSITION …, final);
 *     ValidationException and module rule errors → VALIDATION_FAILED;
 *     anything else → SERVER_ERROR with a trace id and support code (not
 *     final; SyncFailures counts it, stuck at 5);
 *  8. Idempotency::remember() the answer.
 *
 * Result: ['client_uuid', 'status' => applied|duplicate|conflict|rejected,
 * 'server_id', 'version', 'error', 'conflict'] plus 'error_code', 'flags',
 * 'merged_fields', 'noop', 'replayed', 'errors' (per field), 'current'
 * (INVALID_TRANSITION), 'support_code' (SERVER_ERROR) and 'record' (the
 * writer's phone-shape record, mobiles masked).
 */
final class SyncInbox
{
    /** SyncEntities::ACTIONS (Agent C). */
    public const OPS = ['create', 'update', 'archive', 'delete', 'reverse', 'transition'];

    /**
     * @param  array<string, mixed>  $change  ['entity', 'op', 'client_uuid', 'base_version', 'data', 'device_uuid', 'client_time']
     *                                        and optionally 'record_id', 'base_values', 'resolves_client_uuid'
     * @return array<string, mixed>
     */
    public static function apply(Business $b, User $u, array $change): array
    {
        $uuid = strtolower(trim((string) ($change['client_uuid'] ?? '')));
        $entity = trim((string) ($change['entity'] ?? ''));
        $op = (string) ($change['op'] ?? '');

        // Agent C's push sends archive / transition / reverse as op update / delete with the SRS
        // 'action' beside it; the action decides, so the writer's own archive(), transition() or reverse() runs.
        $action = strtolower((string) ($change['action'] ?? ''));
        if (in_array($action, ['archive', 'transition', 'reverse'], true)) {
            $op = $action;
            $change['op'] = $action;
            if ($action === 'transition' && is_array($change['data'] ?? null) && ! isset($change['data']['to']) && isset($change['data']['status'])) {
                $change['data']['to'] = $change['data']['status'];
            }
        }

        if (! ClientId::isValid($uuid)) {
            return self::rejected($uuid, 'VALIDATION_FAILED', __('sync_conflicts.errors.bad_uuid'));
        }

        try {
            if (($stored = Idempotency::seen($b, $uuid)) !== null) {
                return self::replay($stored);
            }
        } catch (Throwable $e) {
            Log::warning('Sync receipt could not be read', ['client_uuid' => $uuid, 'error' => $e->getMessage()]);
        }

        $result = self::run($b, $u, $change, $uuid, $entity, $op);

        try {
            Idempotency::remember($b, $uuid, $result + [
                '_entity' => $entity,
                '_op' => $op,
                '_user_id' => $u->getKey(),
                '_device_uuid' => $change['device_uuid'] ?? null,
                '_client_time' => $change['client_time'] ?? null,
                '_payload_hash' => is_array($change['data'] ?? null) ? ClientId::hash($change['data']) : null,
            ]);

            if (in_array($result['status'], ['applied', 'duplicate'], true)) {
                SyncFailures::applied($b, $uuid);
            }
        } catch (Throwable $e) {
            Log::warning('Sync receipt could not be stored', ['client_uuid' => $uuid, 'error' => $e->getMessage()]);
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private static function run(Business $b, User $u, array $change, string $uuid, string $entity, string $op): array
    {
        if ($entity === '' || ! is_array($change['data'] ?? [])) {
            return self::rejected($uuid, 'VALIDATION_FAILED', __('sync_conflicts.errors.bad_change'));
        }

        if (! in_array($op, self::OPS, true)) {
            return self::rejected($uuid, 'UNSUPPORTED_ACTION', __('sync_conflicts.errors.bad_change'));
        }

        $entry = self::entry($entity);
        if ($entry === null || empty($entry['model'])) {
            return self::rejected($uuid, 'UNKNOWN_ENTITY', __('sync_conflicts.errors.unknown_entity', ['entity' => $entity]));
        }

        if (($entry['push'] ?? true) === false) {
            return self::rejected($uuid, 'UNSUPPORTED_ACTION', __('sync_conflicts.errors.unknown_entity', ['entity' => $entity]));
        }

        if (($b->status ?? 'active') === 'suspended') {
            return self::rejected($uuid, 'BUSINESS_SUSPENDED', __('sync_conflicts.errors.suspended'));
        }

        $data = (array) ($change['data'] ?? []);
        $merging = false;

        try {
            if (($refused = self::gate($b, $u, $entity, $entry, $op, $change, $data)) !== null) {
                return self::rejected($uuid, $refused[0], $refused[1]);
            }

            $result = match ($op) {
                'create' => self::create($b, $u, $entity, $entry, $change, $data, $uuid),
                'update' => self::update($b, $u, $entity, $entry, $change, $data, $uuid, $merging),
                'delete' => self::delete($b, $u, $entity, $entry, $change, $data, $uuid),
                default => self::act($b, $u, $entity, $entry, $op, $change, $data, $uuid), // archive, reverse, transition
            };
        } catch (SyncWriteException $e) {
            // Agent C's writers throw only this (SyncWriteException::from() maps the modules' own errors).
            if ($e->code() === 'VALIDATION_FAILED' && $merging) {
                return self::mergedInvalid($b, $u, $entity, $entry, $change, $data, $uuid, $e->fields, $e->getMessage());
            }

            if ($e->code() === 'SERVER_ERROR') {
                return self::serverError($b, $u, $uuid, $entity, $op, $e->getPrevious() ?? $e, $change);
            }

            return self::rejected($uuid, $e->code(), $e->getMessage(), $e->fields !== [] ? ['errors' => $e->fields] : []);
        } catch (ValidationException $e) {
            if ($merging) {
                return self::mergedInvalid($b, $u, $entity, $entry, $change, $data, $uuid, $e->errors(), $e->getMessage());
            }

            return self::rejected($uuid, 'VALIDATION_FAILED', $e->getMessage(), ['errors' => $e->errors()]);
        } catch (ClientIdConflict $e) {
            return self::rejected($uuid, ClientIdConflict::CODE, $e->toError()['message']);
        } catch (ModelNotFoundException) {
            return self::rejected($uuid, 'NOT_FOUND', __('sync_conflicts.errors.not_found'));
        } catch (AuthorizationException) {
            return self::rejected($uuid, 'FORBIDDEN', __('sync_conflicts.errors.forbidden'));
        } catch (InvalidArgumentException $e) {
            return self::rejected($uuid, 'VALIDATION_FAILED', $e->getMessage());
        } catch (Throwable $e) {
            if ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500) {
                return self::rejected($uuid, $e->getStatusCode() === 403 ? 'FORBIDDEN' : 'VALIDATION_FAILED', $e->getMessage() ?: __('sync_conflicts.errors.bad_change'));
            }

            if (($message = self::ruleMessage($e)) !== null) {
                return self::rejected($uuid, 'VALIDATION_FAILED', $message);
            }

            return self::serverError($b, $u, $uuid, $entity, $op, $e, $change);
        }

        if (! empty($change['resolves_client_uuid']) && in_array($result['status'], ['applied', 'duplicate'], true)) {
            self::closeResolved($b, $u, (string) $change['resolves_client_uuid'], $uuid);
        }

        return $result;
    }

    /**
     * Module and permission check of one change (FR-M25.05-03/-04), with the
     * record's own type fields for an update (a voucher's type decides its keys).
     * Uses SyncEntities::moduleFor() / permissionFor() when the entry has
     * 'actions' (Agent C's shape), else the assumed 'module' / 'permissions' keys.
     *
     * @return array{0: string, 1: string}|null [code, text] when refused
     */
    private static function gate(Business $b, User $u, string $entity, array $entry, string $op, array $change, array $data): ?array
    {
        $typeData = $data;
        if ($op !== 'create') {
            $record = self::find($b, $entry, $change, $data, lock: false);
            $writer = self::writerOf($entry);
            if ($record && $writer instanceof SyncWriter) {
                $typeData = $writer->describe($record) + $data;
            } elseif ($record) {
                $typeData = $record->attributesToArray() + $data;
            }
        }

        $c = array_key_exists('actions', $entry) && class_exists(SyncEntities::class);

        $module = $c ? SyncEntities::moduleFor($entity, $typeData, $op) : ($entry['module'] ?? null);
        if (is_string($module) && $module !== '' && class_exists(\App\Modules\Reports\Support\ModuleSwitch::class)
            && ! \App\Modules\Reports\Support\ModuleSwitch::on($b, $module)) {
            return ['MODULE_DISABLED', __('sync_conflicts.errors.module_off')];
        }

        $need = $c ? SyncEntities::permissionFor($entity, $op, $typeData) : (((array) ($entry['permissions'] ?? []))[$op] ?? null);
        if ($need === false) {
            return ['UNSUPPORTED_ACTION', __('sync_conflicts.errors.forbidden')];
        }

        $keys = array_values(array_filter((array) $need, fn ($k) => is_string($k) && $k !== ''));
        if ($keys !== [] && ! collect($keys)->contains(fn (string $k) => SyncAccess::allows($b, $u, $k))) {
            return ['FORBIDDEN', __('sync_conflicts.errors.forbidden')];
        }

        return null;
    }

    /** @return array<string, mixed> */
    private static function create(Business $b, User $u, string $entity, array $entry, array $change, array $data, string $uuid): array
    {
        $model = (string) $entry['model'];

        if (in_array(HasClientId::class, class_uses_recursive($model), true)) {
            $existing = $model::withoutGlobalScopes()->where('business_id', $b->getKey())
                ->where((new $model)->clientIdColumn(), $uuid)->first();

            if ($existing) {
                // FR-ID-03: the same record sent again after its answer expired. Columns only; lines and the like are the writer's.
                $columns = array_intersect_key($data, $existing->getAttributes());
                unset($columns['id'], $columns['business_id'], $columns['created_at'], $columns['updated_at']);
                if (! $existing->clientPayloadMatches($columns)) {
                    throw new ClientIdConflict($model, $uuid);
                }

                return self::result($uuid, 'duplicate', $existing, ['replayed' => true]);
            }
        }

        $done = DB::transaction(fn () => self::write('create', $entry, $b, $u, $change, $data, $uuid, null));
        $record = $done['record'];

        if (! $record instanceof Model) {
            throw new \UnexpectedValueException("The {$entity} writer returned no record.");
        }

        if (($done['out']['noop'] ?? false) === true) {
            return self::result($uuid, 'duplicate', $record, self::fromWriter($done['out']) + ['replayed' => true]);
        }

        $flags = [];
        try {
            if (LookAlike::kindOf($record) !== null && LookAlike::check($record, (string) $u->getKey()) !== null) {
                $flags[] = LookAlike::FLAG;
            }
        } catch (Throwable $e) {
            Log::warning('Look-alike check failed', ['entity' => $entity, 'id' => $record->getKey(), 'error' => $e->getMessage()]);
        }

        $extra = self::fromWriter($done['out']);
        $extra['flags'] = array_values(array_unique([...($extra['flags'] ?? []), ...LookAlike::flags($record), ...$flags]));

        return self::result($uuid, 'applied', $record, $extra);
    }

    /** @return array<string, mixed> */
    private static function update(Business $b, User $u, string $entity, array $entry, array $change, array $data, string $uuid, bool &$merging): array
    {
        $class = ConflictRule::classOf($entity);

        return DB::transaction(function () use ($b, $u, $entity, $entry, $change, $data, $uuid, $class, &$merging) {
            $record = self::find($b, $entry, $change, $data, lock: true);

            if ($record === null) {
                self::storeConflict($b, $u, $entity, $change, $uuid, 'deleted', null, [], [], 'not_found');

                return self::rejected($uuid, 'NOT_FOUND', __('sync_conflicts.errors.deleted'));
            }

            if ($class === ConflictRule::POSTED) {
                return self::rejected($uuid, 'INVALID_TRANSITION', __('sync_conflicts.errors.posted'), ['current' => self::publicRecord($record)]);
            }

            if (self::isFinal($record)) {
                self::storeConflict($b, $u, $entity, $change, $uuid, 'closed', $record, [], [], 'closed');

                return self::rejected($uuid, 'INVALID_TRANSITION', __('sync_conflicts.msg.closed', ['status' => (string) $record->getAttribute('status')]),
                    ['current' => self::publicRecord($record)]);
            }

            unset($data['id']);
            $rule = ConflictRule::resolve($entity, self::serverValues($entry, $record), [
                'data' => $data,
                'base_values' => is_array($change['base_values'] ?? null) ? $change['base_values'] : null,
                'base_version' => $change['base_version'] ?? null,
            ]);

            switch ($rule['action']) {
                case 'keep_server':
                    return self::result($uuid, 'applied', $record, ['noop' => true]);

                case 'flag':
                    $conflicts = self::whoChanged($b, $record, $rule['data']['conflicts'] ?? []);
                    self::storeConflict($b, $u, $entity, $change, $uuid, 'fields', $record, $conflicts, $rule['clean_fields'], $rule['reason']);

                    return self::conflict($uuid, $record, $conflicts, $rule['clean_fields'], $rule['reason']);

                default: // take_incoming, merge
                    $merging = $rule['action'] === 'merge';
                    $done = DB::transaction(fn () => self::write('update', $entry, $b, $u, $change, $rule['data'], $uuid, $record));
                    $saved = $done['record'] ?? $record->refresh();

                    if ($merging) {
                        Audit::record('core.sync.conflict.merged', $saved,
                            summary: __('sync_conflicts.audit.merged', ['fields' => implode(', ', array_keys($rule['data']))], 'bn'),
                            meta: ['entity' => $entity, 'client_uuid' => $uuid, 'fields' => array_keys($rule['data']), 'kept_from_other_side' => $rule['merged_fields']],
                            business: $b, actor: $u);
                    }

                    return self::result($uuid, 'applied', $saved, self::fromWriter($done['out']) + ($merging ? ['merged_fields' => $rule['merged_fields']] : []));
            }
        });
    }

    /** @return array<string, mixed> */
    private static function delete(Business $b, User $u, string $entity, array $entry, array $change, array $data, string $uuid): array
    {
        return DB::transaction(function () use ($b, $u, $entity, $entry, $change, $data, $uuid) {
            $record = self::find($b, $entry, $change, $data, lock: true);

            if ($record === null) {
                return self::result($uuid, 'applied', null, ['noop' => true]);
            }

            if (ConflictRule::classOf($entity) === ConflictRule::POSTED && $record->getAttribute('status') === 'reversed') {
                return self::alreadyReversed($uuid, $record);
            }

            if (self::isFinal($record)) {
                return self::result($uuid, 'applied', $record, ['noop' => true]);
            }

            $done = DB::transaction(fn () => self::write('delete', $entry, $b, $u, $change, $data, $uuid, $record));
            $fresh = $record->exists ? $record->newQueryWithoutScopes()->whereKey($record->getKey())->first() : null;

            return self::result($uuid, 'applied', $fresh, self::fromWriter($done['out']) + ['server_id' => (string) $record->getKey()]);
        });
    }

    /**
     * archive, reverse, transition: no field merge; the record must still be
     * there and open. A reverse of an entry someone reversed first is
     * INVALID_TRANSITION with who did it (FR-M25.04-08; the phone closes its
     * op as superseded). The writer's service checks the transition itself.
     *
     * @return array<string, mixed>
     */
    private static function act(Business $b, User $u, string $entity, array $entry, string $op, array $change, array $data, string $uuid): array
    {
        return DB::transaction(function () use ($b, $u, $entry, $op, $change, $data, $uuid) {
            $record = self::find($b, $entry, $change, $data, lock: true);

            if ($record === null) {
                return self::rejected($uuid, 'NOT_FOUND', __('sync_conflicts.errors.deleted'));
            }

            if ($op === 'reverse' && $record->getAttribute('status') === 'reversed') {
                return self::alreadyReversed($uuid, $record);
            }

            if ($op === 'archive' && $record->getAttribute('status') === 'archived') {
                return self::result($uuid, 'applied', $record, ['noop' => true]);
            }

            if (self::isFinal($record)) {
                return self::rejected($uuid, 'INVALID_TRANSITION', __('sync_conflicts.msg.closed', ['status' => (string) $record->getAttribute('status')]),
                    ['current' => self::publicRecord($record)]);
            }

            $done = DB::transaction(fn () => self::write($op, $entry, $b, $u, $change, $data, $uuid, $record));

            return self::result($uuid, 'applied', $done['record'] ?? $record->refresh(), self::fromWriter($done['out']));
        });
    }

    /** @return array<string, mixed> */
    private static function alreadyReversed(string $uuid, Model $record): array
    {
        return self::rejected($uuid, 'INVALID_TRANSITION', __('sync_conflicts.msg.already_reversed', [
            'number' => (string) ($record->getAttribute('number') ?? ''),
            'by' => (string) ($record->getAttribute('reversed_by') ? User::query()->whereKey($record->getAttribute('reversed_by'))->value('name') : ''),
        ]), ['current' => self::publicRecord($record)]);
    }

    /** @return array<string, mixed> */
    private static function serverError(Business $b, User $u, string $uuid, string $entity, string $op, Throwable $e, array $change): array
    {
        $failure = SyncFailures::record($b, $u, $uuid, $entity, $op, $e, $change['device_uuid'] ?? null);

        return self::rejected($uuid, 'SERVER_ERROR', __('sync_conflicts.errors.server', ['code' => $failure['support_code']]), [
            'trace_id' => $failure['trace_id'],
            'support_code' => $failure['support_code'],
        ]);
    }

    /**
     * A merge of clean fields that breaks a rule of the record (BR-M25.04-11): nothing saved, a conflict.
     *
     * @param  array<string, mixed>  $errors  field => text or list of texts
     * @return array<string, mixed>
     */
    private static function mergedInvalid(Business $b, User $u, string $entity, array $entry, array $change, array $data, string $uuid, array $errors, string $text): array
    {
        $record = self::find($b, $entry, $change, $data, lock: false);
        unset($data['id']);
        $server = $record ? self::serverValues($entry, $record) : [];

        $conflicts = [];
        foreach (array_unique([...array_keys($data), ...array_map('strval', array_keys($errors))]) as $field) {
            $conflicts[] = [
                'field' => $field,
                'base' => data_get((array) ($change['base_values'] ?? []), $field),
                'mine' => data_get($data, $field),
                'theirs' => data_get($server, $field),
                'changed_by' => null,
                'changed_at' => null,
            ];
        }

        $conflicts = $record ? self::whoChanged($b, $record, $conflicts) : $conflicts;
        $rule = collect($errors)->flatten()->first() ?? $text;
        self::storeConflict($b, $u, $entity, $change, $uuid, 'fields', $record, $conflicts, [], 'merged_invalid');

        return self::conflict($uuid, $record, $conflicts, [], 'merged_invalid', is_string($rule) && $rule !== '' ? $rule : null);
    }

    /** The record as ConflictRule compares it: the writer's phone shape (SyncWriter::current) or its attributes, with version. */
    public static function serverValues(array $entry, Model $record): array
    {
        $writer = self::writerOf($entry);
        $server = $writer instanceof SyncWriter ? $writer->current($record) : $record->attributesToArray();

        if (self::hasVersion($record)) {
            $server['version'] = (int) $record->getAttribute('version');
        } else {
            unset($server['version']);
        }

        return $server;
    }

    /** The writer object of an entry (a class name is resolved with app()). */
    private static function writerOf(array $entry): mixed
    {
        $writer = $entry['writer'] ?? null;

        return is_string($writer) && class_exists($writer) ? app($writer) : $writer;
    }

    /**
     * Call the writer of an entity. Agent C's SyncWriter is invoked with the
     * contract change ($writer($b, $u, $change) → ['server_id', 'version',
     * 'record', 'flags', 'noop']); the assumed create/update/delete object and
     * the callable (assumption 2 above) still work.
     *
     * @return array{record: ?Model, out: array<string, mixed>}
     */
    private static function write(string $op, array $entry, Business $b, User $u, array $change, array $data, string $uuid, ?Model $record): array
    {
        $writer = self::writerOf($entry);

        if ($writer instanceof SyncWriter) {
            $out = (array) $writer($b, $u, [
                'op' => $op,
                'client_uuid' => $uuid,
                'data' => $data,
                'record_id' => $record ? (string) $record->getKey() : ($change['record_id'] ?? null),
            ] + $change);

            $found = null;
            if ($op !== 'delete' && is_string($out['server_id'] ?? null) && $out['server_id'] !== '') {
                $found = $writer->find($b, $out['server_id'])
                    ?? ((string) $entry['model'])::withoutGlobalScopes()->where('business_id', $b->getKey())->whereKey($out['server_id'])->first();
            }

            return ['record' => $found, 'out' => $out];
        }

        if (is_object($writer) && ! $writer instanceof \Closure && method_exists($writer, $op)) {
            $saved = match ($op) {
                'create' => $writer->create($b, $u, $data, $uuid),
                'update' => $writer->update($record, $data),
                default => $writer->{$op}($record, $data),
            };

            return ['record' => $saved instanceof Model ? $saved : null, 'out' => []];
        }

        if (is_callable($writer)) {
            $saved = $writer($op, $b, $u, $data, $uuid, $record);

            return ['record' => $saved instanceof Model ? $saved : null, 'out' => []];
        }

        throw new SyncWriteException('UNSUPPORTED_ACTION', __('sync_conflicts.errors.bad_change'));
    }

    /** Result keys taken from a SyncWriter answer (its phone-shape record, flags, noop). @return array<string, mixed> */
    private static function fromWriter(array $out): array
    {
        $extra = [];
        if (array_key_exists('record', $out)) {
            $extra['record'] = is_array($out['record']) ? self::mask($out['record']) : $out['record'];
        }
        if (isset($out['flags']) && is_array($out['flags'])) {
            $extra['flags'] = array_values(array_map('strval', $out['flags']));
        }
        if (array_key_exists('version', $out) && $out['version'] !== null) {
            $extra['version'] = (int) $out['version'];
        }
        if (! empty($out['noop'])) {
            $extra['noop'] = true;
        }

        return $extra;
    }

    /** The record an update or delete names, in this business (archived ones too, soft-deleted ones not). */
    private static function find(Business $b, array $entry, array $change, array $data, bool $lock): ?Model
    {
        $model = (string) $entry['model'];
        $id = (string) ($change['record_id'] ?? $data['id'] ?? '');

        if (! ClientId::isValid($id)) {
            throw new InvalidArgumentException(__('sync_conflicts.errors.no_record_id'));
        }

        $id = strtolower($id);
        $probe = new $model;
        $query = $model::withoutGlobalScopes()->where($probe->qualifyColumn('business_id'), $b->getKey());

        if (in_array(HasClientId::class, class_uses_recursive($model), true) && $probe->clientIdColumn() !== $probe->getKeyName()) {
            $query->where(fn ($q) => $q->where($probe->getQualifiedKeyName(), $id)->orWhere($probe->qualifyColumn($probe->clientIdColumn()), $id));
        } else {
            $query->where($probe->getQualifiedKeyName(), $id);
        }

        $found = ($lock ? $query->lockForUpdate() : $query)->first();

        return $found && method_exists($found, 'trashed') && $found->trashed() ? null : $found;
    }

    private static function isFinal(Model $record): bool
    {
        $status = $record->getAttribute('status');

        return is_string($status) && in_array($status, (array) SyncQueueSettings::get('final_statuses'), true);
    }

    private static function hasVersion(Model $record): bool
    {
        return array_key_exists('version', $record->getAttributes());
    }

    /**
     * Who last changed each conflicting field and when, from the audit log
     * (FR-M25.04-04: changed_by, changed_at).
     *
     * @param  list<array<string, mixed>>  $conflicts
     * @return list<array<string, mixed>>
     */
    private static function whoChanged(Business $b, Model $record, array $conflicts): array
    {
        if ($conflicts === []) {
            return [];
        }

        $logs = AuditLog::query()
            ->where('business_id', $b->getKey())
            ->where('subject_id', (string) $record->getKey())
            ->whereNotNull('changes')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get(['actor_user_id', 'actor_name', 'changes', 'created_at']);

        foreach ($conflicts as $i => $c) {
            $top = explode('.', (string) $c['field'])[0];
            $log = $logs->first(fn (AuditLog $l) => array_key_exists($top, (array) $l->changes) || array_key_exists((string) $c['field'], (array) $l->changes));

            if ($log) {
                $conflicts[$i]['changed_by'] = ['id' => $log->actor_user_id, 'name' => $log->actor_name];
                $conflicts[$i]['changed_at'] = $log->created_at?->toIso8601String();
            }
        }

        return $conflicts;
    }

    /** Keep a server copy of a change that needs a person (page panel.sync_conflicts.*) and audit it. */
    private static function storeConflict(Business $b, User $u, string $entity, array $change, string $uuid, string $kind, ?Model $record, array $conflicts, array $clean, ?string $reason): void
    {
        try {
            DB::transaction(function () use ($b, $u, $entity, $change, $uuid, $kind, $record, $conflicts, $clean, $reason) {
                $row = SyncConflict::withoutGlobalScope('business')->where('business_id', $b->getKey())->where('client_uuid', $uuid)->first() ?? new SyncConflict;
                $row->forceFill([
                    'business_id' => $b->getKey(),
                    'client_uuid' => $uuid,
                    'user_id' => $u->getKey(),
                    'device_uuid' => ClientId::isValid($change['device_uuid'] ?? null) ? strtolower($change['device_uuid']) : null,
                    'entity' => mb_substr($entity, 0, 40),
                    'op' => (string) ($change['op'] ?? 'update'),
                    'record_id' => $record ? (string) $record->getKey() : (string) ($change['record_id'] ?? data_get($change, 'data.id') ?? ''),
                    'kind' => $kind,
                    'status' => SyncConflict::OPEN,
                    'reason' => $reason ? mb_substr($reason, 0, 60) : null,
                    'base_version' => is_numeric($change['base_version'] ?? null) ? (int) $change['base_version'] : null,
                    'server_version' => $record && self::hasVersion($record) ? (int) $record->getAttribute('version') : null,
                    'server_record' => $record ? self::publicRecord($record) : [],
                    // The person's own change, kept whole so "আমারটা রাখুন" can send it again; the page shows mobiles masked.
                    'incoming' => [
                        'data' => (array) ($change['data'] ?? []),
                        'base_values' => is_array($change['base_values'] ?? null) ? $change['base_values'] : null,
                        'base_version' => $change['base_version'] ?? null,
                        'client_time' => $change['client_time'] ?? null,
                    ],
                    'conflicts' => array_values($conflicts),
                    'clean_fields' => array_values($clean),
                ])->save();

                Audit::record('core.sync.conflict.detected', $record ?? $row,
                    summary: __('sync_conflicts.audit.detected', ['entity' => $entity, 'n' => count($conflicts)], 'bn'),
                    meta: ['entity' => $entity, 'client_uuid' => $uuid, 'kind' => $kind, 'class' => ConflictRule::classOf($entity),
                        'fields' => array_column($conflicts, 'field'), 'reason' => $reason],
                    business: $b, actor: $u);
            });
        } catch (Throwable $e) {
            Log::warning('Sync conflict could not be stored', ['client_uuid' => $uuid, 'error' => $e->getMessage()]);
        }
    }

    /** A settling change went through: the conflict it settles is resolved (FR-M25.04-07). */
    private static function closeResolved(Business $b, User $u, string $resolves, string $uuid): void
    {
        if (! ClientId::isValid($resolves)) {
            return;
        }

        $row = SyncConflict::withoutGlobalScope('business')->where('business_id', $b->getKey())
            ->where('client_uuid', strtolower($resolves))->where('status', SyncConflict::OPEN)->first();

        if ($row) {
            SyncConflicts::close($row, $u, SyncConflict::RESOLVED, ['by_change' => $uuid]);
        }
    }

    /** The record as the phone may see it: mobile numbers by their last 4 digits, no hashes. @return array<string, mixed> */
    public static function publicRecord(Model $record): array
    {
        $out = $record->attributesToArray();
        unset($out['client_hash'], $out['password'], $out['remember_token']);

        if (isset($out['reversed_by']) && $out['reversed_by']) {
            $out['reversed_by'] = ['id' => $out['reversed_by'], 'name' => User::query()->whereKey($out['reversed_by'])->value('name')];
        }
        if (array_key_exists('journal_entry_id', $out) && ($out['status'] ?? null) === 'reversed') {
            $out['reversal_entry_id'] = $out['journal_entry_id'];
        }

        return self::mask($out);
    }

    /** Mobile numbers by their last 4 digits (M26.01). */
    public static function mask(array $values): array
    {
        $fields = (array) SyncQueueSettings::get('mobile_fields');

        foreach ($values as $k => $v) {
            if (is_array($v)) {
                $values[$k] = self::mask($v);
            } elseif (in_array($k, $fields, true) && is_string($v) && $v !== '') {
                $digits = preg_replace('/\D+/', '', $v) ?? '';
                unset($values[$k]);
                $values[$k.'_last4'] = substr($digits, -4);
            }
        }

        return $values;
    }

    /** @return array<string, mixed> */
    private static function result(string $uuid, string $status, ?Model $record, array $extra = []): array
    {
        return [
            'client_uuid' => $uuid,
            'status' => $status,
            'server_id' => $record ? (string) $record->getKey() : null,
            'version' => $record && self::hasVersion($record) ? (int) $record->getAttribute('version') : null,
            'error' => null,
            'conflict' => null,
            'error_code' => null,
            'flags' => $record ? LookAlike::flags($record) : [],
            'merged_fields' => [],
            'noop' => false,
            'replayed' => false,
            ...$extra,
        ];
    }

    /** @return array<string, mixed> */
    private static function conflict(string $uuid, ?Model $record, array $conflicts, array $clean, string $reason, ?string $rule = null): array
    {
        return [
            'client_uuid' => $uuid,
            'status' => 'conflict',
            'server_id' => $record ? (string) $record->getKey() : null,
            'version' => $record && self::hasVersion($record) ? (int) $record->getAttribute('version') : null,
            'error' => $reason === 'merged_invalid'
                ? __('sync_conflicts.msg.merge_breaks_rule', ['rule' => (string) $rule])
                : __('sync_conflicts.msg.count', ['n' => 1]),
            'conflict' => array_filter([
                'current' => $record ? self::publicRecord($record) : null,
                'conflicts' => array_values($conflicts),
                'clean_fields' => array_values($clean),
                'reason' => $reason,
                'rule' => $rule,
            ], fn ($v) => $v !== null),
            'error_code' => 'VERSION_CONFLICT',
            'flags' => [],
            'merged_fields' => [],
            'noop' => false,
            'replayed' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function rejected(string $uuid, string $code, string $message, array $extra = []): array
    {
        return [
            'client_uuid' => $uuid,
            'status' => 'rejected',
            'server_id' => null,
            'version' => null,
            'error' => $message,
            'conflict' => null,
            'error_code' => $code,
            'flags' => [],
            'merged_fields' => [],
            'noop' => false,
            'replayed' => false,
            ...$extra,
        ];
    }

    /** A stored answer given again (FR-M25.03-01): applied becomes duplicate, the rest as first given. @return array<string, mixed> */
    private static function replay(array $stored): array
    {
        if (($stored['status'] ?? null) === 'applied') {
            $stored['status'] = 'duplicate';
        }
        $stored['replayed'] = true;

        return $stored;
    }

    /** The person's text for a module's rule refusal (Vouchers, Posting, Stock …), or null for a server fault. */
    private static function ruleMessage(Throwable $e): ?string
    {
        if (class_exists(\App\Modules\Vouchers\Support\Vouchers::class)) {
            $message = \App\Modules\Vouchers\Support\Vouchers::message($e);
            if (is_string($message) && $message !== '') {
                return $message;
            }
        }

        if ($e instanceof \ErrorException || $e instanceof \Illuminate\Database\QueryException || ! str_starts_with(get_class($e), 'App\\')) {
            return null;
        }

        // A module's own rule exception with a text for people (StockException::userMessage(), PostingException::message() …).
        foreach (['userMessage', 'message'] as $method) {
            if (! method_exists($e, $method)) {
                continue;
            }

            $ref = new \ReflectionMethod($e, $method);
            if ($ref->isPublic() && ! $ref->isStatic() && $ref->getNumberOfRequiredParameters() === 0) {
                $text = $e->{$method}();
                if (is_string($text) && $text !== '') {
                    return $text;
                }
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    private static function entry(string $entity): ?array
    {
        if (! class_exists(SyncEntities::class)) {
            return null;
        }

        $entry = SyncEntities::get($entity);

        return is_array($entry) ? $entry : null;
    }
}
