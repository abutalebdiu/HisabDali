{{-- Forwards to the EntityTypes module component (M31.06), so forms can write
     <x-form.custom-fields :definitions="..." :values="..." />. --}}
@props(['definitions' => [], 'values' => [], 'name' => 'attributes'])
<x-entity_types::custom-fields :definitions="$definitions" :values="$values" :name="$name" />
