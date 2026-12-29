{{-- M68.05 A hire is changed: everything as long as it did not go out, then only its day back, the days that are charged and the note. Needs $hire, $gears, $free, $days, $own. Added by hand (batch 41). --}}
@php use App\Support\Display; $out = $hire->state === 'out'; @endphp
<x-layouts.panel :title="__('gear_hires.form.change')">
    <a href="{{ route('panel.gear_hires.show', $hire) }}" class="btn-link !px-0">← {{ $hire->customer() }}, {{ Display::digits($hire->code()) }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('gear_hires.form.change') }}</h1>
    <form method="POST" action="{{ route('panel.gear_hires.update', $hire) }}" class="max-w-3xl" novalidate>@csrf @method('PUT')
        <section class="card mb-4">
            <div class="grid grid-cols-2 gap-3">@unless ($out)<x-form.date name="out_on" :label="__('gear_hires.fields.out_on')" :value="$hire->out_on->toDateString()" required />@endunless<x-form.date name="back_on" :label="__('gear_hires.fields.back_on')" :value="$hire->back_on->toDateString()" required /></div>
            <div class="mt-3 max-w-[12rem]"><x-form.number name="days" :label="__('gear_hires.fields.days')" :value="$days" :decimals="0" :help="__('gear_hires.form.days_help')" /></div>
            @if ($out)<p class="mt-2 text-sm text-gray-600">{{ __('gear_hires.form.out_help') }}</p>@else @include('gear_hires::partials.things') @endif
            @if ($out && ($errors->hasAny(['short', 'short_words']) || old('short')))<div class="mt-2 rounded-lg bg-amber-50 p-3"><x-form.checkbox name="short" :label="__('gear_hires.fields.short')" /><div class="mt-2"><x-form.text name="short_words" :label="__('gear_hires.fields.short_words')" maxlength="200" /></div></div>@endif
        </section>
        <section class="card mb-4">@if ($out)<x-form.textarea name="note" :label="__('gear_hires.fields.note')" :value="$hire->note" maxlength="500" />@else @include('gear_hires::partials.more') @endif</section>
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
