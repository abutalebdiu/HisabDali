<?php

namespace App\Modules\LaunchReview\Support;

use App\Models\PlatformAdmin;
use App\Modules\LaunchReview\Models\LaunchFinding;
use App\Modules\LaunchReview\Models\LaunchReview;
use App\Support\Access\PlatformRoles;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * M26.05 The only writer of findings. One of the server opens and closes
 * with its check; one of a person is put right by its owner, and a critical
 * or high one counts as fixed only when another admin saw it. Critical and
 * high can never be accepted, and how bad it is can only go up. Added by
 * hand (batch 18).
 */
final class LaunchFindings
{
    /** @param list<array<string, mixed>> $checks @return list<LaunchFinding> new ones */
    public static function sync(LaunchReview $review, array $checks): array
    {
        $new = [];

        foreach ($checks as $check) {
            $row = LaunchFinding::query()->where('check_key', $check['key'])->where('state', '<>', LaunchFinding::FIXED)->lockForUpdate()->first();

            if ($check['ok']) {
                $row?->forceFill(['state' => LaunchFinding::FIXED, 'closed_at' => now(), 'closed_by' => null, 'close_note' => null])->save();
                $row === null || self::audit('server_closed', $row);

                continue;
            }

            if ($row !== null) {
                $row->forceFill(['found' => $check['values']])->save();

                continue;
            }

            $row = self::add(['launch_review_id' => $review->getKey(), 'source' => 'server', 'check_key' => $check['key'], 'area' => $check['area'], 'severity' => $check['severity'], 'found' => $check['values'], 'due_on' => self::due($check['severity'])]);
            $new[] = $row;
        }

        return $new;
    }

    /** @param array{area: string, severity: string, title: string, detail: string, owner_id: string, due_on: ?string} $data @throws LaunchException owner */
    public static function write(array $data, string $userId): LaunchFinding
    {
        self::ownerOrFail($data['owner_id']);

        return DB::transaction(function () use ($data, $userId) {
            $data['due_on'] ??= self::due($data['severity']);
            $row = self::add($data + ['source' => 'person', 'launch_review_id' => LaunchReviews::running()?->getKey(), 'created_by' => $userId]);
            LaunchReviews::found([$row]);

            return $row;
        });
    }

    /** Who puts it right, until when, and how bad it is; that can only go up. @param array{owner_id: string, due_on: string, severity: string} $data @throws LaunchException owner, closed, lower */
    public static function change(LaunchFinding $finding, array $data): LaunchFinding
    {
        self::ownerOrFail($data['owner_id']);

        return self::step($finding, 'changed', function (LaunchFinding $row) use ($data) {
            if ($row->state === LaunchFinding::FIXED) {
                throw new LaunchException('closed');
            }

            $rank = array_flip(LaunchFinding::SEVERITIES);

            if ($rank[$data['severity']] > $rank[$row->severity]) {
                throw new LaunchException('lower');
            }

            $worse = $rank[$data['severity']] < $rank[$row->severity];
            // What was accepted as small is open again when it turns out worse.
            $again = $worse && $row->state === LaunchFinding::ACCEPTED ? ['state' => LaunchFinding::OPEN, 'closed_at' => null, 'closed_by' => null, 'close_note' => null] : [];
            $row->forceFill($data + $again)->save();

            if ($worse && $row->isStillOpen()) {
                LaunchReviews::found([$row]);
            }
        });
    }

    /** The owner says it is put right. @throws LaunchException closed, server */
    public static function fixed(LaunchFinding $finding, string $note, string $userId): LaunchFinding
    {
        return self::step($finding, 'fixed', function (LaunchFinding $row) use ($note, $userId) {
            self::notServer($row);

            if ($row->state !== LaunchFinding::OPEN) {
                throw new LaunchException('closed');
            }

            $row->forceFill(['fix_note' => $note, 'fixed_by' => $userId, 'fixed_at' => now(), 'state' => LaunchFinding::CHECKING]);

            if (! $row->isGrave()) {
                $row->forceFill(['state' => LaunchFinding::FIXED, 'closed_by' => $userId, 'closed_at' => now(), 'close_note' => $note]);
            }

            $row->save();
        });
    }

    /** A second admin saw that a critical or high one is right now. @throws LaunchException closed, own */
    public static function confirm(LaunchFinding $finding, string $note, string $userId): LaunchFinding
    {
        return self::step($finding, 'confirmed', function (LaunchFinding $row) use ($note, $userId) {
            if ($row->state !== LaunchFinding::CHECKING) {
                throw new LaunchException('closed');
            }

            if (in_array($userId, [(string) $row->fixed_by, (string) $row->owner_id], true)) {
                throw new LaunchException('own');
            }

            $row->forceFill(['state' => LaunchFinding::FIXED, 'closed_by' => $userId, 'closed_at' => now(), 'close_note' => $note])->save();
        });
    }

    /** Known and left as it is. @throws LaunchException closed, grave */
    public static function accept(LaunchFinding $finding, string $note, string $userId): LaunchFinding
    {
        return self::step($finding, 'accepted', function (LaunchFinding $row) use ($note, $userId) {
            if ($row->isGrave()) {
                throw new LaunchException('grave');
            }

            if (! $row->isStillOpen()) {
                throw new LaunchException('closed');
            }

            $row->forceFill(['state' => LaunchFinding::ACCEPTED, 'closed_by' => $userId, 'closed_at' => now(), 'close_note' => $note])->save();
        });
    }

    /** Not right after all. @throws LaunchException open, server */
    public static function reopen(LaunchFinding $finding, string $note, string $userId): LaunchFinding
    {
        return self::step($finding, 'reopened', function (LaunchFinding $row) use ($note) {
            if ($row->state === LaunchFinding::OPEN) {
                throw new LaunchException('open');
            }

            if ($row->state === LaunchFinding::FIXED) {
                self::notServer($row);
            }

            $row->forceFill(['state' => LaunchFinding::OPEN, 'fix_note' => $note, 'fixed_by' => null, 'fixed_at' => null, 'closed_by' => null, 'closed_at' => null, 'close_note' => null])->save();
            LaunchReviews::found([$row]);
        });
    }

    /** Admins who can see findings. @return array<string, string> user id => name */
    public static function owners(): array
    {
        $roles = PlatformRoles::rolesFor('admin.launch_review.update');

        return PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->orderBy('name')->get()->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])
            ->mapWithKeys(fn (PlatformAdmin $a) => [(string) $a->user_id => (string) $a->name])->all();
    }

    public static function due(string $severity): string
    {
        return now('Asia/Dhaka')->addDays((int) LaunchSettings::get('due_'.$severity))->toDateString();
    }

    // -------------------------------------------------------------- inside

    /** @param array<string, mixed> $data */
    private static function add(array $data): LaunchFinding
    {
        // The next number is taken by one at a time.
        DB::select("SELECT pg_advisory_xact_lock(hashtext('launch_findings'))");
        $last = (int) preg_replace('/\D/', '', (string) LaunchFinding::query()->max('number'));
        $row = new LaunchFinding;
        $row->forceFill($data + ['number' => 'LF-'.str_pad((string) ($last + 1), 5, '0', STR_PAD_LEFT), 'state' => LaunchFinding::OPEN])->save();
        self::audit('found', $row);

        return $row;
    }

    /** @param Closure(LaunchFinding): void $do */
    private static function step(LaunchFinding $finding, string $word, Closure $do): LaunchFinding
    {
        return DB::transaction(function () use ($finding, $word, $do) {
            // Reviews first, then findings: the same order as a look of the server.
            LaunchReviews::lock();
            $row = LaunchFinding::query()->lockForUpdate()->findOrFail($finding->getKey());
            $do($row);
            self::audit($word, $row);

            return $row;
        });
    }

    private static function notServer(LaunchFinding $row): void
    {
        if ($row->source === 'server') {
            throw new LaunchException('server');
        }
    }

    private static function ownerOrFail(string $userId): void
    {
        if (! isset(self::owners()[$userId])) {
            throw new LaunchException('owner');
        }
    }

    private static function audit(string $word, LaunchFinding $row): void
    {
        Audit::record('platform.launch_review.'.$word, $row, summary: __('launch_review.audit.finding.'.$word, ['number' => $row->number], 'bn'), meta: ['severity' => $row->severity, 'state' => $row->state, 'note' => $row->close_note ?? $row->fix_note], business: false, actorType: $row->source === 'server' && auth('admin')->id() === null ? 'system' : null);
    }
}
