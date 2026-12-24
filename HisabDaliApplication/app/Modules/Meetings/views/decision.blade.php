{{-- M49.06 Write a decision, or mend one. Needs $meeting, $decision (null = new), $people, $law, $key. Added by hand (batch 31). --}}
@php
    $w = fn (string $k, array $v = []) => __('meetings.'.$k, $v); $f = fn (string $k) => __('meetings.fields.'.$k); $d = $decision; $new = $d === null; $title = $new ? $w('buttons.decision') : $w('decision_no', ['number' => $d->numberLabel()]);
    $vote = old('vote', $new || $d->all_agreed ? 'all' : 'count'); $nothing = ! $new && $d->state === 'done' && $d->state_words === null && $d->state_on?->equalTo($meeting->day);
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.meetings.show', $meeting) }}" class="btn-link !px-0">← {{ $meeting->label() }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <form method="POST" action="{{ $new ? route('panel.meetings.decisions.store', $meeting) : route('panel.meetings.decisions.update', $d) }}" class="card max-w-2xl space-y-4" novalidate>
        @csrf @if ($new)<input type="hidden" name="form_key" value="{{ $key }}">@else @method('PUT') @endif
        <x-form.textarea name="words" rows="4" :label="$f('words')" :value="$d?->words" maxlength="2000" required :help="$w('help.words')" />
        <fieldset><legend class="label">{{ $f('vote') }}</legend>
            @foreach (['all', 'count'] as $way)<label class="flex items-center gap-3 py-2"><input type="radio" name="vote" value="{{ $way }}" class="h-5 w-5" @checked($vote === $way)> {{ $w('vote.'.$way) }}</label>@endforeach
            <div class="grid grid-cols-3 gap-3"><x-form.number name="votes_for" :decimals="0" :label="$f('votes_for')" :value="$d?->votes_for" /><x-form.number name="votes_against" :decimals="0" :label="$f('votes_against')" :value="$d?->votes_against" /><x-form.number name="votes_none" :decimals="0" :label="$f('votes_none')" :value="$d?->votes_none" /></div>
            <p class="help">{{ $w('help.votes') }}@if ($law) {{ $w('law.votes') }}@endif</p></fieldset>
        <div class="grid gap-4 sm:grid-cols-2">
            @if ($people !== [])<x-form.select name="party_id" :label="$f('party_id')" :options="$people" :value="$d?->party_id" />@endif
            <x-form.text name="who_words" :label="$f($people === [] ? 'party_id' : 'who_words')" :value="$d?->who_words" maxlength="100" :help="$w('help.who_words')" />
            <x-form.date name="until_on" :label="$f('until_on')" :value="$d?->until_on?->toDateString()" />
        </div>
        <x-form.checkbox name="nothing" :label="$f('nothing')" :checked="$nothing" :help="$w('help.nothing')" />
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button>@if ($new)<button type="submit" name="next" value="1" class="btn-secondary">{{ $w('buttons.next') }}</button>@endif<a href="{{ route('panel.meetings.show', $meeting) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
    @unless ($new)<form method="POST" action="{{ route('panel.meetings.decisions.destroy', $d) }}" class="mt-4">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 !text-red-700">{{ $w('decision_delete.button') }}</button><p class="help">{{ $w('decision_delete.help') }}</p></form>@endunless
</x-layouts.panel>
