{{-- M49.02 Savings paid back, and what waits for a second person (/panel/coop_savings/backs). Needs what BackController::index gives. Added by hand (batch 30). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; @endphp
<x-layouts.panel :title="__('coop_savings.backs.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('coop_savings.backs.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('coop_savings.backs.help') }}</p>
    @include('coop_savings::partials.nav')
    @if ($backs->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('coop_savings.backs.none') }}</p>@else
    <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($backs as $b) @php $undone = $b->state === 'paid' && ! $b->stands(); @endphp
        <li class="px-4 py-3"><div class="flex justify-between gap-3"><span class="min-w-0"><a href="{{ route('panel.coop_savings.member', $b->party_id) }}" class="font-medium text-emerald-800">{{ $b->party?->name }}</a>
            <span class="block text-gray-600">{{ Display::date($b->day) }} · {{ $b->account?->label() }}@if ($b->note) · {{ $b->note }}@endif</span>
            <span @class(['block', 'text-amber-800' => $b->state === 'waiting', 'text-red-700' => $undone])>{{ $undone ? __('coop_savings.undone').': '.$b->voucher?->reversal_reason : __('coop_savings.backs.state.'.$b->state) }}@if ($b->answer_words): {{ $b->answer_words }}@endif</span>
            <span class="block text-xs text-gray-500">{{ __('coop_savings.backs.asked', ['name' => $b->asker?->name ?? '']) }}@if ($b->answerer) · {{ __('coop_savings.backs.answered', ['name' => $b->answerer->name]) }}@endif</span></span>
            <span class="shrink-0 text-right"><strong @class(['tabular-nums', 'line-through' => $undone])>{{ SheetList::sum($b->amount_paisa) }}</strong>@if ($b->state === 'paid' && ! $undone)<a href="{{ route('panel.coop_savings.backs.slip', $b) }}" class="block text-xs underline">{{ __('coop_savings.buttons.slip') }}</a>@endif</span></div>
            @if ($b->state === 'waiting')
                <p class="mt-1 text-gray-700">{{ __('coop_savings.backs.there', ['sum' => SheetList::sum($balances[(string) $b->party_id] ?? 0)]) }}@if (($loans[(string) $b->getKey()] ?? 0) > 0) {{ __('coop_savings.backs.loan', ['sum' => SheetList::sum($loans[(string) $b->getKey()])]) }}@endif</p>
                @if ($may['manage'])<div class="mt-2 flex flex-wrap items-end gap-2">
                    @if ((string) $b->asked_by !== $me)<form method="POST" action="{{ route('panel.coop_savings.backs.approve', $b) }}">@csrf<button type="submit" class="btn-primary">{{ __('coop_savings.buttons.approve') }}</button></form>@else<span class="text-xs text-gray-600">{{ __('coop_savings.backs.other_login') }}</span>@endif
                    <form method="POST" action="{{ route('panel.coop_savings.backs.refuse', $b) }}" class="flex flex-wrap items-end gap-2">@csrf<input type="text" name="words" maxlength="200" class="input w-44" placeholder="{{ __('coop_savings.fields.words') }}" aria-label="{{ __('coop_savings.fields.words') }}"><button type="submit" class="btn-secondary">{{ __('coop_savings.buttons.'.((string) $b->asked_by === $me ? 'drop' : 'refuse')) }}</button></form></div>@endif
            @elseif ($b->state === 'paid' && ! $undone && $mayUndo)@include('coop_savings::partials.undo', ['action' => route('panel.coop_savings.backs.undo', $b), 'title' => __('coop_savings.buttons.undo'), 'id' => $b->getKey()])@endif</li>
    @endforeach</ul>
    <div class="mt-3">{{ $backs->links() }}</div>@endif
</x-layouts.panel>
