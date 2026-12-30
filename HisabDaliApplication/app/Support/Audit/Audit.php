<?php

namespace App\Support\Audit;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Support\Access\CurrentBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Writes one audit event (M02.05, SRS Part 1 §3.0.14). Every module calls
 * it after a change that FR-AUD-01 lists: create, update, archive and
 * reversal of business data; membership, role and permission changes;
 * module on and off; exports; every admin action.
 *
 *     Audit::record('core.business.member.invited', $membership,
 *         summary: "{$membership->name}-কে আমন্ত্রণ পাঠানো হয়েছে");
 *
 *     $role->update($data);
 *     Audit::record('core.business.role.updated', $role, changes: Audit::diff($role));
 *
 *     Audit::record('admin.user.locked', $user, summary: '...', meta: ['reason' => $reason]);
 *
 * Call it inside the same DB::transaction as the change when there is one,
 * so a rolled-back change leaves no event (FR-M02.05-01).
 *
 * Filled in by itself:
 *  - who: the admin on admin pages (guard "admin"), else the signed-in
 *    person, else "system"; their name is kept with the row;
 *  - business: the business open in the panel, unless one is given
 *    (pass false for none: user-level and platform events);
 *  - ip, user agent and one request id shared by every event of a request.
 *
 * Secrets are never written and mobile numbers keep their last 4 digits
 * (Mask, FR-M02.05-04). Writing never changes or deletes a row (FR-AUD-02).
 */
class Audit
{
    /** Request attribute holding the id shared by every event of one request. */
    private const REQUEST_ID = 'audit.request_id';

    /**
     * @param  string  $event  <module_key>.<resource>.<verb>, for example core.business.role.updated
     * @param  Model|null  $subject  the record the event is about
     * @param  string|null  $summary  one line in Bangla for people reading the log
     * @param  array<string, mixed>  $changes  { field: [old, new] }; see diff()
     * @param  array<string, mixed>  $meta  extra details: reason, device_time ...
     * @param  Business|string|false|null  $business  null = the business open in the panel; false = none
     * @param  User|null  $actor  who did it, when it is not the signed-in person
     * @param  string|null  $actorType  user, admin, system or ai; worked out when left out
     */
    public static function record(
        string $event,
        ?Model $subject = null,
        ?string $summary = null,
        array $changes = [],
        array $meta = [],
        Business|string|false|null $business = null,
        ?User $actor = null,
        ?string $actorType = null,
    ): AuditLog {
        [$actorType, $actor] = self::actor($actor, $actorType);
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        $businessId = match (true) {
            $business === false => null,
            $business instanceof Business => $business->getKey(),
            is_string($business) => $business,
            default => CurrentBusiness::id(),
        };

        $encrypted = $subject ? self::encryptedFields($subject) : [];
        $changes = Mask::changes($changes, $encrypted);
        $meta = Mask::meta($meta);

        $label = $subject ? self::subjectLabel($subject) : null;

        // Batch 32: the log of a person's or a family's own book says what was done, never a sum, a name or their words.
        if ($businessId !== null && \App\Modules\Home\Support\Home::isPrivate((string) $businessId)) {
            $said = [...self::namesOf($subject), ...Mask::spoken($changes), ...Mask::spoken($meta)];
            usort($said, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
            $summary = $summary === null ? null : Mask::sentence($summary, $said);
            $label = $label === null ? null : Mask::sentence($label, $said);
            $changes = Mask::quiet($changes);
            $meta = Mask::quiet($meta);
        }

        $log = new AuditLog;
        $log->forceFill([
            'business_id' => $businessId,
            'actor_type' => $actorType,
            'actor_user_id' => $actor?->getKey(),
            'actor_name' => $actor ? Str::limit((string) $actor->name, 97) : null,
            'event' => Str::limit($event, 80, ''),
            'subject_type' => $subject ? self::subjectType($subject) : null,
            'subject_id' => $subject ? (string) $subject->getKey() : null,
            'subject_label' => $label,
            'summary' => $summary !== null ? Str::limit($summary, 497) : null,
            'changes' => $changes === [] ? null : $changes,
            'meta' => $meta === [] ? null : $meta,
            'ip' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 497) : null,
            'request_id' => $request ? self::requestId($request) : null,
        ]);
        $log->save();

        return $log;
    }

    /**
     * Many events of one kind of record at once, for an import of thousands of platform rows (M03.05, batch 50): one actor and
     * one moment, written in one go. Not for a business's own records, whose words are masked one by one in record().
     *
     * @param  list<array{event: string, subject_id: string, subject_label: string, changes: array, meta: array}>  $rows
     */
    public static function recordMany(string $subjectType, array $rows, ?User $actor = null, ?string $actorType = null): void
    {
        [$actorType, $actor] = self::actor($actor, $actorType);
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        $same = [
            'actor_type' => $actorType, 'actor_user_id' => $actor?->getKey(), 'actor_name' => $actor ? Str::limit((string) $actor->name, 97) : null,
            'subject_type' => $subjectType, 'ip' => $request?->ip(), 'user_agent' => $request ? Str::limit((string) $request->userAgent(), 497) : null,
            'request_id' => $request ? self::requestId($request) : null, 'created_at' => now(),
        ];

        foreach (array_chunk($rows, 1000) as $some) {
            AuditLog::query()->toBase()->insert(array_map(fn (array $row) => $same + [
                'event' => Str::limit($row['event'], 80, ''), 'subject_id' => $row['subject_id'], 'subject_label' => Str::limit($row['subject_label'], 147),
                'changes' => $row['changes'] === [] ? null : json_encode(Mask::changes($row['changes'], []), JSON_UNESCAPED_UNICODE),
                'meta' => $row['meta'] === [] ? null : json_encode(Mask::meta($row['meta']), JSON_UNESCAPED_UNICODE),
            ], $some));
        }
    }

    /**
     * What changed in a model's last save, as { field: [old, new] }, without
     * timestamps. Call it right after save() or update().
     *
     * @param  list<string>  $except  fields to leave out
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function diff(Model $model, array $except = []): array
    {
        $except = [...$except, $model->getCreatedAtColumn(), $model->getUpdatedAtColumn(), ...$model->getHidden()];
        $before = $model->getPrevious();
        $changes = [];

        foreach ($model->getChanges() as $field => $new) {
            if (in_array($field, $except, true)) {
                continue;
            }

            $changes[$field] = [$before[$field] ?? null, $new];
        }

        return $changes;
    }

    /**
     * Differences between two plain lists of values, as { field: [old, new] }.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function compare(array $before, array $after): array
    {
        $changes = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $field) {
            $old = $before[$field] ?? null;
            $new = $after[$field] ?? null;

            if ($old != $new) {
                $changes[$field] = [$old, $new];
            }
        }

        return $changes;
    }

    /** @return array{0: string, 1: ?User} */
    private static function actor(?User $actor, ?string $actorType): array
    {
        if ($actor !== null) {
            return [$actorType ?? 'user', $actor];
        }

        if ($actorType === 'system' || $actorType === 'ai') {
            return [$actorType, Auth::guard('web')->user()];
        }

        $onAdminPage = app()->bound('request') && (request()->is('admin', 'admin/*') || request()->routeIs('admin.*'));

        if (($actorType === 'admin' || ($actorType === null && $onAdminPage)) && ($admin = Auth::guard('admin')->user())) {
            return ['admin', $admin];
        }

        if ($user = Auth::guard('web')->user()) {
            return [$actorType ?? 'user', $user];
        }

        return [$actorType ?? 'system', null];
    }

    /** "user", "business", "membership", "role", "party" ... */
    private static function subjectType(Model $subject): string
    {
        if (method_exists($subject, 'auditType')) {
            return (string) $subject->auditType();
        }

        return Str::limit(Str::snake(class_basename($subject)), 40, '');
    }

    private static function subjectLabel(Model $subject): ?string
    {
        if (method_exists($subject, 'auditLabel')) {
            $label = $subject->auditLabel();
        } elseif (method_exists($subject, 'label')) {
            $label = $subject->label();
        } else {
            $label = $subject->getAttribute('name') ?? $subject->getAttribute('name_bn') ?? $subject->getAttribute('code');
        }

        return $label === null || $label === '' ? null : Str::limit((string) $label, 147);
    }

    /**
     * Names and words a record of a home and what is loaded with it carry. The business itself and its roles are nothing private.
     *
     * @return list<string>
     */
    private static function namesOf(?Model $subject, int $deep = 1): array
    {
        if ($subject === null || $subject instanceof Business || $subject instanceof \App\Models\Role) {
            return [];
        }

        $values = [];

        foreach (array_keys($subject->getAttributes()) as $field) {
            // Of what is loaded with it only the names: the words of an entry begin with its type and number, and these may stay.
            Mask::isOwn($field, $deep > 0) && is_string($value = $subject->getAttribute($field)) && $values[$field] = $value;
        }

        $out = Mask::spoken($values);

        foreach ($deep > 0 ? $subject->getRelations() : [] as $related) {
            $related instanceof Model && $out = [...$out, ...self::namesOf($related, $deep - 1)];
        }

        return $out;
    }

    /** @return list<string> fields the model stores encrypted */
    private static function encryptedFields(Model $subject): array
    {
        return array_keys(array_filter($subject->getCasts(), fn ($cast) => is_string($cast) && str_starts_with($cast, 'encrypted')));
    }

    private static function requestId(\Illuminate\Http\Request $request): string
    {
        $id = $request->attributes->get(self::REQUEST_ID);

        if ($id === null) {
            $header = (string) $request->header('X-Request-Id', '');
            $id = preg_match('/^[A-Za-z0-9\-_.]{8,64}$/', $header) === 1 ? $header : (string) Str::uuid();
            $request->attributes->set(self::REQUEST_ID, $id);
        }

        return $id;
    }
}
