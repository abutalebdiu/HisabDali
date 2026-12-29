{{-- M72.01 Ready bricks taken out of a round. Needs $season, $now, $lots (id => {lot, left}), $lot (chosen id), $hands, $hrOn, $today, $formKey, $waits, $classes, $stores, $store (M72.04, batch 43). Added by hand (batch 42). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('brick_seasons.out_title')">
    <a href="{{ route('panel.brick_seasons.show', $season) }}" class="btn-link !px-0">← {{ $season->name }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('brick_seasons.out_title') }}</h1>
    @if ($lots->isEmpty())
        <p class="card max-w-xl text-gray-600">{{ __('brick_seasons.none.kiln') }}</p><p class="mt-3"><a class="btn-primary" href="{{ route('panel.brick_seasons.load') }}">{{ __('brick_seasons.buttons.load') }}</a></p>
    @else
        <form method="POST" action="{{ route('panel.brick_seasons.out.store') }}" class="card max-w-xl space-y-4" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ $formKey }}">
            @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
            @include('dairy_cows::partials.radios', ['name' => 'lot', 'label' => __('brick_seasons.fields.lot'), 'options' => $lots->map(fn ($l) => __('brick_seasons.round_n', ['n' => Display::quantity($l->lot->number)]).' ('.__('brick_seasons.in_round', ['n' => Display::quantity($l->left)]).')')->all(), 'value' => $lot, 'required' => true])
            <div class="grid grid-cols-2 gap-4"><x-form.number name="good" :label="__('brick_seasons.fields.good')" :decimals="0" class="!py-3 text-2xl font-semibold" autofocus /><x-form.number name="broken" :label="__('brick_seasons.fields.broken')" :decimals="0" class="!py-3 text-2xl font-semibold" /></div>
            @if ($classes->isNotEmpty())<details class="rounded-lg border border-gray-200 p-3" @if ($errors->hasAny(['classes', 'classes.*', 'store']) || array_filter((array) old('classes', []))) open @endif><summary class="cursor-pointer font-medium text-emerald-700">{{ __('brick_goods.sort') }}</summary><p class="help mb-2">{{ __('brick_goods.help.out') }}</p>@include('brick_goods::partials.class_fields', ['broken' => true])@if (count($stores) > 1)<div class="mt-3"><x-form.select name="store" :label="__('brick_goods.fields.store')" :options="$stores" :value="$store" /></div>@endif</details>@endif
            <x-form.date name="day" :label="__('brick_seasons.fields.day')" :value="$today" :max="$today" required />
            @include('brick_seasons::partials.who')
            <x-form.text name="words" :label="__('brick_seasons.fields.words')" maxlength="200" />
            <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !py-3 text-base">{{ __('brick_seasons.buttons.save') }}</button><button type="submit" name="more" value="1" class="btn-secondary !py-3">{{ __('brick_seasons.buttons.more') }}</button></div>
            @if ($waits['good'] > 0)<p class="help">{{ __('brick_goods.waits_line', ['n' => Display::quantity($waits['good'])]) }} @allowed('commerce.brick.stock.record')<a class="underline" href="{{ route('panel.brick_goods.sort') }}">{{ __('brick_goods.sort') }}</a>@endallowed</p>@endif
            <p class="help">{{ __('brick_seasons.help.classes') }}</p>
        </form>
    @endif
</x-layouts.panel>
