<?php

namespace App\Modules\ClubGifts\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\ClubGifts\Models\ClubForeignCheck;
use App\Modules\ClubGifts\Models\ClubForeignPaper;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\ClubGifts\Models\ClubThing;
use App\Modules\ClubPeople\Support\ClubException;
use App\Modules\ClubPeople\Support\ClubSettings;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M51.02 May this club write down money or goods from abroad? The plan wants
 * a lawyer to look first, so the answer is no for everybody until a super
 * admin has written down the legal opinion on /admin/club_foreign
 * (ForeignChecks) and the club its own registration and bank account
 * (ForeignPapers). A registration whose last day is over shuts it by itself.
 *
 * Asked by every service that writes, not only by the pages: Gifts, Things
 * and Grants, and by the voucher type itself (ClubGiftType), whoever makes
 * the voucher. What a donor from abroad gives is never taken as a gift of the
 * country. Taking an entry back never asks. Nothing is remembered between two
 * questions: what an admin shut a second ago is shut. Added by hand (batch 31).
 */
final class Foreign
{
    public static function open(Business $business): bool
    {
        return self::closed($business) === null;
    }

    /** In plain words why it is shut; '' when it is open. */
    public static function why(Business $business): string
    {
        $reason = self::closed($business);

        return $reason === null ? '' : (string) __('club_foreign.why.'.$reason);
    }

    /** module, platform, none, ended or bank; null = open. */
    public static function closed(Business $business): ?string
    {
        if (! in_array('M51', $business->enabledModules(), true)) {
            return 'module';
        }

        // Inside a transaction the papers are held until it ends, so shutting waits for a gift that has begun, and one that begins later sees it shut.
        $hold = fn ($q) => $q->when(DB::transactionLevel() > 0, fn ($h) => $h->sharedLock());

        if ($hold(ClubForeignCheck::query()->notShut())->first() === null) {
            return 'platform';
        }

        $paper = $hold(ClubForeignPaper::query()->withoutGlobalScope('business')->running()->where('business_id', $business->getKey()))->first();

        return match (true) {
            $paper === null => 'none',
            $paper->valid_until->toDateString() < ClubSettings::today() => 'ended',
            ! isset(ForeignPapers::banks($business)[(string) $paper->account_id]) => 'bank',
            default => null,
        };
    }

    /** @throws ClubException shut */
    public static function assertOpen(Business $business, string $field = 'form'): void
    {
        if (($why = self::why($business)) !== '') {
            throw self::no('shut', ['why' => $why], $field);
        }
    }

    /** Does this person or organisation give from abroad? A country alone is enough. */
    public static function isFrom(Party $party): bool
    {
        $row = People::row($party);

        return filled($row->donor_from) || filled($row->donor_country);
    }

    /**
     * May this money be written so? For a gift of the country: the giver is
     * not from abroad. For one from abroad: everything the papers ask for.
     *
     * @param  array{project: ?string, account: string, day: string, approval_no: ?string, approval_on: ?string}  $facts
     *
     * @throws ClubException shut, local, not_foreign, nameless, country, project, account, before, approval, approval_late
     */
    public static function check(Business $business, string $kind, Party $party, array $facts): void
    {
        if ($kind !== ClubGift::FOREIGN) {
            self::isFrom($party) && throw self::no('local', ['name' => (string) $party->name, 'why' => self::why($business) ?: (string) __('club_foreign.go')], 'party_id');

            return;
        }

        self::assertOpen($business);
        self::goods($business, $party, $facts);
        $paper = ForeignPapers::current($business);
        $facts['account'] === (string) $paper->account_id || throw self::no('account', ['bank' => (string) $paper->account?->label()], 'account_id');
        $facts['day'] >= $paper->registered_on->toDateString() || throw self::no('before', ['day' => Display::date($paper->registered_on)], 'day');
    }

    /** What is asked of goods from abroad, and of money too. @param array<string, mixed> $facts @throws ClubException */
    public static function goods(Business $business, Party $party, array $facts): void
    {
        self::assertOpen($business);
        $row = People::row($party);
        $row->nameless && throw self::no('nameless', [], 'party_id');
        self::isFrom($party) || throw self::no('not_foreign', ['name' => (string) $party->name], 'party_id');
        filled($row->donor_from) && filled($row->donor_country) || throw self::no('country', ['name' => (string) $party->name], 'party_id');
        Works::takes($business, Works::PROGRAM, $facts['project'] ?? null) || throw self::no('project', [], 'operation_id');
        filled($facts['approval_no'] ?? null) && filled($facts['approval_on'] ?? null) || throw self::no('approval', [], 'approval_no');
        (string) $facts['approval_on'] <= $facts['day'] || throw self::no('approval_late', [], 'approval_on');
    }

    /** The voucher itself, whoever makes it. @throws ClubException */
    public static function guardVoucher(Voucher $voucher, string $kind, string $accountId): void
    {
        $business = Business::query()->findOrFail($voucher->business_id);
        $party = Party::query()->withoutGlobalScope('business')->where('business_id', $voucher->business_id)->findOrFail($voucher->party_id);
        $meta = (array) $voucher->meta;
        self::check($business, $kind, $party, ['project' => $voucher->operation_id, 'account' => $accountId, 'day' => $voucher->voucher_date->toDateString(), 'approval_no' => $meta['approval_no'] ?? null, 'approval_on' => $meta['approval_on'] ?? null]);
    }

    /** What is kept beside the entry: who and where it came from on that day. @return array<string, ?string> */
    public static function columns(Party $party, ?string $approvalNo, ?string $approvalOn): array
    {
        $row = People::row($party);

        return ['foreign_from' => $row->donor_from, 'foreign_country' => $row->donor_country, 'approval_no' => $approvalNo, 'approval_on' => $approvalOn];
    }

    /** A donor who gave money or goods from abroad is not made one of the country. @param array<string, mixed> $data @throws ClubException turned */
    public static function mayTurn(Party $party, array $data): void
    {
        if (array_key_exists('donor_from', $data) && blank($data['donor_from']) && self::isFrom($party)
            && (ClubThing::query()->withoutGlobalScope('business')->where('party_id', $party->getKey())->whereNotNull('foreign_country')->whereNull('cancelled_at')->exists() || ClubGift::query()->withoutGlobalScope('business')->where('business_id', $party->business_id)->where('kind', ClubGift::FOREIGN)->whereHas('voucher', fn ($q) => $q->where('party_id', $party->getKey())->where('status', Voucher::POSTED))->exists())) {
            throw self::no('turned', [], 'donor_from');
        }
    }

    /** @param array<string, string> $values */
    private static function no(string $reason, array $values, string $field): ClubException
    {
        return new ClubException($reason, $values, $field, 'club_foreign');
    }
}
