{{-- M73.02, M74.02 Until which day a month is paid, setting a month by itself, and how the books see fees. Needs $set, $run, $month. Added by hand (batch 43). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="$w('edu_fees.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('edu_fees.settings.title') }}</h1>
    @include('edu_fees::partials.nav')
    <form method="POST" action="{{ $to('fees.settings.update') }}" class="card max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <x-form.number name="due_day" :label="$w('edu_fees.fields.due_day')" :value="$set['due_day']" :decimals="0" :help="$w('edu_fees.settings.due_help')" required />
        <x-form.checkbox name="auto" :label="$w('edu_fees.fields.auto')" :checked="$set['auto']" :help="$w('edu_fees.settings.auto_help')" />
        <p class="text-sm text-gray-600">{{ $run === null ? $w('edu_fees.month.not_set', ['month' => $month]) : $w('edu_fees.month.ran', ['month' => $month, 'date' => Display::date($run->ran_at->timezone('Asia/Dhaka')), 'who' => $run->runner?->name ?? $w('edu_fees.month.itself')]) }}</p>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
    <section class="mt-4 max-w-2xl space-y-2 text-sm text-gray-600"><p>{{ $w('edu_fees.settings.books') }}</p><p>{{ $w('edu_fees.settings.back') }}</p></section>
</x-layouts.panel>
