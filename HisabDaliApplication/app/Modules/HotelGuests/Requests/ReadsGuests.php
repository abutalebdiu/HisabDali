<?php

namespace App\Modules\HotelGuests\Requests;

use App\Modules\HotelGuests\Models\HotelGuest;
use App\Modules\HotelGuests\Support\PaperGate;
use App\Modules\HotelGuests\Support\TypedForm;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use App\Support\OldInput;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\ValidationException;

/** M69.03 The fields of one guest, for the check-in and for the guest book. A number or picture of a paper is refused here, whether the gate is open or not: a paper has its own page. Added by hand (batch 41). */
trait ReadsGuests
{
    /** @return array<string, list<mixed>> */
    protected static function guestRules(string $at = ''): array
    {
        $words = fn (int $max) => ['nullable', ...FieldRules::shortText($max), self::noNumber()];

        return [
            $at.'name' => ['nullable', ...FieldRules::shortText(100), self::noNumber()],
            $at.'room_id' => ['nullable', 'uuid'],
            $at.'age_group' => ['nullable', ...FieldRules::oneOf(HotelGuest::AGES)],
            $at.'from' => $words(120), $at.'to' => $words(120), $at.'relation' => $words(40), $at.'country' => $words(60),
            $at.'why' => ['nullable', ...FieldRules::oneOf(HotelGuest::WHY)],
            $at.'nationality' => ['nullable', ...FieldRules::oneOf(['bd', 'other'])],
            $at.'seen_kind' => ['nullable', ...FieldRules::oneOf(HotelGuest::PAPERS)],
            $at.'seen_same' => ['nullable', 'boolean'], $at.'signed' => ['nullable', 'boolean'],
        ] + array_fill_keys(array_map(fn (string $k) => $at.$k, TypedForm::SECRET), ['prohibited']);
    }

    /** Seven digits in a row, in any script and also with dots, strokes or spaces between them, are a mobile or the number of a paper, never a name or a place. */
    private static function noNumber(): string
    {
        return 'not_regex:/(?:\p{Nd}[\s\-.\/_:]*){7,}/u';
    }

    /** @return list<string> */
    protected static function guestTexts(string $at = ''): array
    {
        return array_map(fn (string $k) => $at.$k, ['name', 'from', 'to', 'relation', 'country']);
    }

    /** @return array<string, string> */
    protected static function guestMessages(string $at = ''): array
    {
        $out = [];

        foreach (['name', 'from', 'to', 'relation', 'country'] as $k) {
            $out[$at.$k.'.not_regex'] = (string) __('hotel_guests.errors.number_in_words');
        }

        foreach (TypedForm::SECRET as $k) {
            $out[$at.$k.'.prohibited'] = $k === 'mobile' ? (string) __('hotel_guests.errors.number_in_words') : self::noPaperHere();
        }

        return $out;
    }

    /** Shut: why; open: where a paper is written. */
    private static function noPaperHere(): string
    {
        $business = CurrentBusiness::get();

        return (string) __($business !== null && PaperGate::open($business) ? 'hotel_papers.errors.own_page' : 'hotel_papers.closed');
    }

    /** @return array<string, string> */
    protected static function guestNames(string $at = ''): array
    {
        $out = [];

        foreach ((array) __('hotel_guests.fields') as $k => $said) {
            $out[$at.$k] = $said;
        }

        return $out;
    }

    /** Bangla or English digits. */
    protected static function digits(mixed $value): mixed
    {
        return is_string($value) ? trim((string) BanglaInput::digits($value)) : $value;
    }

    /** What was typed goes back encrypted (TypedForm), and a refused number is shown at the top. */
    protected function failedValidation(Validator $validator): void
    {
        OldInput::tidy(new ValidationException($validator), $this);
        $errors = $validator->errors();
        $said = self::noPaperHere();
        collect($errors->getMessages())->flatten()->contains($said) && $errors->add('form', $said);

        throw new ValidationException($validator, TypedForm::keep(redirect()->to($this->getRedirectUrl()), $this)->withErrors($errors));
    }
}
