{{-- M64.03 Goods of a sale go to the site. Needs $sale, $site, $sites, $lines (Challans::source) and forms(). Written by hand (batch 38). --}}
@php use App\Modules\Stock\Support\Num; use App\Support\Display; $en = app()->getLocale() === 'en'; @endphp
<x-layouts.panel :title="__('site_deliveries.buttons.send')">
    <a href="{{ route('panel.site_deliveries.index') }}" class="btn-link !px-0">← {{ __('site_deliveries.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('site_deliveries.buttons.send') }}@if ($site): {{ $site->name }}@endif</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('site_deliveries.create.of_sale', ['number' => $sale->number, 'party' => $sale->party->name]) }}</p>
    @if ($lines === [])
        <p class="card max-w-2xl text-gray-600">{{ __('site_deliveries.create.nothing_left') }}</p>
    @else
        <form method="POST" action="{{ route('panel.site_deliveries.store') }}" class="max-w-2xl space-y-4" novalidate>
            @csrf
            <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $formKey }}"><input type="hidden" name="sale" value="{{ $sale->id }}">
            <section class="card space-y-3">
                @if ($site === null)<x-form.select name="site_id" :label="__('site_deliveries.fields.site_id')" :options="$sites" required />@endif
                <h2 class="font-semibold">{{ __('site_deliveries.create.goods') }}</h2>
                @error('lines')<p class="error">{{ $message }}</p>@enderror
                @foreach ($lines as $l)<x-form.number :name="'lines['.$l['id'].']'" :label="$l['description'].', '.($en ? $l['unit']?->name_en : $l['unit']?->name_bn)" :value="Num::format($l['left'], 3) + 0" :decimals="3" :help="__('site_deliveries.create.left', ['qty' => Display::quantity(Num::format($l['left'], 3))])" />@endforeach
            </section>
            <section class="card space-y-3"><h2 class="font-semibold">{{ __('site_deliveries.create.vehicle') }}</h2>@include('site_deliveries::partials.vehicle')</section>
            @if ($mayHire)<section class="card space-y-3"><h2 class="font-semibold">{{ __('site_deliveries.create.hire') }}</h2>@include('site_deliveries::partials.hire')</section>@endif
            <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
