<?php

namespace App\Modules\Agents\Requests;

use App\Modules\Agents\Models\AgentPaper;
use App\Modules\Agents\Support\Agents;
use App\Modules\Agents\Support\AgentSettings;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/** M19.05 Asking to be a delivery agent. A picture or NID number given before may be left out the next time. Added by hand (batch 17). */
class AgentApplyRequest extends AgentDetailsRequest
{
    use ReadsAgentZones;

    protected function numericFields(): array
    {
        return ['nid'];
    }

    protected function textFields(): array
    {
        return [...parent::textFields(), 'name', 'note', 'zones.*.unions'];
    }

    protected function prepareForValidation(): void
    {
        // Dashes and spaces in a typed number are only for reading.
        if (is_string($this->input('nid'))) {
            $this->merge(['nid' => str_replace(['-', '.', ' '], '', $this->input('nid'))]);
        }

        parent::prepareForValidation();
        $this->merge(['agree' => $this->boolean('agree')]);
    }

    public function rules(): array
    {
        $saved = Agents::of($this->user());
        $have = $saved?->papers()->pluck('kind')->all() ?? [];
        $lengths = implode('|', array_map(fn ($n) => '\d{'.(int) $n.'}', (array) AgentSettings::get('nid_lengths')));
        $papers = [];

        foreach (AgentPaper::KINDS as $kind) {
            $papers['papers.'.$kind] = [in_array($kind, $have, true) ? 'nullable' : 'required', 'file', 'image', 'mimes:'.implode(',', (array) AgentSettings::get('photo_mimes')), 'max:'.(int) AgentSettings::get('photo_kb')];
        }

        return [
            'name' => ['required', ...FieldRules::personName()],
            'nid' => [$saved?->nid_last4 !== null ? 'nullable' : 'required', 'string', 'regex:/^(?:'.$lengths.')$/'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'after:1920-01-01', 'before_or_equal:'.Carbon::now('Asia/Dhaka')->subYears((int) AgentSettings::get('min_age'))->toDateString()],
            'note' => ['nullable', ...FieldRules::shortText(500)],
            'agree' => ['accepted'],
        ] + $papers + parent::rules() + $this->zoneRules();
    }

    public function after(): array
    {
        return [...parent::after(), function (Validator $validator): void {
            $this->checkZones($validator);
            [$front, $back] = [$this->file('papers.nid_front'), $this->file('papers.nid_back')];

            // The same picture for both sides is a slip.
            if ($front instanceof UploadedFile && $back instanceof UploadedFile && $front->isValid() && $back->isValid() && hash_file('sha256', $front->getRealPath()) === hash_file('sha256', $back->getRealPath())) {
                $validator->errors()->add('papers.nid_back', __('agents.errors.same_sides'));
            }
        }];
    }

    /** @return array<string, mixed> as Agents::apply() takes it */
    public function details(): array
    {
        return parent::details() + ['name' => $this->validated('name'), 'nid' => $this->validated('nid') ?: null, 'birth_date' => $this->validated('birth_date'), 'note' => $this->validated('note') ?: null];
    }

    /** @return array<string, UploadedFile> */
    public function pictures(): array
    {
        return array_filter((array) ($this->validated('papers') ?? []));
    }

    public function messages(): array
    {
        return [
            'nid.regex' => __('agents.errors.nid', ['lengths' => Display::digits(implode(', ', (array) AgentSettings::get('nid_lengths')))]),
            'birth_date.before_or_equal' => __('agents.errors.too_young', ['age' => Display::number((int) AgentSettings::get('min_age'))]),
            'agree.accepted' => __('agents.errors.agree'),
        ];
    }

    public function attributes(): array
    {
        return parent::attributes() + $this->zoneNames() + collect(AgentPaper::KINDS)->mapWithKeys(fn ($k) => ['papers.'.$k => __('agents.papers.'.$k)])->all();
    }
}
