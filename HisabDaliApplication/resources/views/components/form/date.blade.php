{{--
    Date picker. Sends YYYY-MM-DD, which FieldRules::businessDate() / planDate() check.

    <x-form.date name="sold_on" label="তারিখ" required />
--}}
@props([
    'name',
    'label' => null,
    'value' => null,
    'help' => null,
])

<x-form.text type="date" :name="$name" :label="$label" :value="$value" :help="$help" {{ $attributes }} />
