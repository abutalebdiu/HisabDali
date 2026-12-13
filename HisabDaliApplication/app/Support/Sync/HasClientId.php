<?php

namespace App\Support\Sync;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M25.01 Server side of client-side IDs (SRS R1 Part 1 §3.0.5 FR-ID-02,
 * FR-ID-03; Part 2b M25.01). A record made on a phone gets its UUID on the
 * phone; when the phone sends it again (lost answer, retry, two taps) the
 * server must find the first copy instead of making a second one.
 *
 * Use on a model whose table has the client id column (see
 * ClientId::addColumns() for the migration):
 *
 *     class Party extends Model
 *     {
 *         use HasClientId;
 *
 *         // Optional; these are the defaults:
 *         protected string $clientIdColumn = 'client_uuid';       // or 'id' when the phone's UUID is the primary key (FR-ID-02)
 *         protected ?string $clientIdScope = 'business_id';       // null: unique on the whole platform
 *         protected ?string $clientHashColumn = null;             // e.g. 'client_hash' to store the payload hash
 *     }
 *
 *     $party = Party::findOrCreateByClientId($businessId, $op['id'], $payload);
 *     $party->wasRecentlyCreated;   // true: made now; false: the same record came again (replayed)
 *
 * Rules:
 *  - the client id is a UUID; anything else is refused (InvalidArgumentException);
 *  - it is unique per business (unique index on business_id + client_uuid);
 *  - the same client id with the same payload returns the stored record
 *    (FR-ID-03 "replayed"); with a different payload it throws
 *    ClientIdConflict (error code ID_CONFLICT);
 *  - two copies arriving at the same moment: the unique index stops the
 *    second insert, which then finds and returns the first;
 *  - records made on the web panel get a fresh UUIDv7 client id when they
 *    have none, so the column is always filled.
 *
 * Payload comparison: with $clientHashColumn the stored SHA-256 of the
 * normalized payload is compared (ClientId::hash()); without it the payload
 * values are compared with the record's current values, field by field.
 */
trait HasClientId
{
    public static function bootHasClientId(): void
    {
        static::creating(function (Model $model): void {
            $column = $model->clientIdColumn();

            if (blank($model->getAttribute($column)) && $column !== $model->getKeyName()) {
                $model->setAttribute($column, (string) Str::uuid7());
            }
        });
    }

    /** Column holding the phone's UUID. */
    public function clientIdColumn(): string
    {
        return property_exists($this, 'clientIdColumn') ? $this->clientIdColumn : 'client_uuid';
    }

    /** Column the client id is unique within (business_id), or null for the whole platform. */
    public function clientIdScope(): ?string
    {
        return property_exists($this, 'clientIdScope') ? $this->clientIdScope : 'business_id';
    }

    /** Column holding the payload hash, or null to compare values. */
    public function clientHashColumn(): ?string
    {
        return property_exists($this, 'clientHashColumn') ? $this->clientHashColumn : null;
    }

    /** Records with this client id in this business (archived and soft-deleted ones too). */
    public function scopeWhereClientId(Builder $query, mixed $scopeId, string $clientId): Builder
    {
        $query->withoutGlobalScopes()->where($this->qualifyColumn($this->clientIdColumn()), strtolower($clientId));

        if ($this->clientIdScope() !== null) {
            $query->where($this->qualifyColumn($this->clientIdScope()), $scopeId);
        }

        return $query;
    }

    /** The record the phone made with this id, or null. */
    public static function findByClientId(mixed $scopeId, string $clientId): ?static
    {
        ClientId::assertValid($clientId);

        return static::query()->whereClientId($scopeId, $clientId)->first();
    }

    /**
     * Find the record the phone made with this id, or make it now.
     *
     * @param  mixed  $scopeId  the business id (ignored when the scope is null)
     * @param  array<string, mixed>  $attributes  the payload, as the online form would save it
     * @param  callable(static): void|null  $fill  fills a new model when plain fill() is not enough (guarded fields, relations)
     *
     * @throws ClientIdConflict when the id exists with a different payload
     */
    public static function findOrCreateByClientId(mixed $scopeId, string $clientId, array $attributes, ?callable $fill = null): static
    {
        ClientId::assertValid($clientId);
        $clientId = strtolower($clientId);

        $existing = static::findByClientId($scopeId, $clientId);

        if ($existing) {
            return $existing->replayedWith($attributes);
        }

        try {
            return DB::transaction(function () use ($scopeId, $clientId, $attributes, $fill) {
                $model = new static;

                if ($fill !== null) {
                    $fill($model);
                } else {
                    $model->fill($attributes);
                }

                $model->forceFill([$model->clientIdColumn() => $clientId]);

                if ($model->clientIdScope() !== null) {
                    $model->forceFill([$model->clientIdScope() => $scopeId]);
                }

                if ($model->clientHashColumn() !== null) {
                    $model->forceFill([$model->clientHashColumn() => ClientId::hash($attributes)]);
                }

                $model->save();

                return $model;
            });
        } catch (UniqueConstraintViolationException $e) {
            // The same op arrived twice at once: the other request saved first.
            $existing = static::findByClientId($scopeId, $clientId);

            if ($existing === null) {
                throw $e;
            }

            return $existing->replayedWith($attributes);
        }
    }

    /**
     * This record came again: return it if the payload matches, else ID_CONFLICT.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function replayedWith(array $attributes): static
    {
        $this->wasRecentlyCreated = false;

        if (! $this->clientPayloadMatches($attributes)) {
            throw new ClientIdConflict(static::class, (string) $this->getAttribute($this->clientIdColumn()));
        }

        return $this;
    }

    /** @param array<string, mixed> $attributes */
    public function clientPayloadMatches(array $attributes): bool
    {
        $hashColumn = $this->clientHashColumn();

        if ($hashColumn !== null && filled($this->getAttribute($hashColumn))) {
            return hash_equals((string) $this->getAttribute($hashColumn), ClientId::hash($attributes));
        }

        // Put the payload through the model's own casts, then compare the cast values.
        $probe = $this->newInstance();
        $fields = array_values(array_filter(array_keys($attributes), fn ($f) => is_string($f) && $f !== $this->clientIdColumn()));
        $probe->forceFill(array_intersect_key($attributes, array_flip($fields)));

        foreach ($fields as $field) {
            if (ClientId::normalize($this->getAttribute($field)) !== ClientId::normalize($probe->getAttribute($field))) {
                return false;
            }
        }

        return true;
    }
}
