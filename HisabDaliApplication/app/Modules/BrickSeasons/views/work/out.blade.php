{{-- M72.01 Ready bricks taken out of a round. Needs $season, $now, $lots (id => {lot, left}), $lot (chosen id), $hands, $hrOn, $today, $formKey. Added by hand (batch 42). --}}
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
            <x-form.date name="day" :label="__('brick_seasons.fields.day')" :value="$today" :max="$today" required />
            @include('brick_seasons::partials.who')
            <x-form.text name="words" :label="__('brick_seasons.fields.words')" maxlength="200" />
            <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !py-3 text-base">{{ __('brick_seasons.buttons.save') }}</button><button type="submit" name="more" value="1" class="btn-secondary !py-3">{{ __('brick_seasons.buttons.more') }}</button></div>
            <p class="help">{{ __('brick_seasons.help.classes') }}</p>
        </form>
    @endif
</x-layouts.panel>
