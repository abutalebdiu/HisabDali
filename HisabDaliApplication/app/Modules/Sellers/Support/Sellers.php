<?php

namespace App\Modules\Sellers\Support;

use App\Models\Business;
use App\Modules\Commission\Support\SellerStanding;
use App\Modules\Disputes\Support\Disputes;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Sellers\Models\SellerLicence;
use App\Modules\Sellers\Models\SellerPaper;
use App\Modules\Sellers\Models\SellerProfile;
use App\Support\Audit\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M15.01 Seller verification and M24.05 its approval: the only place that
 * makes or changes seller_profiles rows. Added by hand (batch 10).
 *
 *     Sellers::canPublish($business)   // the one question other modules ask before anything of a
 *                                      // seller goes public (store page, listings M15.11, orders)
 *
 * Steps: draft → submitted → approved | more_info | rejected;
 * more_info, rejected → submitted again; suspended → approved (or back to
 * the queue when it was waiting).
 * When a verified seller changes the name, NID, mobile, address, kind or a
 * paper, the application goes back to "submitted" (is_recheck) and the
 * seller is not verified until the admin looks again. Every step is kept
 * in seller_decisions with its reason and audited; NID and mobile numbers
 * never go into the log. There is no NID API: the admin compares by eye.
 */
final class Sellers
{
    /** Decision => statuses it may start from. */
    private const FROM = [
        'approve' => [SellerProfile::SUBMITTED],
        'more_info' => [SellerProfile::SUBMITTED],
        'reject' => [SellerProfile::SUBMITTED, SellerProfile::MORE_INFO],
        'suspend' => [SellerProfile::APPROVED, SellerProfile::SUBMITTED],
        'restore' => [SellerProfile::SUSPENDED],
    ];

    private const TO = [
        'approve' => SellerProfile::APPROVED,
        'more_info' => SellerProfile::MORE_INFO,
        'reject' => SellerProfile::REJECTED,
        'suspend' => SellerProfile::SUSPENDED,
        // Verified again, unless it was still waiting when it was suspended (see decide()).
        'restore' => SellerProfile::APPROVED,
    ];

    public const DECISIONS = ['approve', 'more_info', 'reject', 'suspend', 'restore'];

    /** Plain details whose change makes a verified seller wait for a new check. */
    private const KEY_FIELDS = ['full_name', 'nid', 'mobile', 'address'];

    public static function for(Business $business): ?SellerProfile
    {
        return SellerProfile::query()->where('business_id', $business->getKey())->first();
    }

    /**
     * May this business show or sell anything online now? Only a verified
     * seller, not suspended, whose required licences (a shop's trade
     * licence) are checked and in date, in an active business with the
     * Seller Center on.
     */
    public static function canPublish(Business $business): bool
    {
        return self::whyNotPublish($business) === null;
    }

    /** Null when the business may publish, else the reason key (lang sellers.not_publish.*). */
    public static function whyNotPublish(Business $business): ?string
    {
        if ($business->status !== 'active') {
            return 'business';
        }

        if (! ModuleSwitch::on($business, (string) SellerSettings::get('module'))) {
            return 'module';
        }

        $profile = self::for($business);

        if ($profile === null || ! $profile->isApproved()) {
            return $profile?->status === SellerProfile::SUSPENDED ? 'suspended' : 'not_verified';
        }

        foreach (SellerSettings::licencesFor((string) $profile->seller_kind) as $type) {
            if (! Licences::query($business)->where('licence_type', $type)->valid()->exists()) {
                return 'licence';
            }
        }

        // Batch 14 (M18.09): too much owed to HisabDali, or an invoice past its last day.
        if (SellerStanding::stopped($business)) {
            return 'dues';
        }

        // Batch 16 (M20.02): money a buyer should have back by now, by HisabDali's decision.
        if (Disputes::stops($business)) {
            return 'dispute';
        }

        return null;
    }

    /** A new application form, not saved yet, with the kind that suits the business type. */
    public static function blank(Business $business): SellerProfile
    {
        $kinds = (array) SellerSettings::get('kind_by_type');
        $profile = new SellerProfile;
        $profile->forceFill(['business_id' => $business->getKey(), 'seller_kind' => $kinds[$business->type] ?? 'shop']);

        return $profile;
    }

    /**
     * Save the seller's details and new papers.
     *
     * @param  array{seller_kind: string, full_name: string, nid: string, mobile: string, address: string}  $data
     * @param  array<string, UploadedFile>  $files  kind => file
     */
    public static function save(Business $business, array $data, array $files, ?string $userId): SellerProfile
    {
        return DB::transaction(function () use ($business, $data, $files, $userId) {
            $profile = SellerProfile::query()->where('business_id', $business->getKey())->lockForUpdate()->first();
            $new = $profile === null;

            if ($new) {
                $profile = self::blank($business);
                $profile->forceFill(['application_no' => self::nextNumber(), 'created_by' => $userId]);
            } elseif (! $profile->isEditable()) {
                throw new SellerException('locked_'.($profile->status === SellerProfile::SUSPENDED ? 'suspended' : 'submitted'));
            }

            // The ciphertext differs every time, so changes are found on the plain values.
            $changed = [];
            foreach (self::KEY_FIELDS as $field) {
                if ((string) $profile->{$field} !== (string) $data[$field]) {
                    $changed[] = $field;
                }
            }
            if ($profile->seller_kind !== $data['seller_kind']) {
                $changed[] = 'seller_kind';
            }

            foreach (self::KEY_FIELDS as $field) {
                if ($new || in_array($field, $changed, true)) {
                    $profile->{$field} = $data[$field];
                }
            }
            $profile->forceFill(['seller_kind' => $data['seller_kind']])->save();

            foreach ($files as $kind => $file) {
                SellerPapers::put($profile, $kind, $file, $userId);
                $changed[] = 'paper:'.$kind;
            }

            if ($changed !== []) {
                Audit::record('commerce.seller.profile.'.($new ? 'created' : 'updated'), $profile,
                    summary: __('sellers.audit.saved', ['number' => $profile->application_no], 'bn'),
                    // Which details changed, never their values.
                    meta: ['fields' => implode(', ', $changed)], business: $business);
            }

            if ($profile->isApproved() && $changed !== []) {
                $complete = self::missing($profile) === [];
                self::move($profile, $complete ? SellerProfile::SUBMITTED : SellerProfile::MORE_INFO, 'recheck',
                    __('sellers.history.recheck_reason', [], 'bn'), 'user', $userId,
                    ['is_recheck' => true, 'submitted_at' => $complete ? now() : $profile->submitted_at]);
            }

            return $profile;
        });
    }

    /**
     * What is still missing before it can be sent: papers and licences,
     * as lang-ready labels keyed "paper:nid_front", "licence:trade", "field:nid".
     *
     * @return array<string, string>
     */
    public static function missing(SellerProfile $profile): array
    {
        $missing = [];

        foreach (self::KEY_FIELDS as $field) {
            if (blank($profile->{$field})) {
                $missing['field:'.$field] = __('sellers.fields.'.$field);
            }
        }

        $have = $profile->papers()->pluck('kind')->all();
        foreach (SellerSettings::papersFor((string) $profile->seller_kind) as $kind) {
            if (! in_array($kind, $have, true)) {
                $missing['paper:'.$kind] = __('sellers.papers.'.$kind);
            }
        }

        foreach (SellerSettings::licencesFor((string) $profile->seller_kind) as $type) {
            if (! self::hasLicence($profile, $type)) {
                $missing['licence:'.$type] = __('seller_licences.options.licence_type.'.$type);
            }
        }

        return $missing;
    }

    /** The seller sends it, with the consent tick. */
    public static function submit(Business $business, bool $consent, ?string $userId): SellerProfile
    {
        return DB::transaction(function () use ($business, $consent, $userId) {
            $profile = SellerProfile::query()->where('business_id', $business->getKey())->lockForUpdate()->first();

            if ($profile === null || ! $profile->canSubmit()) {
                throw new SellerException('cannot_submit');
            }
            if (! $consent) {
                throw new SellerException('consent', field: 'consent');
            }
            if (($missing = self::missing($profile)) !== []) {
                throw new SellerException('missing', ['list' => implode(', ', $missing)]);
            }

            self::move($profile, SellerProfile::SUBMITTED, 'submitted', null, 'user', $userId, [
                'consent_version' => (string) SellerSettings::get('consent_version'),
                'consent_at' => now(),
                'consent_by' => $userId,
                'submitted_at' => now(),
            ]);

            Audit::record('commerce.seller.profile.submitted', $profile,
                summary: __('sellers.audit.submitted', ['number' => $profile->application_no], 'bn'),
                meta: ['consent_version' => $profile->consent_version], business: $business);

            return $profile;
        });
    }

    /** Can the admin take this decision now? */
    public static function canDecide(SellerProfile $profile, string $action): bool
    {
        return in_array($profile->status, self::FROM[$action] ?? [], true);
    }

    /**
     * The admin's decision, always with a reason. Approving needs every
     * paper, and the required licences already checked and in date.
     */
    public static function decide(SellerProfile $profile, string $action, string $reason, string $adminId): SellerProfile
    {
        $profile = DB::transaction(function () use ($profile, $action, $reason, $adminId) {
            $row = SellerProfile::query()->lockForUpdate()->findOrFail($profile->getKey());

            if (! self::canDecide($row, $action)) {
                throw new SellerException('already_decided', ['status' => $row->statusLabel()]);
            }

            // Nobody decides on their own business.
            if ((string) $row->business?->owner_id === $adminId) {
                throw new SellerException('own_business');
            }

            if ($action === 'approve') {
                if (($missing = self::missing($row)) !== []) {
                    throw new SellerException('missing', ['list' => implode(', ', $missing)]);
                }
                foreach (SellerSettings::licencesFor((string) $row->seller_kind) as $type) {
                    if (! Licences::query($row->business)->where('licence_type', $type)->valid()->exists()) {
                        throw new SellerException('licence_unchecked', ['type' => __('seller_licences.options.licence_type.'.$type)]);
                    }
                }
            }

            $to = self::TO[$action];
            if ($action === 'restore' && ($row->approved_at === null || $row->is_recheck)) {
                $to = SellerProfile::SUBMITTED;
            }

            self::move($row, $to, $action, $reason, 'admin', $adminId, array_filter([
                'decision_reason' => $reason,
                'decided_at' => now(),
                'decided_by' => $adminId,
                'approved_at' => $action === 'approve' ? now() : null,
            ], fn ($v) => $v !== null) + ($action === 'approve' ? ['is_recheck' => false] : []));

            Audit::record('admin.seller.'.$action, $row,
                summary: __('sellers.audit.'.$action, ['number' => $row->application_no, 'business' => $row->business?->name], 'bn'),
                meta: ['reason' => $reason], business: $row->business ?? false);

            return $row;
        });

        SellerNotices::decided($profile, $action, $reason);

        return $profile;
    }

    /**
     * Other applications with the same NID number (its hash), for the
     * admin: another business of the same owner is normal, another owner's
     * is not.
     *
     * @return \Illuminate\Support\Collection<int, SellerProfile>
     */
    public static function sameNid(SellerProfile $profile): \Illuminate\Support\Collection
    {
        if ($profile->nid_hash === null) {
            return collect();
        }

        return SellerProfile::query()->with('business')->where('nid_hash', $profile->nid_hash)->whereKeyNot($profile->getKey())->get();
    }

    /** Other sellers that sent the very same file. @return list<string> paper kinds */
    public static function reusedPapers(SellerProfile $profile): array
    {
        return $profile->papers()->get()->filter(fn (SellerPaper $p) => $p->sha256 !== null
            && SellerPaper::query()->where('sha256', $p->sha256)->where('seller_profile_id', '!=', $profile->getKey())->exists())
            ->pluck('kind')->values()->all();
    }

    private static function hasLicence(SellerProfile $profile, string $type): bool
    {
        return SellerLicence::query()->withoutGlobalScope('business')->where('business_id', $profile->business_id)
            ->where('licence_type', $type)->whereIn('status', [SellerLicence::SUBMITTED, SellerLicence::APPROVED])
            ->whereDate('expires_on', '>=', Carbon::now('Asia/Dhaka')->toDateString())->exists();
    }

    private static function move(SellerProfile $profile, string $to, string $action, ?string $reason, string $actorType, ?string $actorId, array $fill = []): void
    {
        $from = $profile->status;
        $profile->forceFill($fill + ['status' => $to])->save();
        DecisionLog::add($profile, $action, $from, $to, $reason, $actorType, $actorId);
    }

    /**
     * Next SL-<YY>-<SEQ> from one platform sequence. Call inside the
     * transaction that saves the row (as SmsOrders::nextNumber): an advisory
     * lock on PostgreSQL, and the unique index as the last guard.
     */
    private static function nextNumber(): string
    {
        $stem = SellerSettings::get('number_prefix').'-'.Carbon::now('Asia/Dhaka')->format('y').'-';

        if (DB::getDriverName() === 'pgsql') {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('seller_profiles.number'))");
        }

        $max = 0;
        foreach (DB::table('seller_profiles')->where('application_no', 'like', $stem.'%')->pluck('application_no') as $number) {
            $max = max($max, (int) substr((string) $number, strlen($stem)));
        }

        return $stem.str_pad((string) ($max + 1), (int) SellerSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }
}
