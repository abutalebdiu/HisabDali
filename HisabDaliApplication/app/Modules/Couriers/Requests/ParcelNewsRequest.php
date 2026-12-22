<?php

namespace App\Modules\Couriers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Couriers\Models\Parcel;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;

/** M19.04 What the seller heard about a parcel. Added by hand (batch 17). */
class ParcelNewsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        return [
            'state' => ['required', ...FieldRules::oneOf(Parcel::SAID)],
            'words' => ['nullable', ...FieldRules::shortText(300)],
            'happened_at' => ['nullable', ...FieldRules::businessDate()],
        ];
    }

    /** The day typed; today = this moment. */
    public function at(): ?Carbon
    {
        $day = $this->validated('happened_at');

        return blank($day) || $day === Carbon::now('Asia/Dhaka')->toDateString() ? null : Carbon::parse($day, 'Asia/Dhaka')->endOfDay()->utc()->startOfSecond();
    }

    public function attributes(): array
    {
        return (array) __('parcel.fields');
    }
}
