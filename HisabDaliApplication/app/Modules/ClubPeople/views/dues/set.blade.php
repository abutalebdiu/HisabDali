{{-- M51.01 The same subscription for one or many members in one press. Needs $members (with now_plan and member_number), $words, $usual (settings), $one (party ticked at first), $from. Added by hand (batch 31). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MosqueDonations\Support\Subscriptions; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('club_people.dues.'.$k, $v); $old = (array) old('members', $one === '' ? [] : [$one]); $ticked = fn ($p) => in_array((string) $p->getKey(), $old, true);
@endphp
<x-layouts.panel :title="$w('set_title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.club_dues.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('set_title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ $w('set_help') }}</p>
    <form method="GET" action="{{ route('panel.club_dues.set') }}" class="mb-3 flex max-w-2xl gap-2" role="search"><input type="search" name="q" value="{{ $words }}" class="input" placeholder="{{ $w('search') }}" aria-label="{{ $w('search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    @if ($members->isEmpty())<p class="card text-gray-600">{{ $words !== '' ? __('ui.no_match') : $w('no_members') }}</p>
    @else
        <form method="POST" action="{{ route('panel.club_dues.set.save') }}" class="max-w-2xl space-y-4" novalidate autocomplete="off">@csrf
            <div class="card">@include('mosque_donations::partials.rate', ['freq' => $usual['due_freq'], 'amount' => $usual['due_paisa'] === null ? null : Money::toTaka($usual['due_paisa']), 'from' => $from, 'fromHelp' => $w('from_help')])</div>
            @error('members')<p class="error" role="alert">{{ $message }}</p>@enderror
            <fieldset class="card !p-0" data-ticks><legend class="sr-only">{{ __('club_people.fields.members') }}</legend>
                <label class="hidden items-center gap-3 border-b border-gray-200 px-4 py-3 font-medium" data-all><input type="checkbox" class="h-6 w-6"> {{ $w('tick_all') }}</label>
                <ul class="divide-y divide-gray-100">@foreach ($members as $party)
                    @php $plan = $party->getRelation('now_plan'); @endphp
                    <li><label class="flex min-h-12 cursor-pointer items-center gap-3 px-4 py-2 has-[:checked]:bg-emerald-50"><input type="checkbox" name="members[]" value="{{ $party->getKey() }}" class="h-6 w-6" @if ($plan === null) data-new @endif @checked($ticked($party))>
                        <span class="min-w-0"><span class="block font-medium">@if ($party->member_number){{ Display::number($party->member_number) }}. @endif{{ $party->name }}</span><span class="block text-sm text-gray-600">{{ $plan === null ? $w('has_none') : Subscriptions::rate($plan) }}</span></span></label></li>
                @endforeach</ul></fieldset>
            <button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ $w('set_button') }}</button>
        </form>
        <script>
            document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-ticks]').forEach(box => { const all = box.querySelector('[data-all]'); all.classList.replace('hidden', 'flex');
                all.querySelector('input').addEventListener('change', event => box.querySelectorAll('input[data-new]').forEach(one => { one.checked = event.target.checked; })); }));
        </script>
    @endif
</x-layouts.panel>
