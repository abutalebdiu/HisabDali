<?php

namespace App\Modules\Sellers\Support;

use App\Models\Business;
use App\Models\Document;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Sellers\Models\SellerLicence;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M15.02 Licences: the only place that makes or changes seller_licences
 * rows. Added by hand (batch 10).
 *
 *  - save(), renew by a new row (renews_id): the old licence stays valid
 *    to its last day while the new one is checked;
 *  - decide(): the admin's check, with a reason;
 *  - valid(): a checked licence of this type, in date, for these premises
 *    and this scale (what ListingPolicy asks);
 *  - mayBuyWholesale(): for the cart (M17): wholesale pesticide goes only
 *    to a buyer with their own retail licence;
 *  - run(): the daily job: ended licences become "expired", and the owner
 *    is reminded licence_remind_days before the last day.
 *
 * Premises: a licence belongs to one shop (outlet_id), or with no shop to
 * the business's main address. A licence for one shop never covers another.
 */
final class Licences
{
    private const FROM = [
        'approve' => [SellerLicence::SUBMITTED],
        'reject' => [SellerLicence::SUBMITTED],
        'revoke' => [SellerLicence::APPROVED],
    ];

    private const TO = [
        'approve' => SellerLicence::APPROVED,
        'reject' => SellerLicence::REJECTED,
        'revoke' => SellerLicence::REVOKED,
    ];

    public const DECISIONS = ['approve', 'reject', 'revoke'];

    /** Licences of one business, whichever business is open (admin pages, jobs, the public page). */
    public static function query(Business $business): Builder
    {
        return SellerLicence::query()->withoutGlobalScope('business')->where('seller_licences.business_id', $business->getKey());
    }

    /** A checked licence of this type that covers the premises and scale today, or null. */
    public static function valid(Business $business, string $type, ?string $outletId = null, string $scale = 'retail'): ?SellerLicence
    {
        return self::query($business)->where('licence_type', $type)->valid()->forScale($scale)
            ->when($outletId === null, fn ($q) => $q->whereNull('outlet_id'), fn ($q) => $q->where('outlet_id', $outletId))
            ->orderByDesc('expires_on')->first();
    }

    /**
     * May this buyer order wholesale in this licence type? True for types
     * with no rule. A person with no business never may when there is one.
     */
    public static function mayBuyWholesale(?Business $buyer, string $type): bool
    {
        $scale = ((array) SellerSettings::get('wholesale_buyer_scale'))[$type] ?? null;

        if ($scale === null) {
            return true;
        }

        return $buyer !== null && self::query($buyer)->where('licence_type', $type)->valid()->forScale((string) $scale)->exists();
    }

    /**
     * Save a new licence, or change one that is not checked yet.
     *
     * @param  array<string, mixed>  $data  validated form fields
     */
    public static function save(Business $business, ?SellerLicence $licence, array $data, ?UploadedFile $file, ?SellerLicence $renews, ?string $userId): SellerLicence
    {
        return DB::transaction(function () use ($business, $licence, $data, $file, $renews, $userId) {
            $new = $licence === null;

            if ($new) {
                $licence = new SellerLicence;
                $licence->forceFill(['business_id' => $business->getKey(), 'created_by' => $userId, 'renews_id' => $renews?->getKey()]);
            } else {
                $licence = self::query($business)->lockForUpdate()->findOrFail($licence->getKey());
                if (! $licence->isEditable()) {
                    throw new SellerException('licence_locked');
                }
            }

            $from = $new ? null : $licence->status;
            $licence->fill($data);

            if ($file !== null) {
                $old = $licence->document;
                $licence->forceFill(['document_id' => self::keepPaper($business, $licence, $file)->getKey()]);
                if ($old !== null) {
                    DocumentStore::archive($old);
                }
            }

            $licence->forceFill([
                'status' => SellerLicence::SUBMITTED,
                'submitted_at' => now(),
                'decision_reason' => null, 'decided_at' => null, 'decided_by' => null,
            ])->save();

            DecisionLog::add($licence, 'submitted', $from, SellerLicence::SUBMITTED, null, 'user', $userId);
            Audit::record('commerce.seller.licence.'.($new ? 'created' : 'updated'), $licence,
                summary: __('seller_licences.audit.saved', ['licence' => $licence->auditLabel()], 'bn'),
                changes: $new ? [] : Audit::diff($licence, ['submitted_at']), business: $business);

            return $licence;
        });
    }

    /** Remove one that was never accepted; its paper goes to the removed documents of M34. */
    public static function delete(Business $business, SellerLicence $licence): void
    {
        DB::transaction(function () use ($business, $licence) {
            if (! $licence->isEditable()) {
                throw new SellerException('licence_locked');
            }

            if ($licence->document !== null) {
                DocumentStore::archive($licence->document);
            }

            Audit::record('commerce.seller.licence.deleted', $licence,
                summary: __('seller_licences.audit.deleted', ['licence' => $licence->auditLabel()], 'bn'), business: $business);
            $licence->delete();
        });
    }

    public static function canDecide(SellerLicence $licence, string $action): bool
    {
        return in_array($licence->status, self::FROM[$action] ?? [], true);
    }

    public static function decide(SellerLicence $licence, string $action, string $reason, string $adminId): SellerLicence
    {
        $licence = DB::transaction(function () use ($licence, $action, $reason, $adminId) {
            $row = SellerLicence::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($licence->getKey());

            if (! self::canDecide($row, $action)) {
                throw new SellerException('already_decided', ['status' => $row->statusLabel()]);
            }

            $business = Business::query()->findOrFail($row->business_id);

            if ((string) $business->owner_id === $adminId) {
                throw new SellerException('own_business');
            }

            if ($action === 'approve' && $row->daysLeft() < 0) {
                throw new SellerException('licence_over');
            }

            if ($action === 'approve' && ($row->document === null || $row->document->isPurged())) {
                throw new SellerException('licence_no_paper');
            }

            $from = $row->status;
            $row->forceFill(['status' => self::TO[$action], 'decision_reason' => $reason, 'decided_at' => now(), 'decided_by' => $adminId])->save();
            DecisionLog::add($row, $action, $from, $row->status, $reason, 'admin', $adminId);

            Audit::record('admin.seller.licence_'.$action, $row,
                summary: __('seller_licences.audit.'.$action, ['licence' => $row->auditLabel(), 'business' => $business->name], 'bn'),
                changes: ['status' => [$from, $row->status]], meta: ['reason' => $reason], business: $business);

            return $row;
        });

        SellerNotices::licenceDecided($licence, $action, $reason);

        return $licence;
    }

    /** The same licence number in another owner's business: a warning for the admin. */
    public static function usedElsewhere(SellerLicence $licence): bool
    {
        $ownerId = Business::query()->whereKey($licence->business_id)->value('owner_id');

        return SellerLicence::query()->withoutGlobalScope('business')
            ->where('licence_type', $licence->licence_type)
            ->whereRaw('lower("number") = ?', [mb_strtolower((string) $licence->number)])
            ->where('business_id', '!=', $licence->business_id)
            ->whereIn('business_id', Business::query()->where('owner_id', '!=', $ownerId)->select('id'))
            ->exists();
    }

    /**
     * Daily (config sellers.job_time, Asia/Dhaka). Runs again safely: a
     * reminder is sent once per licence, last day and number of days.
     *
     * @return array{expired: int, reminded: int}
     */
    public static function run(?string $today = null): array
    {
        $today = CarbonImmutable::parse($today ?? CarbonImmutable::now('Asia/Dhaka')->toDateString());
        $counts = ['expired' => 0, 'reminded' => 0];

        SellerLicence::query()->withoutGlobalScope('business')->where('status', SellerLicence::APPROVED)
            ->whereDate('expires_on', '<', $today->toDateString())
            ->chunkById(200, function ($licences) use (&$counts) {
                foreach ($licences as $licence) {
                    self::guard($licence, function () use ($licence, &$counts) {
                        DB::transaction(function () use ($licence) {
                            $licence->forceFill(['status' => SellerLicence::EXPIRED])->save();
                            DecisionLog::add($licence, 'expired', SellerLicence::APPROVED, SellerLicence::EXPIRED, null, 'system', null);
                            Audit::record('commerce.seller.licence.expired', $licence,
                                summary: __('seller_licences.audit.expired', ['licence' => $licence->auditLabel()], 'bn'),
                                business: (string) $licence->business_id, actorType: 'system');
                        });
                        $counts['expired']++;

                        if (! self::isRenewed($licence)) {
                            SellerNotices::licenceEnding($licence, 0);
                        }
                    });
                }
            });

        foreach (array_unique(array_map('intval', (array) SellerSettings::get('licence_remind_days'))) as $days) {
            if ($days < 1) {
                continue;
            }

            SellerLicence::query()->withoutGlobalScope('business')->where('status', SellerLicence::APPROVED)
                ->whereDate('expires_on', $today->addDays($days)->toDateString())
                ->chunkById(200, function ($licences) use ($days, &$counts) {
                    foreach ($licences as $licence) {
                        self::guard($licence, function () use ($licence, $days, &$counts) {
                            if (! self::isRenewed($licence)) {
                                SellerNotices::licenceEnding($licence, $days);
                                $counts['reminded']++;
                            }
                        });
                    }
                });
        }

        SellerPapers::purge();

        return $counts;
    }

    /** A new licence that follows this one is waiting or already checked. */
    public static function isRenewed(SellerLicence $licence): bool
    {
        return SellerLicence::query()->withoutGlobalScope('business')->where('renews_id', $licence->getKey())
            ->whereIn('status', [SellerLicence::SUBMITTED, SellerLicence::APPROVED])->exists();
    }

    private static function keepPaper(Business $business, SellerLicence $licence, UploadedFile $file): Document
    {
        $kinds = (array) SellerSettings::get('document_kinds');

        return DocumentStore::store($file, $business, [
            'kind' => $kinds[$licence->licence_type] ?? 'other',
            'title' => mb_substr($licence->typeLabel('bn'), 0, 100),
            'number' => $licence->number,
            'taken_on' => $licence->issued_on->toDateString(),
            'expires_on' => $licence->expires_on->toDateString(),
        ], $business);
    }

    /** One bad row never stops the job. */
    private static function guard(SellerLicence $licence, callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            Log::warning('sellers.licence job failed', ['licence_id' => $licence->getKey(), 'error' => $e->getMessage()]);
        }
    }
}
