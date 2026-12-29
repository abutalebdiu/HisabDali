{{-- M72.01 A round is loaded; the days of the fire may follow later. Needs $season, $now, $next, $hands, $hrOn, $today, $formKey. Added by hand (batch 42). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('brick_seasons.load_title')">
    <a href="{{ route('panel.brick_seasons.show', $season) }}" class="btn-link !px-0">← {{ $season->name }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('brick_seasons.load_title') }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('brick_seasons.field_now', ['n' => Display::quantity($now['field'])]) }}</p>
    @if ($now['field'] <= 0)
        <p class="card max-w-xl text-gray-600">{{ __('brick_seasons.none.field') }}</p>
        <div class="mt-3 flex flex-wrap gap-2"><a class="btn-primary" href="{{ route('panel.brick_seasons.raw') }}">{{ __('brick_seasons.buttons.raw') }}</a><a class="btn-secondary" href="{{ route('panel.brick_seasons.raw', ['kind' => 'count']) }}">{{ __('brick_seasons.buttons.count') }}</a></div>
    @else
        <form method="POST" action="{{ route('panel.brick_seasons.load.store') }}" class="card max-w-xl space-y-4" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ $formKey }}">
            @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
            <x-form.number name="qty" :label="__('brick_seasons.fields.load_qty')" :decimals="0" class="!py-3 text-2xl font-semibold" required autofocus />
            <div class="grid grid-cols-2 gap-4"><x-form.number name="number" :label="__('brick_seasons.fields.number')" :decimals="0" :value="$next" /><x-form.date name="day" :label="__('brick_seasons.fields.load_day')" :value="$today" :max="$today" required /></div>
            @include('brick_seasons::partials.who')
            <div class="grid grid-cols-2 gap-4"><x-form.date name="fire_on" :label="__('brick_seasons.fields.fire_on')" :max="$today" /><x-form.date name="out_on" :label="__('brick_seasons.fields.out_on')" :max="$today" /></div>
            <p class="help !mt-1">{{ __('brick_seasons.help.fire') }}</p>
            <x-form.text name="words" :label="__('brick_seasons.fields.words')" maxlength="200" />
            <button type="submit" class="btn-primary !py-3 text-base">{{ __('brick_seasons.buttons.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
