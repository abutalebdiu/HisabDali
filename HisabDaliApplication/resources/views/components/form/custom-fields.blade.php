{{-- Forwards to the type-field builder, so forms can write
     <x-form.custom-fields :definitions="..." :values="..." />.
     M31.07 (batch 8): the web draws the form schema with <x-forms::fields>
     (same input names); setting forms.web_renderer = "legacy" goes back to
     the M31.06 component. --}}
@props(['definitions' => [], 'values' => [], 'name' => 'attributes'])
@if (\App\Modules\Forms\Support\FormSettings::get('web_renderer') === 'legacy')
<x-entity_types::custom-fields :definitions="$definitions" :values="$values" :name="$name" />
@else
<x-forms::fields :definitions="$definitions" :values="$values" :name="$name" />
@endif
