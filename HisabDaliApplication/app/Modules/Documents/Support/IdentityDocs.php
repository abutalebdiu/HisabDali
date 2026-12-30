<?php

namespace App\Modules\Documents\Support;

use App\Models\Business;
use App\Models\Document;
use App\Modules\Drivers\Models\Driver;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\HotelGuests\Models\HotelGuest;
use App\Modules\HotelGuests\Support\PaperGate;
use App\Modules\Parties\Models\Party;
use App\Modules\Tenants\Models\RentTenancy;
use App\Support\BanglaInput;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * M34 Copies of identity papers (NID, passport, birth certificate, visa)
 * among the common papers. Pictures are never read: a paper counts as one by
 * its type, or by a word in its title, note, file name or the name of its
 * type (Document keeps the answer in the column "identity").
 *
 *  - Whom it shows is only for the owner and who has KEY; nobody else finds
 *    it in a list, on the page of a person, in a reminder or on a phone.
 *    Papers of an employee also open with the key for a whole NID.
 *  - Papers of guests, patients and pupils are not taken here: they wait for
 *    a lawyer's opinion (HotelGuests\PaperGate, ChamberPatients\PatientGate)
 *    or have no place at all. Tenants and drivers have pages of their own,
 *    where the picture is encrypted.
 *  - Travellers and the own papers of a person (DocumentStore::SEALED) keep
 *    the rules they have.
 *
 * Added by hand (batch 51).
 */
final class IdentityDocs
{
    public const KEY = 'core.document.identity.view';

    public const KINDS = ['passport', 'visa'];

    /** Kinds of record with a rule of their own. */
    private const OWN_RULE = DocumentStore::SEALED;

    /** Words that stand anywhere in a text, compared without spaces, dots, dashes and with one form of য়, ড়, ঢ়. */
    private const WORDS = ['জাতীয়পরিচয়পত্র', 'ভোটারআইডি', 'এনআইডি', 'এনআইডী', 'পাসপোর্ট', 'জন্মনিবন্ধন', 'জন্মসনদ', 'ভিসারকপি', 'passport', 'birthcertificate', 'birthregistration'];

    /** Short words that must stand alone: "nid_front.jpg" is one, "Unidentified" is not, nor "International Ideal Traders". */
    private const ALONE = '/(?<![\p{L}\p{M}])(?:nid|visa|ভিসা|(?:national|voter)[\s._\-]*id(?:entity)?)(?![\p{L}\p{M}])/iu';

    /** A photo in the size of a passport is no passport; a bank card called Visa is no visa. */
    private const NOT = '/(?:পাসপোর্ট|passport)[\s_\-]*(?:সাইজ|size)|(?:visa|ভিসা)[\s_\-]*(?:debit|credit|ডেবিট|ক্রেডিট|card|কার্ড)/iu';

    /** Whom a business of these modules serves, and the words for them in a text. Module => word of the refusal */
    private const HOUSES = ['M69' => 'guest', 'M76' => 'patient', 'M77' => 'patient', 'M73' => 'pupil', 'M74' => 'pupil', 'M75' => 'pupil'];

    private const SERVED = [
        'guest' => '/অতিথি|গেস্ট|guest/iu',
        'patient' => '/রোগী|রোগি|পেশেন্ট|patient/iu',
        'pupil' => '/ছাত্র|ছাত্রী|শিক্ষার্থী|অভিভাবক|student|pupil|guardian/iu',
    ];

    public static function speaks(?string ...$texts): bool
    {
        foreach ($texts as $text) {
            if (blank($text)) {
                continue;
            }

            $text = (string) preg_replace(self::NOT, ' ', self::plain((string) $text));

            if (preg_match(self::ALONE, $text) === 1 || \Illuminate\Support\Str::contains((string) preg_replace('/[\s._\-]+/u', '', $text), array_map(self::plain(...), self::WORDS))) {
                return true;
            }
        }

        return false;
    }

    /** Is this paper one, by type and words? */
    public static function is(Document $d): bool
    {
        return self::told((string) $d->kind, [$d->title, $d->notes, pathinfo((string) $d->original_name, PATHINFO_FILENAME)]);
    }

    /** @param  list<string|null>  $texts */
    public static function told(string $kind, array $texts): bool
    {
        if (in_array($kind, self::KINDS, true)) {
            return true;
        }
        $type = $kind === Document::PHOTO ? null : DocumentTypes::find($kind);

        return self::speaks($type?->name_bn, $type?->name_en, ...$texts);
    }

    /** Leaves them out of a list for who may not see them. @param Builder<Document> $documents @param Closure(string): bool $holds @return Builder<Document> */
    public static function limit(Builder $documents, Closure $holds): Builder
    {
        return $holds(self::KEY) ? $documents : $documents->where(fn (Builder $q) => $q->where('documents.identity', false)
            ->orWhereIn('documents.documentable_type', [...self::OWN_RULE, ...($holds('hr.employee.nid') ? ['employee'] : [])]));
    }

    /** The same for one paper. @param Closure(string): bool $holds */
    public static function mayOpen(Document $d, Closure $holds): bool
    {
        return ! $d->identity || in_array($d->documentable_type, self::OWN_RULE, true) || $holds(self::KEY) || ($d->documentable_type === 'employee' && $holds('hr.employee.nid'));
    }

    /**
     * Why an identity paper is not taken for this record: a key of
     * documents.identity.refuse, or null when it may stand here.
     *
     * @param  list<string|null>  $texts
     */
    public static function refusal(Model $owner, Business $business, array $texts): ?string
    {
        if (in_array(Document::ownerTypeOf($owner), [...self::OWN_RULE, 'employee', 'staff'], true)) {
            return null;
        }

        $on = array_flip($business->enabledModules());
        $houses = array_intersect_key(self::HOUSES, $on);
        $texts = implode(' ', array_filter($texts));

        foreach (array_unique($houses) as $who) {
            if (preg_match(self::SERVED[$who], $texts) === 1 || ($owner instanceof Party && self::serves($owner, $who))) {
                return $who === 'guest' && PaperGate::pictures($business) ? 'guest_page' : $who;
            }
        }

        return match (true) {
            ! $owner instanceof Party => null,
            isset($on['M55']) && RentTenancy::query()->withoutGlobalScope('business')->where('party_id', $owner->getKey())->exists() => 'tenant',
            isset($on['M37']) && Driver::query()->withoutGlobalScope('business')->where('party_id', $owner->getKey())->exists() => 'driver',
            default => null,
        };
    }

    /** Is this party somebody the house serves? Patients never become a party, so every customer of a chamber may be one. */
    private static function serves(Party $party, string $who): bool
    {
        $id = $party->getKey();
        $roles = $party->roleKeys();

        return match ($who) {
            'guest' => in_array('customer', $roles, true) || HotelGuest::query()->withoutGlobalScope('business')->where('party_id', $id)->exists(),
            'patient' => in_array('customer', $roles, true),
            default => in_array('guardian', $roles, true) || EduStudent::query()->withoutGlobalScope('business')->where('party_id', $id)->exists(),
        };
    }

    /** One form for letters that can be typed in two ways, small letters, English digits. */
    private static function plain(string $text): string
    {
        return mb_strtolower(strtr((string) BanglaInput::digits($text), ["\u{09DF}" => "\u{09AF}\u{09BC}", "\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}", "\u{200C}" => '', "\u{200D}" => '']));
    }
}
