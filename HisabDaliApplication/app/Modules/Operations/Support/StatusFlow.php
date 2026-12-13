<?php

namespace App\Modules\Operations\Support;

use App\Models\EntityType;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;

/**
 * M41.01 The shared status flow of operations (and of any other entity
 * whose type keeps "statuses" and "transitions" in entity_types.rules):
 * which statuses a type has, which moves are allowed, which are final, and
 * who may make a move (SRS R1 Part 3a M41.01 §6, FR-M41.01-03, -04).
 * Added by hand.
 *
 *     StatusFlow::for('operation', 'crop_cycle')->check('planned', 'active');   // throws OperationException
 *     StatusFlow::for('operation', 'crop_cycle')->allowedFrom('active');        // ['harvesting', 'abandoned']
 *
 * Rules come from the entity_types row of the type (seeded in §5.5): a
 * transition is [from, to] (or {from, to}); "reopen_role" owner means a move
 * out of a final status needs the type's ".reverse" key, which only the
 * owner holds. A type without a row uses OperationSettings fallback_flow.
 */
final class StatusFlow
{
    /** @var array<string, self> */
    private static array $cache = [];

    /**
     * @param  list<string>  $statuses
     * @param  list<array{0: string, 1: string}>  $transitions
     * @param  list<string>  $final
     */
    private function __construct(
        public readonly string $entity,
        public readonly string $type,
        public readonly array $statuses,
        public readonly array $transitions,
        public readonly array $final,
        public readonly ?string $reopenRole,
    ) {}

    public static function for(string $entity, string $type): self
    {
        $key = $entity.'/'.$type;

        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $row = EntityType::query()->where('entity', $entity)->where('type_key', $type)->first();
        $rules = $row ? (array) $row->rules : [];

        if (empty($rules['statuses']) || empty($rules['transitions'])) {
            $rules = array_merge((array) OperationSettings::get('fallback_flow'), $rules['reopen_role'] ?? null ? ['reopen_role' => $rules['reopen_role']] : []);
        }

        $statuses = array_values(array_map('strval', (array) $rules['statuses']));
        $transitions = [];

        foreach ((array) $rules['transitions'] as $t) {
            $from = is_array($t) ? (string) ($t['from'] ?? $t[0] ?? '') : '';
            $to = is_array($t) ? (string) ($t['to'] ?? $t[1] ?? '') : '';

            if ($from !== '' && $to !== '') {
                $transitions[] = [$from, $to];
            }
        }

        $final = isset($rules['final'])
            ? array_values((array) $rules['final'])
            : array_values(array_intersect($statuses, OperationSettings::finalStatuses()));

        return self::$cache[$key] = new self($entity, $type, $statuses, $transitions, $final, $rules['reopen_role'] ?? null);
    }

    public static function flush(): void
    {
        self::$cache = [];
    }

    public function first(): string
    {
        return $this->statuses[0] ?? 'planned';
    }

    public function has(string $status): bool
    {
        return in_array($status, $this->statuses, true);
    }

    public function isFinal(string $status): bool
    {
        return in_array($status, $this->final, true);
    }

    public function allows(string $from, string $to): bool
    {
        return in_array([$from, $to], $this->transitions, true);
    }

    /** @return list<string> */
    public function allowedFrom(string $from): array
    {
        return array_values(array_map(fn ($t) => $t[1], array_filter($this->transitions, fn ($t) => $t[0] === $from)));
    }

    /** A move out of a final status (reopen). */
    public function isReopen(string $from, string $to): bool
    {
        return $this->isFinal($from) && ! $this->isFinal($to);
    }

    /** Throws when the move is not in the type's transitions (MSG-M41.01-03). */
    public function check(string $from, string $to): void
    {
        if (! $this->allows($from, $to)) {
            throw OperationException::transition(self::label($this->type, $from), self::label($this->type, $to));
        }
    }

    /**
     * The permission a move needs: ".reverse" to reopen when the type keeps
     * reopen_role owner, else ".update" (FR-M41.01-04).
     */
    public function permissionFor(string $prefix, string $from, string $to): string
    {
        return $this->isReopen($from, $to) && $this->reopenRole === 'owner' ? $prefix.'.reverse' : $prefix.'.update';
    }

    /** Moves the signed-in person may make from a status, for buttons. @return list<string> */
    public function movesFor(string $prefix, string $from): array
    {
        if (CurrentBusiness::id() === null) {
            return [];
        }

        return array_values(array_filter($this->allowedFrom($from), fn (string $to) => Access::allows($this->permissionFor($prefix, $from, $to))));
    }

    /** "চলছে" / "Active": the type's own label, else the shared one. */
    public static function label(string $type, string $status): string
    {
        foreach (["operations.status.$type.$status", "operations.status.$status"] as $key) {
            $text = __($key);

            if ($text !== $key) {
                return (string) $text;
            }
        }

        return $status;
    }
}
