<?php

namespace App\Modules\AccountSecurity\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\AccountSecurity\Models\DeletionRequest;
use App\Modules\Agents\Support\Agents;
use App\Modules\Coupons\Support\CouponUses;
use App\Modules\Ledger\Support\Money;
use App\Modules\ShopChats\Support\ShopChats;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M01.05 Account deletion: request, cancel and the nightly completion,
 * with the erase-and-keep list of BR-M26.04-05. Added by hand.
 *
 * Not while whyNot() has a reason: a delivery agent with goods or money of
 * sellers in hand (batch 18); on the day itself it then waits for the next night.
 *
 * Request: one open request per person (BR-M01.05-03; a second request
 * returns the open one); effective_at = now + grace days (30, BR-M01.05-01);
 * NTF-07 by SMS and an in-app note to active members of the person's own
 * businesses (Notice::inApp). The person stays signed in.
 *
 * Completion (runDue, 03:00 Asia/Dhaka), one transaction per person
 * (FR-M01.05-05):
 *  1. owned businesses closed (closed_at), every membership in them removed;
 *  2. the person's memberships elsewhere removed; their name and number on
 *     membership rows replaced (the business keeps the row, not the person);
 *  3. the person: name "মুছে ফেলা ব্যবহারকারী", number, e-mail, password,
 *     district and upazila erased, saved addresses (M03.10) deleted, mobile_last4 kept, status deleted,
 *     deleted_at and anonymized_at set;
 *  4. every device signed out, every session and token deleted;
 *  5. parties.linked_user_id set to NULL (once that column exists);
 *  6. consents and audit logs kept unchanged; vouchers, ledger, stock and
 *     audit rows are never touched;
 *  7. the request completed; NTF-07 sent to the number kept encrypted on
 *     the request, which is then emptied.
 * A number change still waiting (M01.06) is cancelled. The same number can
 * register again as a new person (FR-M01.05-06).
 */
class AccountDeletion
{
    /** Grace days before deletion (BR-M01.05-01, OI-32). */
    public static function graceDays(): int
    {
        return (int) config('hisabdali.account_security.deletion_grace_days', 30);
    }

    /** The words that confirm, compared after trimming (MSG-M01.05-07). @return list<string> */
    public static function confirmWords(): array
    {
        return config('hisabdali.account_security.deletion_confirm_words', ['মুছে ফেলুন', 'delete']);
    }

    public static function confirmed(?string $text): bool
    {
        $text = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $text) ?? ''));

        return in_array($text, array_map('mb_strtolower', self::confirmWords()), true);
    }

    /**
     * Active businesses the person owns, each with its number of other
     * active members (BR-M01.05-02, MSG-M01.05-06).
     *
     * @return Collection<int, array{business: Business, members: int}>
     */
    public static function ownedBusinesses(User $user): Collection
    {
        return Business::query()->where('owner_id', $user->getKey())->where('status', '!=', 'closed')->orderBy('name')->get()
            ->map(fn (Business $business) => [
                'business' => $business,
                'members' => Membership::query()->withoutGlobalScope('business')
                    ->where('business_id', $business->getKey())
                    ->where('status', Membership::ACTIVE)
                    ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->getKey()))
                    ->count(),
            ]);
    }

    /**
     * Why the account cannot be deleted now, ready to show, or null. Batch 18: a delivery agent first hands over the goods and
     * the money of sellers (M19.06, M19.07).
     */
    public static function whyNot(User $user): ?string
    {
        // M81.16 (batch 48): an office that books services, and nobody else manages it.
        if (Schema::hasTable('service_offices') && ($office = \App\Modules\ServiceOffices\Support\OfficePeople::whyNot($user)) !== null) {
            return $office;
        }

        // M80.18 (batch 48): money of a safe deal is on its way to or from this person.
        if (Schema::hasTable('safe_deals') && ($deal = \App\Modules\SafeDeals\Support\SafeDeals::whyKeep($user)) !== null) {
            return $deal;
        }

        $has = Schema::hasTable('delivery_agents') ? Agents::mustHandOver($user) : null;

        return $has === null ? null : implode(' ', array_filter([
            __('account_deletion.agent.first'),
            $has['goods'] > 0 ? __('account_deletion.agent.goods', ['count' => Display::number($has['goods'])]) : null,
            $has['orders'] > 0 ? __('account_deletion.agent.cash', ['amount' => Money::show($has['cash_paisa']), 'count' => Display::number($has['orders'])]) : null,
        ]));
    }

    /**
     * Make the request, or return the open one (BR-M01.05-03).
     *
     * @throws DeletionBlocked while whyNot() has a reason
     */
    public static function request(User $user, string $channel, ?string $reason): DeletionRequest
    {
        return DB::transaction(function () use ($user, $channel, $reason) {
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if ($open = DeletionRequest::openFor($user)) {
                return $open;
            }

            if (($why = self::whyNot($user)) !== null) {
                throw new DeletionBlocked($why);
            }

            $request = new DeletionRequest(['reason' => $reason]);
            $request->forceFill([
                'user_id' => $user->getKey(),
                'channel' => $channel,
                'status' => DeletionRequest::REQUESTED,
                'requested_at' => now(),
                'effective_at' => now()->addDays(self::graceDays()),
                'notice_mobile_enc' => $user->mobile,
            ])->save();

            Audit::record('core.account.deletion.requested', $request,
                summary: __('account_deletion.audit.requested', ['name' => $user->name], 'bn'),
                meta: ['channel' => $channel, 'reason' => $reason, 'effective_at' => $request->effective_at],
                business: false,
                actor: $user);

            $date = self::date($request->effective_at);
            Notice::security($user->mobile, __('account_deletion.notice.requested_sms', ['date' => $date], 'bn'));
            self::tellMembers($user, __('account_deletion.notice.members_requested', ['name' => $user->name, 'date' => $date], 'bn'));

            return $request;
        });
    }

    /** Cancel before effective_at (FR-M01.05-04: from a signed-in session only; the caller checks). */
    public static function cancel(DeletionRequest $request, User $user): bool
    {
        return DB::transaction(function () use ($request, $user) {
            $row = DeletionRequest::query()->lockForUpdate()->find($request->getKey());

            if ($row === null || ! $row->isOpen() || $row->user_id !== $user->getKey()) {
                return false;
            }

            $row->forceFill(['status' => DeletionRequest::CANCELLED, 'cancelled_at' => now(), 'notice_mobile_enc' => null])->save();

            Audit::record('core.account.deletion.cancelled', $row,
                summary: __('account_deletion.audit.cancelled', ['name' => $user->name], 'bn'),
                changes: ['status' => [DeletionRequest::REQUESTED, DeletionRequest::CANCELLED]],
                business: false,
                actor: $user);

            Notice::security($user->mobile, __('account_deletion.notice.cancelled_sms', [], 'bn'));
            self::tellMembers($user, __('account_deletion.notice.members_cancelled', ['name' => $user->name], 'bn'));

            return true;
        });
    }

    /** Complete every request whose effective_at has passed. Returns how many. */
    public static function runDue(?Carbon $now = null): int
    {
        $now ??= now();
        $done = 0;

        $ids = DeletionRequest::query()->open()->where('effective_at', '<=', $now)->orderBy('effective_at')->pluck('id');

        foreach ($ids as $id) {
            $done += self::complete($id, $now) ? 1 : 0;
        }

        return $done;
    }

    /** One person's deletion, in one transaction (FR-M01.05-05). */
    public static function complete(string $requestId, ?Carbon $now = null): bool
    {
        $now ??= now();
        $notice = null;

        $done = DB::transaction(function () use ($requestId, $now, &$notice) {
            $request = DeletionRequest::query()->lockForUpdate()->find($requestId);

            if ($request === null || ! $request->isOpen() || $request->effective_at->greaterThan($now)) {
                return false;
            }

            $user = User::query()->lockForUpdate()->find($request->user_id);

            if ($user === null) {
                return false;
            }

            // Batch 18: goods or money of a seller are still with this agent. The request stays open and the next night looks again.
            if (($why = self::whyNot($user)) !== null) {
                // Looked at every night: the same reason is told once (batch 49).
                Notice::inApp($user, $why, ['dedupe' => 'deletion:'.$requestId.':'.substr(md5($why), 0, 8)]);

                return false;
            }

            $notice = $request->notice_mobile_enc ?: $user->mobile;
            $erased = (string) config('hisabdali.account_security.deleted_name', 'মুছে ফেলা ব্যবহারকারী');

            // 1. Owned businesses close; everyone in them loses access.
            foreach (Business::query()->where('owner_id', $user->getKey())->where('status', '!=', 'closed')->get() as $business) {
                $before = $business->status;
                $business->forceFill(['status' => 'closed', 'closed_at' => $now])->save();

                DB::table('memberships')->where('business_id', $business->getKey())->where('status', '!=', Membership::REMOVED)
                    ->update(['status' => Membership::REMOVED, 'removed_at' => $now, 'removed_reason' => 'account_deleted', 'updated_at' => $now]);

                Audit::record('core.business.business.closed', $business,
                    summary: __('account_deletion.audit.business_closed', ['business' => $business->name], 'bn'),
                    changes: ['status' => [$before, 'closed']],
                    meta: ['reason' => 'account_deleted'],
                    business: $business,
                    actorType: 'system');
            }

            // 2. Memberships elsewhere end; the rows keep no name or number.
            DB::table('memberships')->where('user_id', $user->getKey())->where('status', '!=', Membership::REMOVED)
                ->update(['status' => Membership::REMOVED, 'removed_at' => $now, 'removed_reason' => 'account_deleted', 'updated_at' => $now]);

            foreach (DB::table('memberships')->where('user_id', $user->getKey())->pluck('id') as $membershipId) {
                DB::table('memberships')->where('id', $membershipId)->update([
                    'name' => $erased,
                    'mobile' => 'del-'.substr(str_replace('-', '', (string) $membershipId), 0, 16),
                ]);
            }

            // 4. Devices, sessions and tokens.
            Devices::signOutOthers($user, null, 'deletion', audit: false);

            // M01.06: a number change still on hold ends with the account.
            if (Schema::hasTable('account_security_requests')) {
                DB::table('account_security_requests')->where('user_id', $user->getKey())->whereIn('status', ['pending', 'approved'])
                    ->update(['status' => 'cancelled', 'review_note' => 'account_deleted', 'updated_at' => $now]);
            }

            // 5. Links from parties in other businesses.
            if (Schema::hasColumn('parties', 'linked_user_id')) {
                DB::table('parties')->where('linked_user_id', $user->getKey())->update(['linked_user_id' => null]);
            }

            // M03.10 (batch 13): saved addresses go; an order keeps its own copy for the seller's books.
            if (Schema::hasTable('user_addresses')) {
                DB::table('user_addresses')->where('user_id', $user->getKey())->delete();
            }

            // M20.03, M16.04 (batch 17): a review stays without the person and their photos; what they saved goes.
            if (Schema::hasTable('shop_reviews')) {
                \App\Modules\ShopReviews\Support\Reviews::forget($user);
            }
            if (Schema::hasTable('wishlist_items')) {
                \App\Modules\Wishlists\Support\Wishlist::forget($user);
            }

            // M22.02 (batch 49): the notices of the person: they say what the account did, and nobody reads them any more.
            DB::table('notifications')->where('user_id', $user->getKey())->delete();

            // M22.04 (batch 15): what they did not want to hear.
            if (Schema::hasTable('order_message_stops')) {
                DB::table('order_message_stops')->where('user_id', $user->getKey())->delete();
            }
            // M22.05 (batch 18): whether they wanted news.
            if (Schema::hasTable('area_message_stops')) {
                \App\Modules\AreaMessages\Support\NewsStops::forget($user);
            }

            // M36.04 (batch 16): what they asked about the books.
            if (Schema::hasTable('ai_questions')) {
                DB::table('ai_questions')->where('user_id', $user->getKey())->delete();
            }

            // M17 (batch 13): the bag goes, the buyer's own copy of an order loses the person; the seller's copy stays in their books.
            if (Schema::hasTable('shop_orders')) {
                DB::table('cart_lines')->where('user_id', $user->getKey())->delete();
                DB::table('shop_orders')->where('buyer_user_id', $user->getKey())->update([
                    'buyer_name' => $erased, 'buyer_mobile' => '', 'buyer_address' => null, 'buyer_note' => null,
                ]);
            }

            // M19.05 (batch 17): a delivery agent's name, papers and zones go; what sellers wrote about the money stays in their books.
            if (Schema::hasTable('delivery_agents')) {
                \App\Modules\Agents\Support\Agents::forget((string) $user->getKey(), $erased);
            }

            // M79.01 (batch 18): the employer's own record stays, without the link to this account.
            if (Schema::hasTable('employees')) {
                \App\Modules\Hr\Support\Employees::forget((string) $user->getKey());
            }

            // M42.01 (batch 26): so does the staff list of a salon.
            if (Schema::hasTable('salon_staff')) {
                \App\Modules\SalonServices\Support\Staff::forget((string) $user->getKey());
            }

            // M28.02 (batch 25): no crop alerts by SMS to this person any more, nor from the closed businesses.
            if (Schema::hasTable('crop_alert_people')) {
                \App\Modules\CropAlerts\Support\Alerts::forget((string) $user->getKey());
            }

            // M42.06 (batch 26): notes about the customers of this owner's closed salons, and who was reminded.
            if (Schema::hasTable('salon_customers')) {
                \App\Modules\SalonCustomers\Support\Customers::forget((string) $user->getKey());
                \App\Modules\SalonReminders\Support\Reminders::forget((string) $user->getKey());
            }

            // M49.02 (batch 30): notes beside the savings of a closed association of this owner, and who was reminded; the books stay.
            if (Schema::hasTable('coop_saving_rows')) {
                \App\Modules\CoopSavings\Support\DuesSms::forget((string) $user->getKey());
            }

            // M49.03 (batch 30): what members of such an association wanted a loan for, who stood surety, and the words of the committee; the books stay.
            if (Schema::hasTable('coop_loans')) {
                \App\Modules\CoopLoans\Support\MemberLoans::forget((string) $user->getKey());
            }

            // M49.05 (batch 31): the words over the shared profit of such an association; the sums are books and stay.
            if (Schema::hasTable('coop_profit_shares')) {
                \App\Modules\CoopProfit\Support\ProfitShares::forget((string) $user->getKey());
            }

            // M49.01, M49.04 (batch 30): what was written of the members of this owner's closed association, and who got the account by SMS; the books stay.
            if (Schema::hasTable('coop_members')) {
                \App\Modules\CoopMembers\Support\Members::forget((string) $user->getKey());
                \App\Modules\CoopPassbook\Support\Statements::forget((string) $user->getKey());
            }

            // M49.06 (batch 31): who was called to a meeting of such a business and who came, what was said and decided; that there was a meeting stays.
            if (Schema::hasTable('meetings')) {
                \App\Modules\Meetings\Support\Meetings::forget((string) $user->getKey());
            }

            // M50.05 (batch 31): notices of a closed building of this owner, who got an SMS, and which flats owed; the sums of the months stay.
            if (Schema::hasTable('flat_messages')) {
                \App\Modules\FlatNotices\Support\BuildingSms::forget((string) $user->getKey());
            }

            // M73.03 (batch 43): which guardian got an SMS about which students, in a school or coaching centre that closed with this owner.
            if (Schema::hasTable('edu_messages')) {
                \App\Modules\EduMessages\Support\GuardianSms::forget((string) $user->getKey());
            }

            // M76.01 (batch 44): patients of a chamber that closed with this owner, their consents and SMS; serials stay as numbers beside the fees in the books.
            if (Schema::hasTable('chamber_serials')) {
                \App\Modules\ChamberSerials\Support\Serials::forget((string) $user->getKey());
            }

            // M77 (batch 45): SMS on papers of a diagnostic centre that closed with this owner, and its bills, which name tests; its patients went with those of a chamber above; vouchers and ledger stay, with a number only.
            if (Schema::hasTable('diag_messages')) {
                \App\Modules\DiagReady\Support\PaperSms::forget((string) $user->getKey());
                \App\Modules\DiagBills\Support\Bills::forget((string) $user->getKey());
            }

            // M50.06 (batch 51): the gate books of the buildings that closed with this owner: who came, to which flat.
            if (Schema::hasTable('gate_visits')) {
                \App\Modules\GateBook\Support\Visits::forget((string) $user->getKey());
            }

            // M50.01, M50.02 (batch 31): who owned or rented a flat of such a building, and the words on receipts; the books stay.
            if (Schema::hasTable('flat_people')) {
                \App\Modules\FlatCharges\Support\Taking::forget((string) $user->getKey());
                \App\Modules\Flats\Support\FlatPeople::forget((string) $user->getKey());
            }

            // M53.01 (batch 32): the name in the lists of families, and every name of the families that closed with this owner; the books stay.
            if (Schema::hasTable('family_members')) {
                \App\Modules\Family\Support\Members::forget((string) $user->getKey());
            }

            // M53.03 to M53.05 (batch 33): budgets of a year, what is known of money from abroad and the words of a month, in the families that closed with this owner.
            if (Schema::hasTable('family_year_plans')) {
                \App\Modules\FamilyYear\Support\YearPlans::forget((string) $user->getKey());
            }
            if (Schema::hasTable('family_remits')) {
                \App\Modules\FamilyRemits\Support\Remits::forget((string) $user->getKey());
            }
            if (Schema::hasTable('family_month_words')) {
                \App\Modules\FamilySummary\Support\MonthWords::forget((string) $user->getKey());
            }

            // M54.01, M54.06 (batch 33): who lived in a mess of this owner that is closed now, and the papers of handovers; the books stay.
            if (Schema::hasTable('mess_managers')) {
                \App\Modules\MessPeople\Support\Members::forget((string) $user->getKey());
            }
            // M54.05, M54.06 (batch 33): names in the kept figures of its months, and who got the account by SMS.
            if (Schema::hasTable('mess_months')) {
                \App\Modules\MessMoney\Support\AccountSms::forget((string) $user->getKey());
            }

            // M56.02, M56.04 (batch 34): own papers with their pictures, special days.
            if (Schema::hasTable('my_papers')) {
                \App\Modules\MyPapers\Support\Papers::forget((string) $user->getKey());
                \App\Modules\MyDays\Support\Days::forget((string) $user->getKey());
            }

            // M55.03, M55.04 (batch 34): bills to tenants, what is charged and who got SMS; the books stay.
            if (Schema::hasTable('rent_bills')) {
                \App\Modules\RentBills\Support\RentBills::forget((string) $user->getKey());
            }

            // M55.01 (batch 33): who lived where in the houses of this owner, NID and pictures, addresses and notes; the books stay.
            if (Schema::hasTable('rent_tenancies')) {
                \App\Modules\Tenants\Support\Tenancies::forget((string) $user->getKey());
                // M55.06 (batch 34): what was mended, with its pictures, and offices, numbers and sums of the taxes of these houses; the books stay.
                Schema::hasTable('rent_repairs') && \App\Modules\RentRepairs\Support\Repairs::forget((string) $user->getKey());
                Schema::hasTable('rent_taxes') && \App\Modules\RentTaxes\Support\Taxes::forget((string) $user->getKey());
                \App\Modules\MyTasks\Support\Tasks::forget((string) $user->getKey());
            }

            // M48.01 (batch 29): who belonged to a mosque of this owner or gave to it, that is closed now, goes with every note.
            if (Schema::hasTable('community_people')) {
                \App\Modules\CommunityPeople\Support\People::forget((string) $user->getKey());
            }

            // M48.02 (batch 30): gifts in kind, agreed subscriptions and names of who counted a box of such a mosque go; the books stay.
            if (Schema::hasTable('mosque_donations')) {
                \App\Modules\MosqueDonations\Support\Donations::forget((string) $user->getKey());
            }

            // M51.02 (batch 31): gifts in kind, terms of grants and agreed subscriptions of a club of this owner, that is closed now, go; the books stay.
            if (Schema::hasTable('club_gifts')) {
                \App\Modules\ClubGifts\Support\Gifts::forget((string) $user->getKey());
            }

            // M51.05 (batch 32): the words, committee and givers of the annual reports of such a club go; the sums stay.
            if (Schema::hasTable('club_years')) {
                \App\Modules\ClubYear\Support\YearReports::forget((string) $user->getKey());
            }

            // M48.06 (batch 30): who gave goes from every version of the public accounts of such a mosque.
            if (Schema::hasTable('mosque_public_accounts')) {
                \App\Modules\MosquePublic\Support\PublicAccounts::forget((string) $user->getKey());
            }

            // M47.01 (batch 29): addresses, e-mails and phones of the clients of this owner's closed agencies, and what was written about hours of work.
            if (Schema::hasTable('free_clients')) {
                \App\Modules\FreeProjects\Support\Clients::forget((string) $user->getKey());
            }

            // M44.02 (batch 27): passports, visas and pictures of the travellers of this owner's closed agencies go.
            if (Schema::hasTable('travellers')) {
                \App\Modules\Travellers\Support\TravellerPapers::forget((string) $user->getKey());
            }

            // M44.03 (batch 27): names typed into bookings and notes of this owner's closed agencies; the sums stay in the books.
            if (Schema::hasTable('travel_bookings')) {
                \App\Modules\TravelBookings\Support\Bookings::forget((string) $user->getKey());
            }

            // M44.05 (batch 28): words and notes on the costs of groups go too.
            if (Schema::hasTable('travel_costs')) {
                \App\Modules\TravelCosts\Support\Costs::forget((string) $user->getKey());
            }

            // M46.04 and M46.05 (batch 29): words and notes on paper that was used and on work done outside go too.
            if (Schema::hasTable('press_outside_bills')) {
                \App\Modules\PressStock\Support\PaperUse::forget((string) $user->getKey());
                \App\Modules\PressOutside\Support\Outside::forget((string) $user->getKey());
            }

            // M83.04 (batch 46): who medicine was handed to and notes on returns of this owner's closed pharmacies go too; the sums stay in the books.
            if (Schema::hasTable('med_returns')) {
                \App\Modules\MedReturns\Support\Returns::forget((string) $user->getKey());
            }

            // M76.02 (batch 44): which serial paid what in this owner's closed chamber; the money stays in the books, without a name. Before the serials.
            if (Schema::hasTable('chamber_fees')) {
                \App\Modules\ChamberFees\Support\VisitFees::forget((string) $user->getKey());
            }

            // M73.02, M74.02 (batch 43): what students of this owner's closed schools and coaching centres were asked and what was agreed; the money stays in the books.
            if (Schema::hasTable('edu_charges')) {
                \App\Modules\EduFees\Support\Receipts::forget((string) $user->getKey());
            }

            // M73.01, M74.02 (batch 43): the students of such a school or coaching centre, their classes and the consents of the guardians. After what was asked of them.
            if (Schema::hasTable('edu_students')) {
                \App\Modules\EduStudents\Support\Students::forget((string) $user->getKey());
            }

            // M61.01 (batch 37): notes on paddy that was dried and milled go too.
            if (Schema::hasTable('mill_runs')) {
                \App\Modules\MillRuns\Support\Runs::forget((string) $user->getKey());
            }

            // M61.02 to M61.04 (batch 37): names and words on the sacks of farmers, and on advances against them.
            if (Schema::hasTable('cold_lots')) {
                \App\Modules\ColdLots\Support\LotDesk::forget((string) $user->getKey());
                \App\Modules\SackAdvances\Support\SackAdvances::forget((string) $user->getKey());
            }

            // M64.02, M64.03 (batch 38): names and places of sites, drivers and vehicles.
            if (Schema::hasTable('site_deliveries')) {
                \App\Modules\SiteCredits\Support\Sites::forget((string) $user->getKey());
                \App\Modules\SiteDeliveries\Support\Deliveries::forget((string) $user->getKey());
            }

            // M67.03, M67.04 (batch 40): places and words of orders for events, notes of the round.
            if (Schema::hasTable('bake_supplies')) {
                \App\Modules\BakeOrders\Support\BakeOrders::forget((string) $user->getKey());
                \App\Modules\BakeSupplies\Support\Outlets::forget((string) $user->getKey());
            }

            // M66.03 (batch 39): words of schools, their lists and orders.
            if (Schema::hasTable('school_orders')) {
                \App\Modules\SchoolOrders\Support\Schools::forget((string) $user->getKey());
            }

            // M67.05, M68.04 (batch 40): words about makers and teams.
            if (Schema::hasTable('baker_wage_lines') && Schema::hasTable('event_team_jobs')) {
                \App\Modules\BakerWages\Support\Reckon::forget((string) $user->getKey());
                \App\Modules\EventCosts\Support\EventCostReport::forget((string) $user->getKey());
            }

            // M82.02 (batch 46): waiters and words on orders of a restaurant; this person is no waiter of any business any more.
            if (Schema::hasTable('rest_orders') && Schema::hasTable('rest_slips')) {
                \App\Modules\RestOrders\Support\Orders::forget((string) $user->getKey());
            }

            // M82.04 (batch 46): names at the market of a restaurant and words about wasted food.
            if (Schema::hasTable('rest_markets') && Schema::hasTable('rest_wastes')) {
                \App\Modules\RestMarket\Support\MarketReport::forget((string) $user->getKey());
            }

            // M70.03, M71.03, M72.03 (batch 42): words about people and their work.
            if (Schema::hasTable('work_wage_payments')) {
                \App\Modules\WorkWages\Support\Reckon::forget((string) $user->getKey());
            }

            // M74.03 (batch 44): who came to which lesson, and who taught.
            if (Schema::hasTable('edu_sessions')) {
                \App\Modules\EduDays\Support\Sessions::forget((string) $user->getKey());
            }

            // M74.01 (batch 43): words on batches, lessons and closed days of a coaching centre.
            if (Schema::hasTable('edu_batches')) {
                \App\Modules\EduBatches\Support\Batches::forget((string) $user->getKey());
            }

            // M74.04 (batch 44): words beside the pay of teachers.
            if (Schema::hasTable('edu_pay_payments')) {
                \App\Modules\EduPay\Support\Rates::forget((string) $user->getKey());
            }

            // M72.01 (batch 42): words on seasons and bricks of a kiln.
            if (Schema::hasTable('brick_outs')) {
                \App\Modules\BrickSeasons\Support\Seasons::forget((string) $user->getKey());
            }

            // M72.04 (batch 43): words on sorted bricks; trucks, drivers and places of sales.
            if (Schema::hasTable('brick_sales')) {
                \App\Modules\BrickGoods\Support\Sortings::forget((string) $user->getKey());
                \App\Modules\BrickSales\Support\BrickSales::forget((string) $user->getKey());
            }

            // M85.05 (batch 47): words about brood fish, rounds, what was used and sales of this owner's closed hatcheries.
            if (Schema::hasTable('hatch_moves')) {
                \App\Modules\Hatchery\Support\Lots::forget((string) $user->getKey());
            }

            // M85.01 to M85.04 (batch 47): words about leases, cycles, arots and sales of this owner's closed fish farms.
            if (Schema::hasTable('fish_sale_slips')) {
                \App\Modules\FishSales\Support\FishSales::forget((string) $user->getKey());
            }

            // M84.04 (batch 47): the garage keeps its mechanics without this login; names in this owner's closed garages go.
            if (Schema::hasTable('garage_commissions')) {
                \App\Modules\GarageMechanics\Support\Mechanics::forget((string) $user->getKey());
            }

            // M72.03 (batch 42): words about sardars of a brick kiln.
            if (Schema::hasTable('brick_settlings')) {
                \App\Modules\BrickDadons\Support\Sardars::forget((string) $user->getKey());
            }

            // M71.01 (batch 42): names, places and pictures on orders for furniture.
            if (Schema::hasTable('furniture_orders')) {
                \App\Modules\FurnitureOrders\Support\FurnitureOrders::forget((string) $user->getKey());
            }

            // M71.02 (batch 42): words on measured wood and on the work of a furniture workshop.
            if (Schema::hasTable('furniture_makes')) {
                \App\Modules\FurnitureGoods\Support\Tallies::forget((string) $user->getKey());
                \App\Modules\FurnitureMakes\Support\Makes::forget((string) $user->getKey());
            }

            // M70.01, M70.02 (batch 41): what products are made of, and words on production orders.
            if (Schema::hasTable('factory_runs')) {
                \App\Modules\FactoryBoms\Support\Boms::forget((string) $user->getKey());
                \App\Modules\FactoryOrders\Support\Orders::forget((string) $user->getKey());
            }

            // M70.05 (batch 42): places and who took goods on orders of buyers.
            if (Schema::hasTable('factory_buyer_orders')) {
                \App\Modules\FactoryBuyers\Support\BuyerOrders::forget((string) $user->getKey());
            }

            // M67.01, M67.02 (batch 40): how things are made, and words on what was made.
            if (Schema::hasTable('bake_batches')) {
                \App\Modules\BakeRecipes\Support\Recipes::forget((string) $user->getKey());
                \App\Modules\BakeBatches\Support\Batches::forget((string) $user->getKey());
            }

            // M66.04 (batch 40): words on seasons, terms of publishers and books sent back to them.
            if (Schema::hasTable('book_returns')) {
                \App\Modules\BookSeasons\Support\PublisherReturns::forget((string) $user->getKey());
            }

            // M69.02 (batch 41): words on bookings of a hotel.
            if (Schema::hasTable('hotel_stays')) {
                \App\Modules\HotelStays\Support\Stays::forget((string) $user->getKey());
            }

            // M77.03 (batch 45): referring doctors of a diagnostic centre, what was reckoned and given; vouchers and ledger stay.
            if (Schema::hasTable('diag_referrers')) {
                \App\Modules\DiagReferrers\Support\Referrers::forget((string) $user->getKey());
            }

            // M69.05 (batch 41): words about online agents of a hotel.
            if (Schema::hasTable('hotel_agent_stays')) {
                \App\Modules\HotelAgents\Support\Agents::forget((string) $user->getKey());
            }

            // M69.03 (batch 41): guests of a hotel, their identity papers and the files.
            if (Schema::hasTable('hotel_guests')) {
                \App\Modules\HotelGuests\Support\Guests::forget((string) $user->getKey());
            }

            // M68.05 (batch 41): places and words of things lent for rent, words of the log of things.
            if (Schema::hasTable('gear_hires') && Schema::hasTable('event_gear_uses')) {
                \App\Modules\EventGears\Support\Gears::forget((string) $user->getKey());
                \App\Modules\GearHires\Support\Hires::forget((string) $user->getKey());
            }

            // M68.01 (batch 40): titles, places and words of booked events.
            if (Schema::hasTable('event_bookings')) {
                \App\Modules\EventBookings\Support\Bookings::forget((string) $user->getKey());
            }

            // M65.02 (batch 39): words on the matched days of an agent.
            if (Schema::hasTable('mfs_days')) {
                \App\Modules\MfsDays\Support\Days::forget((string) $user->getKey());
            }

            // M64.05 (batch 39): words about the work on quotations for big orders.
            if (Schema::hasTable('build_quotes')) {
                \App\Modules\BuildQuotes\Support\Quotes::forget((string) $user->getKey());
            }

            // M44.06 (batch 28): who was told what about a journey, and who agreed to SMS.
            if (Schema::hasTable('travel_messages')) {
                \App\Modules\TravelReminders\Support\Told::forget((string) $user->getKey());
            }

            // M37.02 (batch 21): the business of this owner is closed now; NID, licences and pictures of its drivers go.
            if (Schema::hasTable('drivers')) {
                \App\Modules\Drivers\Support\Drivers::forget((string) $user->getKey());
            }

            // M27.03 (batch 25): "something is wrong here" told about an entry stays without the person and the business.
            if (Schema::hasTable('farm_knowledge_reports')) {
                \App\Modules\FarmKnowledge\Support\Reports::forget((string) $user->getKey());
            }

            // M27.01, M27.04 (batch 25): pictures of crops and questions to the farm expert of this owner's closed businesses.
            if (Schema::hasTable('farm_cases')) {
                \App\Modules\FarmCases\Support\Cases::forget((string) $user->getKey());
                \App\Modules\CropPhotos\Support\PlantLooks::forget((string) $user->getKey());
            }

            // M52.01 (batch 32): pictures of receipts of this owner's own book.
            if (Schema::hasTable('home_receipts')) {
                \App\Modules\HomeMoney\Support\Receipts::forget((string) $user->getKey());
            }

            // M43.01 (batch 27): pictures of clothes of this owner's businesses.
            if (Schema::hasTable('laundry_photos')) {
                \App\Modules\LaundryOrders\Support\Photos::forget((string) $user->getKey());
            }

            // M43.05, M43.06 (batch 27): pictures of claims, and who was told that the clothes are ready.
            if (Schema::hasTable('laundry_claims')) {
                \App\Modules\LaundryClaims\Support\ClaimPhotos::forget((string) $user->getKey());
                \App\Modules\LaundrySms\Support\Told::forget((string) $user->getKey());
            }

            // M62.02, M62.03 (batch 37): measurements of customers of this owner's closed shops, and who was told that the clothes are ready.
            if (Schema::hasTable('tailor_measures')) {
                \App\Modules\TailorMeasures\Support\Measures::forget((string) $user->getKey());
                \App\Modules\TailorOrders\Support\Orders::forget((string) $user->getKey());
                \App\Modules\TailorSms\Support\Told::forget((string) $user->getKey());
                \App\Modules\TailorWages\Support\Reckon::forget((string) $user->getKey()); // batch 38 (M62.04)
            }

            // M63.04, M63.05 (batch 38): papers of who sold used phones to this owner's closed shops, their words and who bought by instalments with whom; the books stay.
            if (Schema::hasTable('used_phone_papers')) {
                \App\Modules\UsedPhones\Support\SellerPapers::forget((string) $user->getKey());
                \App\Modules\SalePlans\Support\SalePlans::forget((string) $user->getKey());
            }

            // M63.01, M63.02 (batch 38): things customers of this owner's closed phone shops brought under warranty.
            if (Schema::hasTable('warranty_claims')) {
                \App\Modules\Warranties\Support\Claims::forget((string) $user->getKey());
            }

            // M63.03 (batch 38): things of customers in the closed repair shops of this owner, and who was told that they are ready.
            if (Schema::hasTable('repair_tickets')) {
                \App\Modules\Repairs\Support\Tickets::forget((string) $user->getKey());
                \App\Modules\RepairSms\Support\Told::forget((string) $user->getKey());
            }

            // M78.01, M78.02 (batch 45): words about animals and their treatment in this owner's closed vet clinics; bills stay in the books.
            if (Schema::hasTable('vet_visits')) {
                \App\Modules\VetVisits\Support\Visits::forget((string) $user->getKey());
            }

            // M78.03 (batch 45): who agreed to SMS and who was told of a vaccine day, of this owner's closed vet clinics.
            if (Schema::hasTable('vet_messages')) {
                \App\Modules\VetVaccines\Support\VaccineSms::forget((string) $user->getKey());
            }

            // M84.01, M84.02 (batch 47): vehicles of customers and words about them in this owner's closed garages.
            if (Schema::hasTable('garage_jobs')) {
                \App\Modules\GarageJobs\Support\Jobs::forget((string) $user->getKey());
            }

            // M84.03 (batch 47): names of shops and words beside parts from outside, of this owner's closed garages.
            if (Schema::hasTable('garage_outside_parts')) {
                \App\Modules\GarageBills\Support\OutsideParts::forget((string) $user->getKey());
            }

            // M84.05 (batch 47): next services of customers' vehicles, who agreed to SMS and who was told, of this owner's closed garages.
            if (Schema::hasTable('garage_messages')) {
                \App\Modules\GarageReminders\Support\GarageSms::forget((string) $user->getKey());
                \App\Modules\GarageReminders\Support\Reminders::forget((string) $user->getKey());
            }

            // M43.04 (batch 27): trips of a laundry lose the link to this login; addresses of customers of this owner's closed laundries go.
            if (Schema::hasTable('laundry_trips')) {
                \App\Modules\LaundryTrips\Support\Trips::forget((string) $user->getKey());
            }

            // M39.02 (batch 24): pictures of rented vehicles of this owner's businesses.
            if (Schema::hasTable('rental_handover_photos')) {
                \App\Modules\RentalHandovers\Support\HandoverPhotos::forget((string) $user->getKey());
            }

            // M38.06 (batch 24): the own account as a driver is not shown to anybody any more, and what was written about it goes.
            if (Schema::hasTable('driver_views')) {
                \App\Modules\DriverLedger\Support\DriverViews::forget((string) $user->getKey());
            }

            // M37.06 (batch 24): words, numbers of cases and pictures of accidents of this owner's closed businesses.
            if (Schema::hasTable('vehicle_incidents')) {
                \App\Modules\VehicleIncidents\Support\Incidents::forget((string) $user->getKey());
            }

            // M81.02 (batch 22): the business is closed, so its page for buyers goes, with prices, areas and words.
            if (Schema::hasTable('service_providers')) {
                \App\Modules\ServiceProviders\Support\Providers::forget((string) $user->getKey(), $erased);
            }

            // M15.14 (batch 17): visits to see a vehicle go with the person; the seller has no use for them any more.
            if (Schema::hasTable('listing_viewings')) {
                DB::table('listing_viewings')->where('user_id', $user->getKey())->delete();
            }

            // M80.11 (batch 20): what they paid for ads stays as a paper of money, without the words of the ad.
            if (Schema::hasTable('ad_orders')) {
                \App\Modules\AdBoosts\Support\AdOrders::forget((string) $user->getKey());
            }

            // M80.13 (batch 22): the verified mark ends; NID, birth date and pictures go at once.
            if (Schema::hasTable('identity_checks')) {
                \App\Modules\IdentityChecks\Support\IdentityChecks::forget((string) $user->getKey());
            }

            // M29.01 (batch 25): prices this person told stay without a name.
            if (Schema::hasTable('market_prices')) {
                \App\Modules\MarketPrices\Support\Prices::forget((string) $user->getKey());
            }

            // M80.12 (batch 22): open orders of packages end, and the pages of their shops go.
            if (Schema::hasTable('ad_package_orders')) {
                \App\Modules\AdPackages\Support\AdPackageOrders::forget((string) $user->getKey());
            }

            // M81.16 (batch 48): an order of a membership of services that is not paid ends; what was paid stays as a paper of money.
            if (Schema::hasTable('service_memberships')) {
                \App\Modules\ServiceMembers\Support\MemberOrders::forget((string) $user->getKey());
            }

            // M52.03 (batch 32): names, banks, numbers and words of the savings in this owner's own book.
            if (Schema::hasTable('home_savings')) {
                \App\Modules\HomeSavings\Support\Savings::forget((string) $user->getKey());
            }

            // M13.19 (batch 26): their own sheets of zakat go; those of the closed businesses lose to whom something was given.
            if (Schema::hasTable('zakat_sheets')) {
                \App\Modules\Zakat\Support\Sheets::forget((string) $user->getKey());
            }

            // M29.02 (batch 25): the prices they follow.
            if (Schema::hasTable('price_watches')) {
                \App\Modules\PriceBoard\Support\Watches::forget((string) $user->getKey());
            }

            // M80.15 (batch 24): their searches go, and what others wrote about them; what they wrote about others stays without them.
            if (Schema::hasTable('ad_ratings')) {
                \App\Modules\AdSearches\Support\AdSearches::forget((string) $user->getKey());
                \App\Modules\AdRatings\Support\AdRatings::forget((string) $user->getKey());
            }

            // M80.18 (batch 48): before the ads and talks: wishes for a safe deal end, words, pictures and the account number go; the sums stay without the person.
            if (Schema::hasTable('safe_deals')) {
                \App\Modules\SafeDeals\Support\SafeDeals::forget((string) $user->getKey());
            }

            // M80.02 (batch 19): their ads, drafts and pictures go.
            if (Schema::hasTable('ads')) {
                \App\Modules\Classifieds\Support\Ads::forget((string) $user->getKey());
            }

            // M80.05, M80.06 (batch 20): their talks about ads, prices, calls, saved ads and looks go; what a report still keeps as soon as that is over.
            if (Schema::hasTable('ad_chats')) {
                \App\Modules\AdChats\Support\AdChats::forget((string) $user->getKey());
            }

            // M81.16 (batch 48): out of every office first; its bookings go on to somebody else of it.
            if (Schema::hasTable('service_offices')) {
                \App\Modules\ServiceOffices\Support\OfficePeople::forget((string) $user->getKey());
            }

            // M81.04 (batch 22): bookings of services that are ahead are cancelled; name, number, address, problem and pictures go from all of them.
            if (Schema::hasTable('service_bookings')) {
                \App\Modules\ServiceBookings\Support\Bookings::forget((string) $user->getKey(), $erased);
            }

            // M81.16 (batch 48): after the bookings: yearly contracts end, and the person goes out of them.
            if (Schema::hasTable('service_contracts')) {
                \App\Modules\ServicePlans\Support\Contracts::forget((string) $user->getKey(), $erased);
            }

            // M81.12 (batch 24): what they wrote about a provider stays without the person; the stars and marks they got go.
            if (Schema::hasTable('service_ratings')) {
                \App\Modules\ServiceRatings\Support\Ratings::forget((string) $user->getKey());
            }

            // M81.09 (batch 23): bills of services stay for the provider and the law, without the person.
            if (Schema::hasTable('service_bills')) {
                \App\Modules\ServiceBills\Support\Bills::forget((string) $user->getKey());
            }

            // M35.04 (batch 23): what they wrote from QR pages stays with the owner, who never knew who it was; the account, number and pictures go.
            if (Schema::hasTable('qr_messages')) {
                \App\Modules\QrMessages\Support\QrMessages::forget((string) $user->getKey());
            }

            // Batch 20: what they sent from the website.
            if (Schema::hasTable('site_messages')) {
                \App\Modules\SiteMessages\Support\SiteMessages::forget((string) $user->getKey());
            }

            // M20.01 (batch 15): what was complained stays for the seller and the law, without the person.
            if (Schema::hasTable('complaints')) {
                DB::table('complaints')->where('user_id', $user->getKey())->update(['person_name' => $erased, 'person_mobile' => '']);
            }

            // M81.15 (batch 23): the reasons and notes HisabDali wrote at their bookings of services.
            if (Schema::hasTable('service_board_notes')) {
                \App\Modules\ServiceBoard\Support\BoardActs::forget((string) $user->getKey());
            }

            // M20.04 (batch 17): their talks with shops go, and what a report or a dispute still keeps as soon as that is over.
            if (Schema::hasTable('shop_chats')) {
                ShopChats::forget((string) $user->getKey());
            }

            // M21.01 (batch 18): a used coupon stays counted, without the person.
            if (Schema::hasTable('coupon_uses')) {
                CouponUses::forget((string) $user->getKey());
            }

            // M16.05 (batch 17): price offers stay for the seller, without the person and what they wrote.
            if (Schema::hasTable('price_offers')) {
                DB::table('price_offer_steps')->where('user_id', $user->getKey())->where('side', 'buyer')->update(['note' => null]);
                DB::table('price_offers')->where('user_id', $user->getKey())->update(['person_name' => $erased]);
            }

            // 3. The person.
            $last4 = Mobile::last4($user->mobile) ?? $user->mobile_last4;
            $user->forceFill([
                'name' => $erased,
                'mobile' => null,
                'mobile_last4' => $last4,
                'email' => null,
                'password' => Hash::make(Str::random(64)),
                'district' => null,
                'upazila' => null,
                'remember_token' => null,
                'status' => 'deleted',
                'deleted_at' => $now,
                'anonymized_at' => $now,
            ])->save();

            // 7. Done; the number for the SMS is not kept.
            $request->forceFill(['status' => DeletionRequest::COMPLETED, 'completed_at' => $now, 'notice_mobile_enc' => null])->save();

            Audit::record('core.account.deletion.completed', $request,
                summary: __('account_deletion.audit.completed', ['last4' => $last4], 'bn'),
                changes: ['status' => [DeletionRequest::REQUESTED, DeletionRequest::COMPLETED]],
                meta: ['mobile_last4' => $last4],
                business: false,
                actorType: 'system');

            Audit::record('core.security.account.anonymized', $user,
                summary: __('account_deletion.audit.anonymized', ['last4' => $last4], 'bn'),
                business: false,
                actorType: 'system');

            return true;
        });

        if ($done) {
            Notice::security($notice, __('account_deletion.notice.completed_sms', [], 'bn'));
        }

        return $done;
    }

    /** "০৮/০১/২০২৭" in Asia/Dhaka. */
    public static function date(?\DateTimeInterface $at): string
    {
        return $at ? Display::date(Carbon::instance($at)->timezone('Asia/Dhaka')) : '';
    }

    /** In-app note to active members of the person's own businesses. */
    private static function tellMembers(User $user, string $text): void
    {
        $businessIds = Business::query()->where('owner_id', $user->getKey())->where('status', '!=', 'closed')->pluck('id');

        if ($businessIds->isEmpty()) {
            return;
        }

        $members = User::query()->whereIn('id', Membership::query()->withoutGlobalScope('business')
            ->whereIn('business_id', $businessIds)
            ->where('status', Membership::ACTIVE)
            ->where('user_id', '!=', $user->getKey())
            ->select('user_id'))->get();

        foreach ($members as $member) {
            Notice::inApp($member, $text, ['title' => __('account_deletion.notice.members_title', [], $member->locale === 'en' ? 'en' : 'bn')]);
        }
    }
}
