{{-- M21.03 The seller's products in front (/panel/featured). Added by hand (batch 18). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('featured.panel.title')">
    <div class="mb-1 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold">{{ __('featured.panel.title') }}</h1>
        @if ($offered !== [])
            @allowed('commerce.seller.featured.create')
            <a href="{{ route('panel.featured.create') }}" class="btn-primary">+ {{ __('featured.panel.new') }}</a>
            @endallowed
        @endif
    </div>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('featured.panel.intro') }}</p>

    @if ($offered === [])
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('featured.panel.off') }}</p>
    @else
        <ul class="mb-4 grid gap-2 sm:grid-cols-3">
            @foreach ($offered as $place => $paisa)
                <li class="card !p-3 text-sm"><span class="font-medium">{{ __('featured.places.'.$place) }}</span><span class="block text-gray-600">{{ __('featured.panel.a_day', ['amount' => Money::show($paisa)]) }}</span></li>
            @endforeach
        </ul>
    @endif

    @if ($rows->isEmpty())
        <p class="card text-gray-600">{{ __('featured.panel.empty') }}</p>
    @else
        <p class="mb-2 text-sm font-medium text-gray-700">{{ __('featured.panel.sum', ['views' => Display::number($all['views']), 'presses' => Display::number($all['presses'])]) }}</p>
        <ul class="space-y-2">
            @foreach ($rows as $row)
                <li class="card !p-3 flex flex-wrap items-center gap-3">
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('panel.featured.show', $row) }}" class="font-medium text-gray-900 hover:underline">{{ $row->listing?->title() }}</a>
                        <p class="text-xs text-gray-500">{{ $row->placeLabel() }} · {{ Display::date($row->from_on) }} – {{ Display::date($row->to_on) }}</p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1 text-right text-xs text-gray-600">
                        @include('featured::partials.stage', ['row' => $row])
                        <span>{{ __('featured.panel.counted', ['views' => Display::number($sums[$row->id]['views'] ?? 0), 'presses' => Display::number($sums[$row->id]['presses'] ?? 0)]) }}</span>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
