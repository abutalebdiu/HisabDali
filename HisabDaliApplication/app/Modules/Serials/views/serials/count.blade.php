{{-- M63.01 The stock beside the numbers, what does not match first. Needs $rows (StockCount::of), $formats. Written by hand (batch 38). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('serials.count_title')">
    <a href="{{ route('panel.serials.index') }}" class="btn-link !px-0">← {{ __('serials.title') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('serials.count_title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('serials.count_help') }}</p>
    @if ($rows === [])
        <p class="card text-gray-600">{{ __('serials.no_goods') }}</p>
    @else
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.serials.count', ['export' => $f])])
        <ul class="grid gap-3 lg:grid-cols-2">
            @foreach ($rows as $id => $row)
                <li @class(['card text-sm', 'border-amber-300 bg-amber-50' => $row['missing'] + $row['over'] > 0])>
                    <a href="{{ route('panel.serials.index', ['item' => $id]) }}" class="font-semibold hover:underline">{{ $row['name'] }}</a>
                    <p>{{ __('serials.count_line', ['stock' => Display::number($row['stock']), 'numbers' => Display::number($row['numbers'])]) }}@if ($row['waits'] > 0) · {{ __('serials.count_waits', ['n' => Display::number($row['waits'])]) }}@endif</p>
                    @if ($row['missing'] > 0)<p class="text-amber-900">{{ __('phone_goods.numbers_open', ['n' => Display::number($row['missing'])]) }} @allowed('commerce.phone_shop.serial.manage')<a href="{{ route('panel.serials.opening', $id) }}" class="btn-link !px-0">{{ __('serials.write') }}</a>@endallowed</p>
                    @elseif ($row['over'] > 0)<p class="text-amber-900">{{ __('serials.count_over', ['n' => Display::number($row['over'])]) }}</p>
                    @else<p class="text-emerald-700">{{ __('serials.count_ok') }}</p>@endif
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
