{{-- M67.02 "দিনের শেষে": what became of each good and what is left of it. Needs $day, $today, $goods, $figures (by item), $throw (past its days, thousandths by item), $stores, $store, $formKey, $mayWrite. Added by hand (batch 40). --}}
@php
    use App\Modules\BakeDays\Models\BakeDayLine; use App\Modules\Stock\Support\Num; use App\Support\Display; $q = fn (int $milli) => Display::quantity(Num::format($milli, 3)); $keep = $stores === [] ? [] : ['store' => $store];
    // What moved or is there first; what the day knows nothing of stands folded below.
    [$here, $rest] = $goods->partition(fn ($g) => array_filter($figures[(string) $g->item_id]) !== [] || $errors->has('rows.'.$g->item_id.'.*'));
@endphp
<x-layouts.panel :title="__('bake_days.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('bake_days.title') }}@if ($day !== $today): {{ Display::date(\Carbon\CarbonImmutable::parse($day)) }}@endif</h1>
    @include('bake_goods::partials.nav', ['at' => 'days'])
    <form method="GET" action="{{ route('panel.bake_days.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <x-form.date name="day" id="other_day" :label="__('bake_days.other_day')" :value="$day" :max="$today" />
        @if ($stores !== [])<x-form.select name="store" :label="__('bake_days.store')" :options="$stores" :value="$store" />@endif
        <button type="submit" class="btn-secondary">{{ __('bake_days.show') }}</button>
    </form>

    @if ($goods->isEmpty())<p class="card max-w-xl text-gray-600">{{ __('bake_days.no_goods') }} <a class="btn-link !px-0" href="{{ route('panel.bake_goods.index') }}">{{ __('bake_goods.title') }}</a></p>
    @else
        <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __($mayWrite ? 'bake_days.intro' : 'bake_days.past_day') }}</p>
        @if ($mayWrite && $throw !== [])<p class="card mb-3 max-w-3xl border-amber-300 bg-amber-50 text-sm" role="status">{{ __('bake_days.throw') }}</p>@endif
        @error('rows')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror @error('day')<p class="error mb-3">{{ $message }}</p>@enderror
        @if ($here->isEmpty())<p class="card mb-3 max-w-3xl text-gray-600">{{ __('bake_days.nothing_here') }}</p>@endif
        <form method="POST" action="{{ route('panel.bake_days.store') }}" class="max-w-3xl space-y-3" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ $formKey }}"><input type="hidden" name="day" value="{{ $day }}">@if ($stores !== [])<input type="hidden" name="store_id" value="{{ $store }}">@endif
            @foreach ($here as $good)@include('bake_days::partials.good', ['good' => $good, 'f' => $figures[(string) $good->item_id], 'past' => $throw[(string) $good->item_id] ?? 0])@endforeach
            @if ($mayWrite && $rest->isNotEmpty())<details class="space-y-3"><summary class="cursor-pointer text-sm text-emerald-700">{{ __('bake_days.show_all') }}</summary>@foreach ($rest as $good)@include('bake_days::partials.good', ['good' => $good, 'f' => $figures[(string) $good->item_id], 'past' => 0])@endforeach</details>@endif
            @if ($mayWrite)<button type="submit" class="btn-primary">{{ __('bake_days.save') }}</button><p class="help">{{ __('bake_days.undo_help') }} {{ __('bake_days.other_help') }}</p>@endif
        </form>
    @endif
</x-layouts.panel>
