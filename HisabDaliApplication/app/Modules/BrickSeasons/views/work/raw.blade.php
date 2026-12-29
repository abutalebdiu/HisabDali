{{-- M72.01 Raw bricks of a day; what was lost in the field; what was counted there. Needs $season, $now, $kind, $kinds, $hands, $hrOn, $today, $formKey. Added by hand (batch 42). --}}
@php use App\Modules\BrickSeasons\Models\BrickRaw; use App\Support\Display; $tabs = ['made' => 'raw', 'lost' => 'lost', 'count' => 'count']; @endphp
<x-layouts.panel :title="__('brick_seasons.raw.'.$kind)">
    <a href="{{ route('panel.brick_seasons.show', $season) }}" class="btn-link !px-0">← {{ $season->name }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('brick_seasons.raw.'.$kind) }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('brick_seasons.field_now', ['n' => Display::quantity($now['field'])]) }}</p>
    <nav class="mb-3 flex flex-wrap gap-2 text-sm">@foreach ($kinds as $k)<a href="{{ route('panel.brick_seasons.raw', $k === 'made' ? [] : ['kind' => $k]) }}" @if ($k === $kind) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $k === $kind, 'border-gray-200 bg-white text-gray-600' => $k !== $kind])>{{ __('brick_seasons.buttons.'.$tabs[$k]) }}</a>@endforeach</nav>
    <form method="POST" action="{{ route('panel.brick_seasons.raw.store') }}" class="card max-w-xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $formKey }}"><input type="hidden" name="kind" value="{{ $kind }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        @if ($kind === BrickRaw::COUNT)
            <x-form.number name="counted" :label="__('brick_seasons.fields.counted')" :decimals="0" class="!py-3 text-2xl font-semibold" :help="__('brick_seasons.help.count')" required />
        @else
            <x-form.number name="qty" :label="__('brick_seasons.fields.qty')" :decimals="0" class="!py-3 text-2xl font-semibold" required autofocus />
        @endif
        @if ($kind === BrickRaw::LOST)@include('dairy_cows::partials.radios', ['name' => 'why', 'label' => __('brick_seasons.fields.why'), 'options' => __('brick_seasons.why'), 'value' => null, 'required' => true])@endif
        <x-form.date name="day" :label="__('brick_seasons.fields.day')" :value="$today" :max="$today" :min="$season->starts_on->toDateString()" required />
        @if ($kind === BrickRaw::MADE)@include('brick_seasons::partials.who')@endif
        <x-form.text name="words" :label="__($kind === BrickRaw::COUNT ? 'brick_seasons.fields.reason' : 'brick_seasons.fields.words')" maxlength="200" />
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !py-3 text-base">{{ __('brick_seasons.buttons.save') }}</button>@if ($kind === BrickRaw::MADE)<button type="submit" name="more" value="1" class="btn-secondary !py-3">{{ __('brick_seasons.buttons.more') }}</button>@endif</div>
    </form>
</x-layouts.panel>
