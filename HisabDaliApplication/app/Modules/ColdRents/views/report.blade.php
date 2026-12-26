{{-- M61.03 A season by farmer or by room. Needs $season, $seasons, $by, $rows, $keys, $sums, $formats. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $money = ['open_paisa', 'billed', 'paid', 'owed', 'free']; $say = fn (string $k, int $v) => in_array($k, $money, true) ? Money::show($v) : Display::number($v); $self = fn (array $with) => route('panel.cold_rents.report', array_filter(['season' => $season?->getKey(), 'by' => $by] + $with)); @endphp
<x-layouts.panel :title="__('cold_rents.report')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('cold_rents.report') }}</h1>
    @include('cold_lots::partials.nav', ['at' => 'rents'])
    @include('cold_rents::partials.ways', ['on' => 'report'])
    @if ($season === null)
        <p class="card max-w-2xl text-gray-600">{{ __('cold_rents.no_season') }}</p>
    @else
        <form method="GET" action="{{ route('panel.cold_rents.report') }}" class="mb-3 flex flex-wrap gap-2">
            <select name="season" class="input max-w-52" aria-label="{{ __('cold_seasons.singular') }}">@foreach ($seasons as $id => $name)<option value="{{ $id }}" @selected($season->getKey() === $id)>{{ $name }}</option>@endforeach</select>
            <select name="by" class="input max-w-52" aria-label="{{ __('cold_rents.by.label') }}">@foreach (['farmer', 'room'] as $k)<option value="{{ $k }}" @selected($by === $k)>{{ __('cold_rents.by.'.$k) }}</option>@endforeach</select>
            <button type="submit" class="btn-secondary">{{ __('cold_rents.show') }}</button>
        </form>
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.cold_rents.report', ['season' => $season->getKey(), 'by' => $by, 'export' => $f])])
        @if ($rows === [])<p class="card text-gray-600">{{ __('cold_lots.none') }}</p>@else
            <div class="card overflow-x-auto p-0"><table class="table text-sm">
                <thead><tr>@foreach ($keys as $k)<th @class(['text-right' => ! $loop->first])>{{ __('cold_rents.columns.'.$k) }}</th>@endforeach</tr></thead>
                <tbody>@foreach ($rows as $r)<tr>@foreach ($keys as $k)<td @class(['text-right whitespace-nowrap' => ! $loop->first])>@if ($k === 'name' && \App\Support\Access\Access::allows('agri.rice_mill.storage.view'))<a href="{{ route('panel.cold_lots.farmer', $r['party_id']) }}" class="underline decoration-gray-300">{{ $r['name'] }}</a>@else{{ is_string($r[$k]) ? $r[$k] : $say($k, $r[$k]) }}@endif</td>@endforeach</tr>@endforeach</tbody>
                <tfoot><tr class="font-semibold">@foreach ($keys as $k)<td @class(['text-right whitespace-nowrap' => ! $loop->first])>{{ $loop->first ? __('cold_rents.total') : $say($k, $sums[$k]) }}</td>@endforeach</tr></tfoot>
            </table></div>
            <p class="mt-3 max-w-2xl text-sm text-gray-600">{{ __('cold_rents.help.report_'.$by) }}</p>
        @endif
    @endif
</x-layouts.panel>
