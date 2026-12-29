{{-- M72.04 Sorting ready bricks into classes and a store. Needs $seasons, $season, $waits, $classes, $stores, $store, $today, $formKey. Added by hand (batch 43). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('brick_goods.sort')">
    <a href="{{ route('panel.brick_goods.index') }}" class="btn-link !px-0">← {{ __('brick_goods.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('brick_goods.sort') }}</h1>
    @if (count($seasons) > 1)<form method="GET" action="{{ route('panel.brick_goods.sort') }}" class="mb-4 flex max-w-xl items-end gap-2"><div class="grow"><x-form.select name="season" id="which_season" :label="__('brick_goods.fields.season')" :options="$seasons" :value="$season->id" /></div><button type="submit" class="btn-secondary">{{ __('brick_goods.show') }}</button></form>@endif
    <p class="card mb-3 max-w-xl text-sm">{{ __('brick_goods.waits_line', ['n' => Display::quantity($waits['good'])]) }} @if ($waits['broken'] > 0){{ __('brick_goods.waits_broken_line', ['n' => Display::quantity($waits['broken'])]) }}@endif</p>
    @if ($classes->isEmpty())<p class="card max-w-xl text-gray-600">{{ __('brick_goods.none.classes') }} <a class="underline" href="{{ route('panel.brick_goods.index') }}">{{ __('brick_goods.title') }}</a></p>
    @elseif ($waits['good'] + $waits['broken'] === 0)<p class="card max-w-xl text-gray-600">{{ __('brick_goods.none.waits') }}</p>
    @else
        <form method="POST" action="{{ route('panel.brick_goods.sort.store') }}" class="card max-w-xl space-y-4" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ $formKey }}"><input type="hidden" name="season" value="{{ $season->id }}">
            @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
            @include('brick_goods::partials.class_fields', ['broken' => true])
            <x-form.date name="day" :label="__('brick_goods.fields.day')" :value="$today" :max="$today" required />
            @if (count($stores) > 1)<x-form.select name="store" :label="__('brick_goods.fields.store')" :options="$stores" :value="$store" />@endif
            <x-form.text name="words" :label="__('brick_goods.fields.words')" maxlength="200" />
            <button type="submit" class="btn-primary !py-3 text-base">{{ __('brick_goods.save') }}</button>
            <p class="help">{{ __('brick_goods.help.sort') }}</p>
        </form>
    @endif
</x-layouts.panel>
