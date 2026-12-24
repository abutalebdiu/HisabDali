{{-- M51.02 Money from abroad; only reached while it is open. Needs $givers, $party, $words, $paper, $grants, $grant, $projects, $today, $key. Added by hand (batch 31). --}}
@php $w = fn (string $k, array $v = []) => __('club_foreign.'.$k, $v); $f = fn (string $k) => __('club_foreign.fields.'.$k); $g = fn (string $k) => __('club_gifts.fields.'.$k); $terms = (string) old('grant_id', $grant); $terms = isset($grants[$terms]) ? $terms : ''; @endphp
<x-layouts.panel :title="$w('actions.take')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.club_gifts.foreign.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $w('actions.take') }}</h1>
    @include('mosque_donations::partials.find', ['action' => route('panel.club_gifts.foreign.create'), 'keep' => array_filter(['grant' => $grant])])
    <form method="POST" action="{{ route('panel.club_gifts.foreign.store') }}" class="card max-w-2xl space-y-5" novalidate autocomplete="off">
        @csrf <input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        @if ($grants !== [])<div><label for="grant_id" class="label">{{ $g('grant_id') }}</label><select id="grant_id" name="grant_id" class="input"><option value="">{{ __('club_gifts.gift.no_grant') }}</option>@foreach ($grants as $id => $name)<option value="{{ $id }}" @selected($terms === (string) $id)>{{ $name }}</option>@endforeach</select><p class="help">{{ __('club_gifts.gift.grant_help') }}</p>@error('grant_id')<p class="error">{{ $message }}</p>@enderror</div>@endif
        <x-form.select name="party_id" :label="$f('donor')" :value="$party" :options="$givers" :help="$givers === [] ? $w('no_donor') : null" />
        @allowed('community.club.donor.manage')<p class="!mt-1 text-sm"><a href="{{ route('panel.club_donors.create') }}" class="underline">{{ $w('new_donor') }}</a></p>@endallowed
        @include('club_gifts::partials.project', ['project' => '', 'must' => $grants === []])
        <div class="grid gap-4 sm:grid-cols-2"><x-form.text name="approval_no" :label="$f('approval_no')" maxlength="80" required /><x-form.date name="approval_on" :label="$f('approval_on')" required /></div>
        <div class="grid gap-4 sm:grid-cols-2"><x-form.number name="amount" :label="$g('amount')" required class="text-xl" /><x-form.date name="day" :label="$g('day')" :value="$today" required /></div>
        <p class="text-sm text-gray-700">{{ $w('into', ['bank' => $paper->account?->label()]) }}</p>
        <x-form.text name="words" :label="$g('words')" maxlength="200" />
        <button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ __('club_gifts.actions.save') }}</button>
    </form>
</x-layouts.panel>
