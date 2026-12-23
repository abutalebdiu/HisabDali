<?php

namespace App\Modules\SalonCustomers\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\SalonCustomers\Models\SalonCustomer;
use App\Modules\SalonCustomers\Models\SalonCustomerNote;
use App\Modules\SalonServices\Models\SalonService;
use App\Modules\SalonServices\Models\SalonStaff;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M42.06 The only writer of salon_customers and salon_customer_notes: what
 * is usual for a customer, "take care" (health data, encrypted), the yes to
 * SMS and short notes. The audit log says that something was written, never
 * what about. Added by hand (batch 26).
 */
final class Customers
{
    public static function of(Business $business, string $partyId): ?SalonCustomer
    {
        return SalonCustomer::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $partyId)->first();
    }

    /** What is usual; both may be empty. @throws CustomerException staff, service */
    public static function usual(Business $business, Party $party, ?string $staffId, ?string $serviceId): void
    {
        if ($staffId !== null && ! SalonStaff::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($staffId)->exists()) {
            throw new CustomerException('staff', [], 'usual_staff_id');
        }

        if ($serviceId !== null && ! SalonService::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($serviceId)->exists()) {
            throw new CustomerException('service', [], 'usual_service_id');
        }

        self::write($business, $party, fn () => ['usual_staff_id' => $staffId, 'usual_service_id' => $serviceId], 'usual');
    }

    /** "Take care": health data, so it needs its own tick that the customer wants it kept. Empty takes it away. @throws CustomerException care_agree */
    public static function care(Business $business, Party $party, ?string $care, bool $wanted, ?string $userId): void
    {
        $care = trim((string) $care);

        if ($care !== '' && ! $wanted) {
            throw new CustomerException('care_agree', [], 'care_wanted');
        }

        self::write($business, $party, fn () => $care === '' ? ['care' => null, 'care_at' => null, 'care_by' => null] : ['care' => $care, 'care_at' => now(), 'care_by' => $userId], $care === '' ? 'care_gone' : 'care');
    }

    /** The customer said yes to SMS. @throws CustomerException agree, no_mobile, opted_out */
    public static function agree(Business $business, Party $party, string $how, ?string $userId): void
    {
        $why = match (true) {
            ! in_array($how, SalonCustomer::HOW, true) => 'agree',
            blank($party->mobile) => 'no_mobile',
            (bool) $party->sms_opt_out => 'opted_out',
            default => null,
        };

        if ($why !== null) {
            throw new CustomerException($why, ['name' => $party->name], 'sms_how');
        }

        self::write($business, $party, fn () => ['sms_agreed_at' => now(), 'sms_how' => $how, 'sms_by' => $userId, 'sms_ended_at' => null], 'sms_yes');
    }

    /** No SMS from the salon any more; receipts and dues go by the party's own choice. */
    public static function endSms(Business $business, Party $party): void
    {
        self::write($business, $party, fn () => ['sms_agreed_at' => null, 'sms_how' => null, 'sms_by' => null, 'sms_ended_at' => now()], 'sms_no');
    }

    /** @throws CustomerException too_many */
    public static function note(Business $business, Party $party, string $kind, string $body, ?string $userId): SalonCustomerNote
    {
        return DB::transaction(function () use ($business, $party, $kind, $body, $userId) {
            Party::query()->withoutGlobalScope('business')->whereKey($party->getKey())->lockForUpdate()->firstOrFail();
            $most = (int) CustomerSettings::get('notes_max');

            if (self::notesOf($business, $party)->count() >= $most) {
                throw new CustomerException('too_many', ['max' => Display::number($most)], 'body');
            }

            $note = (new SalonCustomerNote)->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'kind' => $kind, 'body' => $body, 'day' => CustomerSettings::today(), 'created_by' => $userId]);
            $note->save();
            self::audit($business, $party, 'note');

            return $note;
        });
    }

    public static function dropNote(Business $business, Party $party, SalonCustomerNote $note): void
    {
        $note->delete();
        self::audit($business, $party, 'note_gone');
    }

    /** The customer asks for it: notes, "take care" and what is usual go for good. The yes or no to SMS, visits and bills stay. */
    public static function forgetNotes(Business $business, Party $party): void
    {
        DB::transaction(function () use ($business, $party) {
            self::notesOf($business, $party)->delete();
            self::write($business, $party, fn () => ['usual_staff_id' => null, 'usual_service_id' => null, 'care' => null, 'care_at' => null, 'care_by' => null], 'forgotten');
        });
    }

    /** The owner deletes the account: the notes about people of the closed businesses go. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->select('id');
        DB::table('salon_customer_notes')->whereIn('business_id', $closed)->delete();
        DB::table('salon_customers')->whereIn('business_id', $closed)->delete();
    }

    /** @return Builder<SalonCustomerNote> */
    public static function notesOf(Business $business, Party $party): Builder
    {
        return SalonCustomerNote::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('party_id', $party->getKey());
    }

    /** @param \Closure(): array<string, mixed> $values */
    private static function write(Business $business, Party $party, \Closure $values, string $what): void
    {
        DB::transaction(function () use ($business, $party, $values, $what) {
            // One at a time for a customer, so that two phones make one row.
            Party::query()->withoutGlobalScope('business')->whereKey($party->getKey())->lockForUpdate()->firstOrFail();
            $row = self::of($business, (string) $party->getKey()) ?? (new SalonCustomer)->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey()]);
            $row->forceFill($values())->save();
            self::audit($business, $party, $what);
        });
    }

    private static function audit(Business $business, Party $party, string $what): void
    {
        Audit::record('service.salon.customer.'.$what, $party, summary: __('salon_customers.audit.'.$what, ['name' => $party->name], 'bn'), business: $business);
    }
}
