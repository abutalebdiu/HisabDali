{{-- M82.04 Food that was not sold, the newest first (/panel/rest_waste). Needs $rows, $period, $sums (null = may not see what it cost), $often, $record. Added by hand (batch 46). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\RestWaste\Models\RestWaste; use App\Modules\RestWaste\Support\Waste; use App\Modules\Stock\Support\StockQty; use App\Support\Display; @endphp
<x-layouts.panel :title="__('rest_waste.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('rest_waste.title') }}</h1>
        @if ($record)<a href="{{ route('panel.rest_waste.create') }}" class="btn-primary !py-3">{{ __('rest_waste.new') }}</a>@endif</div>
    <p class="mb-3 flex flex-wrap gap-2"><a href="{{ route('panel.rest_waste.report') }}" class="btn-secondary">{{ __('rest_waste.report.link') }}</a>@if (Route::has('panel.rest_market.index'))<a href="{{ route('panel.rest_market.index') }}" class="btn-secondary">{{ __('rest_market.title') }}</a>@endif</p>
    @foreach (['form', 'why'] as $f)@error($f)<p class="alert-error max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($often !== [])<div class="card mb-3 max-w-3xl !border-amber-200 !bg-amber-50"><p class="font-medium">{{ __('rest_waste.often') }}</p><ul class="text-sm">@foreach ($often as $one)<li>{{ __('rest_waste.often_one', ['name' => $one['name'], 'n' => Display::number($one['times'])]) }}</li>@endforeach</ul></div>@endif
    @if ($sums !== null)<div class="mb-3 grid max-w-xl grid-cols-2 gap-2">@foreach (['waste', 'staff'] as $k)<p class="card !p-3"><span class="block text-sm text-gray-600">{{ __('rest_waste.sums.'.$k) }}</span><span class="text-lg font-semibold">{{ Money::show($sums[$k]) }}</span></p>@endforeach</div>@endif
    @include('bake_goods::partials.period', ['url' => route('panel.rest_waste.index'), 'keep' => []])
    @forelse ($rows as $w) @php $stands = $w->stands(); @endphp
        <div class="card mb-2 max-w-3xl !p-3">
            <div class="flex flex-wrap items-baseline justify-between gap-2"><p @class(['font-medium', 'text-gray-400 line-through' => ! $stands])>{{ $w->name }}, {{ $w->item ? StockQty::text($w->item, $w->qty) : Display::quantity($w->qty) }}</p>
                @if ($sums !== null && $stands)<p class="whitespace-nowrap">{{ (int) $w->cost > 0 ? Money::show((int) $w->cost) : __($w->kind === RestWaste::COOKED && $w->dishUse === null ? 'rest_waste.only_counted' : 'rest_waste.no_cost_yet') }}</p>@endif</div>
            <p class="text-sm text-gray-600">{{ Display::date($w->day) }} · {{ __('rest_waste.reasons.'.$w->reason) }}@if ($w->reason_words): {{ $w->reason_words }}@endif · {{ $w->creator?->name }}@if ($w->reason === Waste::STAFF) · {{ __('rest_waste.not_waste') }}@endif</p>
            @if (! $stands)<p class="text-sm text-gray-500">{{ __('rest_waste.undone') }}@if ($w->undo_reason): {{ $w->undo_reason }}@endif</p>
            @elseif ($record)<details class="mt-1 text-sm"><summary class="cursor-pointer text-red-700">{{ __('rest_waste.undo.title') }}</summary><form method="POST" action="{{ route('panel.rest_waste.undo', $w) }}" class="mt-2 flex flex-wrap items-end gap-2">@csrf<div class="min-w-0 flex-1"><label class="label" for="why_{{ $w->id }}">{{ __('rest_waste.undo.why') }}</label><input type="text" id="why_{{ $w->id }}" name="why" maxlength="200" required class="input"></div><button type="submit" class="btn-danger">{{ __('rest_waste.undo.press') }}</button></form></details>@endif
        </div>
    @empty
        <p class="card max-w-3xl text-gray-600">{{ __('rest_waste.none') }}</p>
    @endforelse
    {{ $rows->links() }}
</x-layouts.panel>
