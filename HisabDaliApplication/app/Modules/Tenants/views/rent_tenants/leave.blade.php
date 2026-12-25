{{-- M55.01 A tenant leaves. Needs $tenancy, $today, $days, $may. Added by hand (batch 33). --}}
@php use App\Support\Display; $title = __('rent_tenants.leave.title', ['name' => $tenancy->party?->name]); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.rent_tenants.show', $tenancy) }}" class="btn-link !px-0">← {{ $tenancy->party?->name }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1><p class="mb-3 max-w-2xl text-sm text-gray-600">{{ $tenancy->unit->fullLabel() }}, {{ __('rent_tenants.from', ['date' => Display::date($tenancy->from_on)]) }}</p>
    @error('form')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.rent_tenants.leave.store', $tenancy) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        <x-form.date name="day" :label="__('rent_tenants.fields.day')" :value="$today" :help="__('rent_tenants.leave.day')" required />
        <x-form.text name="words" :label="__('rent_tenants.fields.words')" maxlength="200" />
        <ul class="list-disc space-y-1 rounded-lg bg-gray-50 py-2 pl-7 pr-3 text-sm text-gray-700"><li>{{ __('rent_tenants.leave.empty') }}</li><li>{{ __('rent_tenants.leave.advance') }}@if ($may['advance']) <a href="{{ route('panel.rent_advances.settle', $tenancy) }}" class="underline">{{ __('rent_advances.settle.look') }}</a>@endif</li>@if ($may['papers'])<li>{{ __('rent_tenants.leave.papers', ['n' => Display::number($days)]) }}</li>@endif</ul>
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('rent_tenants.leave.button') }}</button><a href="{{ route('panel.rent_tenants.show', $tenancy) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
