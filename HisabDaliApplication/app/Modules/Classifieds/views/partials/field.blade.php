{{-- M80.01 One field of a category on the form of an ad, or (group "specs") of a model. Needs $field, $value. Added by hand (batch 19). --}}
@php
    $group ??= 'details';
    $name = $group.'['.$field->key.']';
    $label = $field->label().($field->unitLabel() ? ' ('.$field->unitLabel().')' : '').($field->is_required && $group === 'details' ? ' *' : '');
    $options = $field->type === 'yes_no' ? ['1' => __('classifieds.post.yes'), '0' => __('classifieds.post.no')] : array_map(fn ($n) => $n[app()->getLocale() === 'en' ? 'en' : 'bn'], $field->choiceList());
@endphp
@if (in_array($field->type, ['choice', 'yes_no'], true))
    <x-form.select :name="$name" :label="$label" :value="$value" :options="$options" class="h-12" />
@elseif (in_array($field->type, ['number', 'year'], true))
    <x-form.number :name="$name" :label="$label" :value="$value" :decimals="$field->type === 'year' ? 0 : 2" class="h-12" />
@else
    <x-form.text :name="$name" :label="$label" :value="$value" maxlength="120" class="h-12" />
@endif
