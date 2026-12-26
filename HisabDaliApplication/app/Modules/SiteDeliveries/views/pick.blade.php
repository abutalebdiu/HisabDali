{{-- M64.03 Goods of which sale go? Needs $sales; $why. Written by hand (batch 38). --}}
<x-layouts.panel :title="__('site_deliveries.buttons.send')">
    <a href="{{ route('panel.site_deliveries.index') }}" class="btn-link !px-0">← {{ __('site_deliveries.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('site_deliveries.pick.title') }}</h1>
    @if ($why ?? null)<p class="card mb-3 max-w-2xl text-sm text-amber-900">{{ $why }}</p>@endif
    @if ($sales === [])
        <p class="card mt-3 max-w-2xl text-gray-600">{{ __('site_deliveries.pick.none') }}</p>@allowed('commerce.hardware.site.view')<p class="mt-3"><a href="{{ route('panel.site_credits.index') }}" class="btn-primary">{{ __('site_credits.title') }}</a></p>@endallowed
    @else
        <p class="mb-3 text-sm text-gray-600">{{ __('site_deliveries.pick.help') }}</p>
        <form method="GET" action="{{ route('panel.site_deliveries.create') }}" class="card max-w-2xl space-y-4"><x-form.select name="sale" :label="__('site_deliveries.fields.sale')" :options="$sales" required /><button type="submit" class="btn-primary">{{ __('site_deliveries.pick.go') }}</button></form>
    @endif
</x-layouts.panel>
