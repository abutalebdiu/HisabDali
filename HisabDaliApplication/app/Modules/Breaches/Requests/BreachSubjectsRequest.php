<?php

namespace App\Modules\Breaches\Requests;

use App\Modules\Breaches\Models\BreachIncident;
use App\Modules\Breaches\Support\SubjectQueries;
use Illuminate\Validation\Rule;

/**
 * M26.08 List affected subjects (§2 "Affected subjects", workflow step 5):
 * a query helper with its time window, or a CSV of subject_type,subject_id.
 * Added by hand.
 */
class BreachSubjectsRequest extends BreachFormRequest
{
    protected function textFields(): array
    {
        return ['path', 'ips', 'user_id', 'business_ids'];
    }

    public function rules(): array
    {
        $query = $this->input('source') === 'query';

        return [
            'source' => ['required', Rule::in(['query', 'csv'])],
            'query_key' => [$query ? 'required' : 'nullable', Rule::in(SubjectQueries::KEYS)],
            'window_from' => [$query ? 'required' : 'nullable', 'date'],
            'window_to' => [$query ? 'required' : 'nullable', 'date', 'after:window_from'],
            'path' => ['nullable', 'string', 'max:250'],
            'ips' => ['nullable', 'string', 'max:2000'],
            'user_id' => ['nullable', 'uuid'],
            'business_ids' => ['nullable', 'string', 'max:20000'],
            'csv_file' => [$query ? 'nullable' : 'required', 'file', 'mimes:csv,txt', 'max:20480'],
            'data_categories' => ['nullable', 'array'],
            'data_categories.*' => [Rule::in(BreachIncident::CATEGORIES)],
        ];
    }

    /** Helper parameters from the form. */
    public function params(): array
    {
        $list = fn (string $f) => array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $this->input($f, '')) ?: [])));

        return [
            'path' => (string) $this->input('path', ''),
            'ips' => $list('ips'),
            'user_id' => (string) $this->input('user_id', ''),
            'business_ids' => $list('business_ids'),
        ];
    }

    public function attributes(): array
    {
        return collect(['source', 'query_key', 'window_from', 'window_to', 'csv_file', 'data_categories'])
            ->mapWithKeys(fn ($f) => [$f => __('breaches.fields.'.$f)])->all();
    }
}
