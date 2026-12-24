{{-- M49.01 Shares from one member to another, with the word of the committee. Needs what ShareController::hand gives. Added by hand (batch 30). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('coop_members.'.$k, $v); $f = fn (string $k) => __('coop_members.fields.'.$k); @endphp
<x-layouts.panel :title="$w('hand.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.coop_members.show', $party) }}" class="btn-link !px-0">← {{ $party->name }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('hand.title') }}</h1>
    <p class="mb-4 text-gray-700"><strong>{{ $party->name }}</strong> · {{ $shares['count'] > 0 ? $w('shares_n', ['n' => Display::number($shares['count'])]) : $w('no_shares') }}</p>
    @if ($shares['count'] > 0)
        <form method="POST" action="{{ route('panel.coop_members.hand.store', $party) }}" class="card max-w-2xl space-y-4" novalidate autocomplete="off">
            @csrf <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}">
            <p class="text-sm text-gray-600">{{ $w('help.hand') }}</p>
            <x-form.select name="to" :label="$f('to')" :options="$members" required />
            <div class="grid gap-4 sm:grid-cols-2"><x-form.number name="count" :decimals="0" :label="$f('count')" required /><x-form.date name="day" :label="$f('day')" :value="$today" required /></div>
            <x-form.text name="approved_words" :label="$f('approved_words')" maxlength="200" required />
            <x-form.date name="approved_on" :label="$f('approved_on')" :value="$today" required />
            <x-form.text name="note" :label="$f('note')" maxlength="200" />
            <button type="submit" class="btn-primary">{{ $w('hand.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
