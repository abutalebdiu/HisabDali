<?php

namespace App\Modules\Villages\Requests;

use App\Http\Requests\FormRequest;
use App\Models\Village;
use App\Modules\Villages\Models\VillageProposal;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * The admin's decision on a proposal (PG-D07, M03.07 §3 Admin steps 2–4).
 * Added by hand. Which decision is read from the route name:
 *
 *  - approve: the names and kind may be corrected; the name must still be
 *    free among active villages of the union (BR-M03-02), else merge;
 *  - merge:   an active village of the same upazila;
 *  - reject:  a reason of hisabdali.villages.note_min to note_max characters.
 *
 * Only a pending proposal can be decided (SRS M03.07 §6).
 */
class ReviewProposalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function action(): string
    {
        return (string) str($this->route()?->getName())->afterLast('.');
    }

    public function proposal(): VillageProposal
    {
        return $this->route('villageProposal');
    }

    /** The village picked for a merge, when it is active and in the same upazila; else null. */
    public function target(): ?Village
    {
        $id = $this->input('target_village_id');

        if (! is_string($id) || ! preg_match('/^[0-9a-f-]{36}$/i', $id)) {
            return null;
        }

        $upazilaId = $this->proposal()->union?->upazila_id;

        return Village::query()->active()->whereHas('union', fn ($q) => $q->where('upazila_id', $upazilaId))->find($id);
    }

    protected function textFields(): array
    {
        return ['name_bn', 'name_en', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($this->action() === 'approve' && is_string($this->input('name_bn'))) {
            $this->merge(['name_bn' => strtr($this->input('name_bn'), ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'])]);
        }
    }

    public function rules(): array
    {
        return match ($this->action()) {
            'approve' => [
                'type' => ['required', ...FieldRules::oneOf(Village::TYPES)],
                'name_bn' => ['required', ...FieldRules::shortText(100), 'regex:/\p{Bengali}/u'],
                'name_en' => ['nullable', ...FieldRules::shortText(100), "regex:/^[\\p{Latin}0-9 .,'()\\-]+$/u"],
            ],
            'merge' => [
                'target_village_id' => ['required', 'uuid'],
            ],
            default => [
                'note' => ['required', 'string', 'min:'.config('hisabdali.villages.note_min'), 'max:'.config('hisabdali.villages.note_max')],
            ],
        };
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $proposal = $this->proposal();

                if (! $proposal->isPending()) {
                    $validator->errors()->add('status', __('villages.msg.invalid_transition'));

                    return;
                }

                if ($this->action() === 'approve' && filled($this->input('name_bn'))) {
                    $type = (string) $this->input('type');
                    $union = $proposal->union;

                    if ($union === null || ! $union->isActive()) {
                        $validator->errors()->add('name_bn', __('villages.msg.union_pick'));
                    } elseif (isset(Village::PARENT_TYPES[$type]) && ! in_array($union->type, Village::PARENT_TYPES[$type], true)) {
                        $validator->errors()->add('type', __('villages.msg.type_parent', ['type' => __('villages.options.type.'.$type)]));
                    } elseif (Village::sameNameExists((string) $this->input('name_bn'), $union->id, $type)) {
                        $validator->errors()->add('name_bn', __('villages.msg.exists_merge'));
                    }
                }

                if ($this->action() === 'merge' && ! $validator->errors()->has('target_village_id') && $this->target() === null) {
                    $validator->errors()->add('target_village_id', __('villages.msg.target_invalid'));
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'name_bn.regex' => __('locations.msg.name_not_bangla'),
            'name_en.regex' => __('locations.msg.name_en_latin'),
        ];
    }

    public function attributes(): array
    {
        return [
            'type' => __('villages.fields.type'),
            'name_bn' => __('villages.fields.name_bn'),
            'name_en' => __('villages.fields.name_en'),
            'target_village_id' => __('villages.target_village_id'),
            'note' => __('villages.note'),
        ];
    }
}
