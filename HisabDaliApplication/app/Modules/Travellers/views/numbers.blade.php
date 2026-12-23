{{-- M44.02 Whole numbers of one traveller; the controller wrote this look in the change log. Needs $traveller. Added by hand (batch 27). --}}
@php use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<x-layouts.panel :title="__('travellers.numbers.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.travellers.show', $traveller) }}" class="btn-link !px-0">← {{ $traveller->displayName() }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('travellers.numbers.title') }}: {{ $traveller->name }}</h1>
    <p class="mb-4 mt-1 max-w-2xl text-sm text-gray-600">{{ __('travellers.numbers.help') }}</p>
    <dl class="card grid max-w-2xl gap-4 sm:grid-cols-2">
        @foreach (['passport', 'visa', 'hajj_prereg', 'hajj_tracking'] as $field)<div><dt class="text-sm text-gray-600">{{ __('travellers.fields.'.$field) }}</dt><dd class="select-all font-mono text-lg">{{ $traveller->{$field} ?? '—' }}</dd></div>@endforeach
        <div><dt class="text-sm text-gray-600">{{ __('travellers.fields.birth_on') }}</dt><dd>{{ $traveller->birth_on ? Display::date(CarbonImmutable::parse($traveller->birth_on)) : '—' }}</dd></div>
        @foreach (['mobile', 'emergency_mobile'] as $field)<div><dt class="text-sm text-gray-600">{{ __('travellers.fields.'.$field) }}@if ($field === 'emergency_mobile' && $traveller->emergency_name) ({{ $traveller->emergency_name }})@endif</dt><dd>@if ($traveller->{$field})<a href="tel:{{ $traveller->{$field} }}" class="underline">{{ $traveller->{$field} }}</a>@else—@endif</dd></div>@endforeach
        @if ($traveller->health_note)<div class="sm:col-span-2"><dt class="text-sm text-gray-600">{{ __('travellers.sections.health') }} ({{ __('travellers.numbers.agreed', ['date' => Display::date($traveller->health_agreed_at)]) }})</dt><dd>{{ $traveller->health_note }}</dd></div>@endif
    </dl>
</x-layouts.panel>
