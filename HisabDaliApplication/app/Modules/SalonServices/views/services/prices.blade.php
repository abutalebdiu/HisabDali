{{-- M42.01 Prices of all services in use on one page. Needs $groups. Added by hand (batch 26). --}}
<x-layouts.panel :title="__('salon_services.prices.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_services.prices.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('salon_services.prices.intro') }}</p>
    @include('salon_services::partials.nav', ['at' => 'prices'])
    @if ($groups->isEmpty())
        <p class="card text-gray-600">{{ __('salon_services.none') }} <a href="{{ route('panel.salon_services.samples') }}" class="underline">{{ __('salon_services.samples.title') }}</a></p>
    @else
        <form method="POST" action="{{ route('panel.salon_services.prices.save') }}" class="max-w-3xl" novalidate>
            @csrf @method('PUT')
            @foreach ($groups as $kind => $services)
                <section class="card mb-3 !p-4"><h2 class="mb-2 font-semibold">{{ __('salon_services.kinds.'.$kind) }}</h2>
                    @foreach ($services as $service)
                        @php $id = (string) $service->getKey(); @endphp
                        <div class="flex items-center justify-between gap-3 border-t border-gray-100 py-2">
                            <label for="price-{{ $id }}" class="min-w-0 text-sm">{{ $service->label() }}@if ($service->price_from) <span class="block text-xs text-gray-600">{{ __('salon_services.fields.price_from') }}</span>@endif</label>
                            <div class="w-32 shrink-0"><input type="text" inputmode="decimal" autocomplete="off" id="price-{{ $id }}" name="prices[{{ $id }}]" value="{{ old('prices.'.$id, $service->price_paisa === null ? '' : \App\Support\Display::number(\App\Modules\Ledger\Support\Money::toTaka($service->price_paisa))) }}" @class(['input text-right tabular-nums', 'input-error' => $errors->has('prices.'.$id)])>
                                @error('prices.'.$id)<p class="error">{{ $message }}</p>@enderror</div>
                        </div>
                    @endforeach
                </section>
            @endforeach
            <button type="submit" class="btn-primary">{{ __('salon_services.prices.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
