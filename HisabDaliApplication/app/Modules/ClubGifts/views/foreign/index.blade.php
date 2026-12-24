{{-- M51.02 Money from abroad: shut or open and why, the registration of the club, the list. Needs $closed, $why, $paper, $soon, $past, $rows. Added by hand (batch 31). --}}
@php use App\Support\Access\Access; use App\Support\Display; $w = fn (string $k, array $v = []) => __('club_foreign.'.$k, $v); $may = Access::allows('community.club.gift.manage') && $closed !== 'platform'; @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @include('club_gifts::partials.nav', ['at' => 'foreign'])
    @if ($closed !== null)<section class="card mb-4 max-w-3xl" role="status"><h2 class="font-semibold">{{ $w('shut_title') }}</h2><p class="mt-2">{{ $why }}</p></section>
    @else @allowed('community.club.gift.record')<p class="mb-4"><a href="{{ route('panel.club_gifts.foreign.create') }}" class="btn-primary !py-3 text-base">{{ $w('actions.take') }}</a></p>@endallowed @endif
    @if ($closed !== 'platform')
        <section class="card mb-4 max-w-3xl text-sm"><h2 class="text-base font-semibold">{{ $w('paper.title') }}</h2>
            @if ($paper)<dl class="mt-2 grid gap-3 sm:grid-cols-2">
                <div><dt class="text-gray-600">{{ $w('fields.reg_number') }}</dt><dd class="font-medium">{{ $paper->number }}</dd></div><div><dt class="text-gray-600">{{ $w('fields.registered_on') }}</dt><dd class="font-medium">{{ Display::date($paper->registered_on) }}</dd></div>
                <div><dt class="text-gray-600">{{ $w('fields.valid_until') }}</dt><dd class="font-medium">{{ Display::date($paper->valid_until) }}</dd></div><div><dt class="text-gray-600">{{ $w('fields.account_id') }}</dt><dd class="font-medium">{{ $paper->account?->label() }}</dd></div></dl>
                @if ($soon)<p class="mt-3 text-amber-800">{{ $w('paper.renew') }}</p>@endif
            @else<p class="mt-2 text-gray-600">{{ $w('paper.none') }}</p>@endif
            @if ($may)<p class="mt-3"><a href="{{ route('panel.club_gifts.foreign.paper') }}" class="btn-secondary">{{ $w($paper ? 'paper.new' : 'paper.write') }}</a></p>@endif
            @if ($past->isNotEmpty())<details class="mt-3"><summary class="cursor-pointer">{{ $w('paper.past') }}</summary><ul class="mt-2 space-y-1">@foreach ($past as $old)<li>{{ $old->number }}, {{ Display::date($old->registered_on) }} · {{ Display::date($old->valid_until) }}, {{ $old->account?->label() }}</li>@endforeach</ul></details>@endif</section>
    @endif
    <section class="card mb-4 max-w-3xl text-sm"><h2 class="text-base font-semibold">{{ $w('rules.title') }}</h2><ul class="mt-2 list-disc space-y-1 pl-5 text-gray-700">@foreach ((array) __('club_foreign.rules.lines') as $line)<li>{{ $line }}</li>@endforeach</ul><p class="help mt-2">{{ $w('rules.source') }}</p></section>
    @if ($rows->isNotEmpty())<h2 class="mb-2 font-semibold">{{ $w('list') }}</h2>@include('club_gifts::partials.rows')@endif
    <p class="mt-3 text-sm"><a href="{{ route('panel.club_gifts.reports.foreign') }}" class="underline">{{ $w('report') }}</a></p>
</x-layouts.panel>
