{{-- M54.06 The account of one member for a month, for the manager: to read, print and send. Needs $member, $account, $text and the month. Added by hand (batch 33). --}}
@php $w = fn (string $k) => __('mess_money.mine.'.$k); @endphp
<x-layouts.panel :title="$member->name()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mess_months.show', $month) }}" class="btn-link !px-0">← {{ __('mess_money.months.paper', ['month' => $label]) }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $member->name() }}</h1>
    @include('mess_money::partials.months', ['route' => 'panel.mess_months.member', 'with' => ['member' => $member->getKey()]])
    <section class="card max-w-2xl">@include('mess_money::partials.account', ['account' => $account, 'whole' => true])
        <p class="mt-3"><a class="btn-secondary" href="{{ route('panel.mess_months.member', [$month, $member, 'print' => 1]) }}" target="_blank" rel="noopener">{{ $w('print') }}</a></p></section>
    @if ($text !== '')<section class="card mt-4 max-w-2xl"><label for="text" class="label">{{ $w('copy') }}</label><textarea id="text" rows="3" readonly class="input" onfocus="this.select()">{{ $text }}</textarea><p class="help">{{ $w('copy_help') }}</p></section>@endif
</x-layouts.panel>
