{{-- M59.02 One feeding: what each animal got, and taking it back. Needs $feeding (records.unitRow.asset, creator), $seesMoney, $mayUndo, $least. Added by hand (batch 36). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Support\StockPick; use App\Support\Display; $sum = (int) $feeding->records->sum('cost_paisa'); $day = $feeding->done_on; @endphp
<x-layouts.panel :title="$feeding->name">
    <a href="{{ route('panel.fat_costs.feed.index', ['day' => $day->toDateString()]) }}" class="btn-link !px-0">← {{ __('fat_costs.feed.title_day', ['day' => Display::date($day)]) }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ trim($feeding->name.' '.($feeding->qty === null ? '' : StockPick::amount($feeding->qty, $feeding->unit))) }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([__('fat_costs.feed.animals', ['n' => Display::number($feeding->records->count())]), __('dairy_costs.feed.sources.'.$feeding->source), $feeding->by_weight ? __('fat_costs.feed.by_weight') : null, $seesMoney && $sum ? Money::show($sum) : null, $feeding->creator ? __('dairy_costs.feed.by', ['name' => $feeding->creator->name]) : null])) }}</p>
    <section class="card mb-4 max-w-2xl" aria-labelledby="each"><h2 id="each" class="font-semibold">{{ __('dairy_costs.feed.each') }}</h2>
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($feeding->records as $r)<li class="flex justify-between gap-3 py-2"><span>{{ $r->unitRow->label() }}</span><span class="text-right">{{ $r->qty === null ? '' : StockPick::amount($r->qty, $r->unit) }}@if ($seesMoney && $r->cost_paisa) <span class="text-gray-600">({{ Money::show($r->cost_paisa) }})</span>@endif</span></li>@endforeach</ul></section>
    @if ($mayUndo)
        <details class="card max-w-2xl" @if ($errors->any()) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('dairy_costs.feed.undo') }}</summary>
            <form method="POST" action="{{ route('panel.fat_costs.feed.undo', $feeding) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-sm text-gray-600">{{ __('fat_costs.feed.undo_note') }}</p><x-form.textarea name="reason" :label="__('livestock.fields.reason')" required minlength="{{ $least }}" maxlength="200" /><button type="submit" class="btn-danger">{{ __('dairy_costs.feed.undo') }}</button></form></details>
    @endif
</x-layouts.panel>
