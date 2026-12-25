<?php

namespace App\Modules\MessPeople\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Cashbook\Support\BookChanged;
use App\Modules\Cashbook\Support\CashCounts;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Modules\Mess\Support\MessRoles;
use App\Modules\MessPeople\Models\MessManager;
use App\Modules\Notifications\Support\Notify;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M54.06 The only writer of mess_managers, and the only place where a login
 * gets the role mess_manager. Nothing in the books moves by a change of
 * manager except a difference in the cash, when that is wished. The owner of
 * the mess stays owner whoever runs it. Added by hand (batch 33).
 */
final class Managers
{
    /** Who runs the mess now; null = nobody was written yet, so its owner does. */
    public static function now(Business $business): ?MessManager
    {
        return self::query($business)->whereNull('until_on')->first();
    }

    /** The name of who runs the mess now. */
    public static function name(Business $business): string
    {
        return self::now($business)?->name() ?? MessManager::ownerName((string) $business->getKey());
    }

    /** Is the owner the one who runs it, written or not, as a member or not? */
    public static function isOwner(?MessManager $manager): bool
    {
        return $manager?->member_id === null || self::isOwnerMember($manager->member);
    }

    public static function isOwnerMember(?MessMember $member): bool
    {
        return (bool) $member?->membership?->isOwner();
    }

    public static function query(Business $business): Builder
    {
        return MessManager::query()->withoutGlobalScope('business')->where('mess_managers.business_id', $business->getKey())->with('member.party', 'member.membership.role');
    }

    /** Every time, the last one first. @return Collection<int, MessManager> */
    public static function all(Business $business): Collection
    {
        return self::query($business)->with('fromMember.party')->orderByRaw('until_on is not null')->orderByDesc('from_on')->orderByDesc('created_at')->limit(60)->get();
    }

    /**
     * The mess goes over to somebody else, from today on.
     *
     * @param  ?MessMember  $to  null = the owner of the mess
     * @param  array<string, array{seen: int, counted: ?int}>  $count  account id => what the page showed and what was counted (null = not counted)
     *
     * @throws MessException same_manager, gone, books_changed
     */
    public static function handOver(Business $business, User $by, ?MessMember $to, array $count, bool $post, ?string $words, string $formKey): MessManager
    {
        return DB::transaction(function () use ($business, $by, $to, $count, $post, $words, $formKey) {
            Mess::lock($business);

            if (($done = self::query($business)->where('form_key', $formKey)->first()) !== null) {
                return $done;
            }

            $now = self::now($business);

            if ($to !== null) {
                $to = Mess::member($business, (string) $to->getKey()) ?? throw new MessException('unknown_member', 'to');
                $to->load('membership.role');
                $to->left_on === null && $to->isHere() || throw new MessException('gone', 'to');
            }
            if ($to === null || self::isOwnerMember($to) ? self::isOwner($now) : (string) $now?->member_id === (string) $to->getKey()) {
                throw new MessException('mess_people.errors.same_manager', 'to');
            }

            $sheet = Handover::now($business);
            $sheet['money'] = self::counted($business, $by, $sheet['money'], $count, $post);
            $now?->forceFill(['until_on' => Mess::today()])->save();
            $new = new MessManager;
            $new->forceFill(['business_id' => $business->getKey(), 'member_id' => $to?->getKey(), 'from_on' => Mess::today(), 'from_member_id' => $now?->member_id, 'handed_by' => $by->getKey(), 'form_key' => $formKey]);
            $new->data = (string) json_encode($sheet + ['at' => now('Asia/Dhaka')->format('Y-m-d H:i'), 'words' => $words], JSON_UNESCAPED_UNICODE);
            $new->save();

            // The rights go with the work: the old one is a member again, whatever else he is stays.
            Logins::role($business, $now?->member, MessRoles::MEMBER);
            Logins::role($business, $to, MessRoles::MANAGER);
            Access::flush();
            Audit::record('home.mess.manager.changed', $new, summary: __('mess_people.audit.manager_changed', [], 'bn'), business: $business);

            $login = $to?->membership;

            if ($login !== null && $login->status === Membership::ACTIVE && (string) $login->user_id !== (string) $by->getKey()) {
                DB::afterCommit(fn () => Notify::send($business, [(string) $login->user_id], 'mess.manager', ['title_key' => 'mess_people.news.title', 'body_key' => 'mess_people.news.body', '_dedupe' => (string) $new->getKey()], route('panel.mess_manager.paper', $new, absolute: false)));
            }

            return $new->setRelation('member', $to);
        });
    }

    /** "বুঝে নিলাম": pressed by the new manager himself, once. @throws MessException not_you */
    public static function accept(Business $business, MessManager $manager, User $by): void
    {
        DB::transaction(function () use ($business, $manager, $by) {
            Mess::lock($business);
            $manager->refresh();
            self::mayAccept($manager, $by) || throw new MessException('mess_people.errors.not_you');

            if ($manager->accepted_at === null) {
                $manager->forceFill(['accepted_at' => now(), 'accepted_by' => $by->getKey()])->save();
                Audit::record('home.mess.manager.accepted', $manager, summary: __('mess_people.audit.manager_accepted', [], 'bn'), business: $business);
            }
        });
    }

    /** Is this the person who has to say "I took it over"? */
    public static function mayAccept(MessManager $manager, ?User $user): bool
    {
        $userId = $manager->member_id === null
            ? Business::query()->whereKey($manager->business_id)->value('owner_id')
            : Membership::query()->withoutGlobalScope('business')->where('status', Membership::ACTIVE)->whereKey($manager->member?->membership_id)->value('user_id');

        return $user !== null && $userId !== null && (string) $userId === (string) $user->getKey();
    }

    /**
     * What was counted beside what the books say; a difference in cash goes into the books when it is wished.
     *
     * @param  list<array{id: string, name: string, kind: string, book: int}>  $money
     * @param  array<string, array{seen: int, counted: ?int}>  $count
     * @return list<array{name: string, kind: string, book: int, counted: ?int, posted: bool}>
     */
    private static function counted(Business $business, User $by, array $money, array $count, bool $post): array
    {
        $out = [];

        foreach ($money as $row) {
            $said = $count[$row['id']] ?? null;

            if ($said !== null && $said['seen'] !== $row['book']) {
                throw new MessException('mess_people.errors.books_changed', 'count');
            }

            $counted = $said['counted'] ?? null;
            $posts = $post && $row['kind'] === 'cash' && $counted !== null && $counted !== $row['book'];

            if ($posts) {
                try {
                    CashCounts::save($business, Account::query()->withoutGlobalScope('business')->findOrFail($row['id']), $counted, $row['book'], [], true, (string) __('mess_people.handover.reason', [], 'bn'), (string) $by->getKey());
                } catch (BookChanged) {
                    throw new MessException('mess_people.errors.books_changed', 'count');
                }
            }

            $out[] = ['name' => $row['name'], 'kind' => $row['kind'], 'book' => $row['book'], 'counted' => $counted, 'posted' => $posts];
        }

        return $out;
    }
}
