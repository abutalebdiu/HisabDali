{{-- M33.05 What it would do, before it is written. Needs $book, $data, $plan (Disposals::plan), $fields, $party. Added by hand (batch 25). --}}
@php use App\Support\Display; use Carbon\CarbonImmutable; $sold = $data['kind'] === 'sold'; @endphp
<x-layouts.panel :title="__('depreciation.check.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('depreciation.check.title') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $book->asset->label() }}: {{ __('depreciation.kinds.'.$data['kind']) }}, {{ Display::date(CarbonImmutable::parse($data['gone_on'])) }}</p>
    <div class="max-w-2xl space-y-4">
        <section class="card">@include('depreciation::disposals._facts', ['gain' => $plan['gain'], 'facts' => array_filter(['cost' => $plan['cost'], 'last' => $plan['last'], 'lost' => $plan['lost']]) + ['left' => $plan['left']] + ($sold ? ['price' => $data['price_paisa']] + array_filter(['received' => $data['received_paisa'], 'due' => $plan['due']]) : [])])
            @if ($plan['due'] > 0 && $party)<p class="mt-2 text-sm">{{ __('depreciation.sell.due_from', ['name' => $party->name]) }}</p>@endif
            <p class="mt-2 text-xs text-gray-500">{{ __('depreciation.sell.state') }}</p></section>
        <form method="POST" action="{{ route('panel.depreciation.disposals.store', $book) }}" class="flex flex-wrap gap-2">@csrf
            @foreach ($fields as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <input type="hidden" name="confirmed" value="1">
            <button type="submit" class="btn-primary">{{ __('depreciation.check.write') }}</button><a href="{{ route('panel.depreciation.disposals.create', $book) }}" class="btn-secondary">{{ __('depreciation.check.again') }}</a>
        </form>
    </div>
</x-layouts.panel>
