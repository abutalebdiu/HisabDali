<?php

namespace App\Modules\AiDrafts\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Ai\Support\PersonalData;
use App\Modules\Parties\Models\Party;
use Throwable;

/**
 * FR-M36.02-21 / BR-M36.02-16: what M36.02 keeps of the user's words is the
 * MASKED text only (names of the business's parties and members, the user's
 * own name, mobile numbers, IDs and account numbers replaced by
 * placeholders), made with the gateway's own PersonalData::mask and the same
 * name list the gateway uses. The original text is never stored; the words
 * in the draft's field list and the AI answer are masked the same way.
 */
final class DraftMasker
{
    /** @var list<array{name: string, id: string, kind: string}> */
    private array $names;

    public function __construct(Business $business, ?User $user = null)
    {
        $this->names = self::names($business, $user);
    }

    public function text(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        try {
            return PersonalData::mask($text, $this->names)['text'];
        } catch (Throwable) {
            // The masker failed: keep nothing rather than the plain words.
            return null;
        }
    }

    /** Every string of an array masked; keys kept. */
    public function array(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }

        array_walk_recursive($data, function (&$value) {
            if (is_string($value) && $value !== '' && ! preg_match('/^[0-9a-f\-]{36}$/', $value)) {
                $value = $this->text($value);
            }
        });

        return $data;
    }

    /** @return list<array{name: string, id: string, kind: string}> */
    public static function names(Business $business, ?User $user = null): array
    {
        $names = [];

        try {
            Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())
                ->orderBy('name')->limit(5000)->get(['id', 'name'])
                ->each(function (Party $p) use (&$names) {
                    $names[] = ['name' => (string) $p->name, 'id' => (string) $p->getKey(), 'kind' => 'party'];
                });
        } catch (Throwable) {
            // No parties table: only the other names.
        }

        try {
            Membership::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())
                ->where('status', Membership::ACTIVE)->limit(5000)->get(['id', 'name', 'user_id'])
                ->each(function (Membership $m) use (&$names) {
                    if ($m->name) {
                        $names[] = ['name' => (string) $m->name, 'id' => (string) $m->user_id, 'kind' => 'member'];
                    }
                });
        } catch (Throwable) {
            // No memberships: only the other names.
        }

        if ($user !== null && $user->name) {
            $names[] = ['name' => (string) $user->name, 'id' => (string) $user->getKey(), 'kind' => 'user'];
        }

        return $names;
    }
}
