<?php

namespace App\Modules\Family\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\Family\Models\FamilyMember;
use App\Support\Access\CurrentBusiness;

/**
 * M53.01 What the reader may see and write of the costs of the family that is
 * open: everything, the common ones and the own, only the own, or nothing.
 * The four levels are roles of the business (Levels); whoever may open the
 * books of the family (the head, or a role with the expenses or the money
 * accounts) sees everything here too, because there it stands anyway.
 *
 * Added by hand (batch 32).
 */
final class FamilyRights
{
    public const ALL = 'all';

    public const SHARED_OWN = 'shared_own';

    public const OWN = 'own';

    public const NONE = 'none';

    /** Any of these shows the costs of everybody on some page of the panel. */
    public const BOOK_KEYS = ['home.personal.money.view', 'core.ledger.expense.view', 'core.ledger.ledger.view', 'core.ledger.account.view'];

    public function __construct(public readonly string $sees, private readonly bool $writes, public readonly ?FamilyMember $member, private readonly bool $manages = false) {}

    /** Of the person who is signed in, in the business that is open. */
    public static function mine(): self
    {
        $membership = CurrentBusiness::membership();

        return $membership === null ? new self(self::NONE, false, null) : self::of($membership);
    }

    public static function of(Membership $membership): self
    {
        $keys = $membership->status === Membership::ACTIVE ? ($membership->role?->permissionKeys() ?? []) : [];

        return new self(self::level($membership, $keys), in_array('home.family.spend.record', $keys, true), Members::ofMembership($membership), in_array('home.family.spend.manage', $keys, true));
    }

    /** Is the reader somebody of a family who may open the costs of the family, but not all of its books? */
    public static function only(?Business $business): bool
    {
        return Family::on($business) && in_array(self::mine()->sees, [self::SHARED_OWN, self::OWN], true);
    }

    /** May write a cost of the family (as far as the level goes). */
    public function writes(): bool
    {
        return $this->writes && ($this->sees === self::ALL || $this->member !== null);
    }

    /** May change and undo what anybody wrote. */
    public function manages(): bool
    {
        return $this->manages && $this->sees === self::ALL;
    }

    public function seesAll(): bool
    {
        return $this->sees === self::ALL;
    }

    public function seesShared(): bool
    {
        return in_array($this->sees, [self::ALL, self::SHARED_OWN], true);
    }

    /** May the reader see a cost that is for this member (null = common to all)? */
    public function mayFor(?string $memberId): bool
    {
        return match ($this->sees) {
            self::ALL => true,
            self::SHARED_OWN => $memberId === null || $memberId === $this->memberId(),
            self::OWN => $memberId !== null && $memberId === $this->memberId(),
            default => false,
        };
    }

    public function memberId(): ?string
    {
        return $this->member === null ? null : (string) $this->member->getKey();
    }

    /** @param list<string> $keys */
    private static function level(Membership $membership, array $keys): string
    {
        return match (true) {
            ! in_array('home.family.spend.view', $keys, true) => self::NONE,
            array_intersect(self::BOOK_KEYS, $keys) !== [] => self::ALL,
            $membership->role?->key === Levels::OWN_SHARED => self::SHARED_OWN,
            default => self::OWN,
        };
    }
}
