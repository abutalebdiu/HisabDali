{{-- M46.04 Rates of papers after the last purchase: old and new, taken over with one press. Needs $rows. Added by hand (batch 29). --}}
@php use App\Modules\PressRates\Support\PressWords; use App\Support\Display; use Illuminate\Support\Carbon; @endphp
<x-layouts.panel :title="__('press_stock.nav.prices')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('press_stock.prices.title') }}</h1>
    @include('press_stock::partials.nav', ['at' => 'prices'])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('press_stock.prices.help') }}</p>
    @error('papers')<p class="error mb-3">{{ $message }}</p>@enderror
    @if ($rows === [])<p class="card max-w-3xl text-gray-600">{{ __('press_stock.prices.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.press_stock.prices.take') }}" class="max-w-3xl">@csrf
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($rows as $r)
                    @php $id = (string) $r['paper']->getKey(); $basis = __('press_rates.per.'.$r['paper']->price_per); @endphp
                    <li><label class="flex items-start gap-3 px-4 py-3"><input type="checkbox" name="papers[]" value="{{ $id }}" checked class="mt-1 h-5 w-5 rounded text-emerald-600"><input type="hidden" name="new[{{ $id }}]" value="{{ $r['new'] }}">
                        <span class="min-w-0"><span class="block font-medium">{{ $r['paper']->label() }}</span><span class="block text-sm text-gray-600">{{ __('press_stock.prices.old') }}: {{ PressWords::rate($r['old'], $basis) ?? __('press_rates.not_written') }}</span><span class="block text-sm font-medium">{{ __('press_stock.prices.new') }}: {{ PressWords::rate($r['new'], $basis) }}</span><span class="block text-xs text-gray-600">{{ __('press_stock.prices.day', ['date' => Display::date(Carbon::parse($r['day']))]) }}</span></span></label></li>
                @endforeach
            </ul>
            <button type="submit" class="btn-primary mt-4 !py-3 text-base">{{ __('press_stock.prices.take') }}</button>
        </form>
    @endif
</x-layouts.panel>
