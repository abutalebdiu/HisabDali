{{-- M47.04 The own work and pay of a member of the team (/panel/free_team/mine). Needs what MyTeamPayController::index gives. Added by hand (batch 29). --}}
@php use App\Modules\FreeTeam\Support\Earnings; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('free_team.mine.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('free_team.mine.title') }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('free_team.mine.help') }}</p>
    <dl class="mb-3 grid max-w-3xl grid-cols-3 gap-2 text-sm">
        @foreach (['earned', 'paid', 'owed'] as $k)<div class="card !p-3"><dt class="text-gray-600">{{ __('free_team.project.'.$k) }}</dt><dd class="font-semibold tabular-nums sm:text-lg">{{ Money::show($balance[$k]) }}</dd></div>@endforeach
    </dl>
    @if ($waiting > 0)<p class="mb-3 max-w-3xl text-sm">{{ __('free_team.mine.waiting', ['time' => Earnings::time($waiting)]) }}</p>@endif
    @if ($works->isNotEmpty())<section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('free_team.works.title') }}</h2><ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($works as $w)<li class="flex justify-between gap-3 py-2"><span><span class="font-medium">{{ $w->what }}</span><span class="block text-gray-600">{{ $w->project?->name }}@if ($w->due_on) · {{ __('free_team.works.due', ['date' => Display::date($w->due_on)]) }}@endif</span></span><span class="shrink-0 text-right">@include('free_team::partials.work_sum', ['w' => $w, 'sofar' => $done[(string) $w->getKey()]])</span></li>@endforeach</ul></section>@endif
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('free_team.earned.title') }}</h2>@if ($earnings->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('free_team.earned.none') }}</p>@else<ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($earnings as $e)@include('free_team::partials.earning', ['e' => $e, 'undo' => null, 'own' => true])@endforeach</ul>@endif</section>
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('free_team.payments.title') }}</h2>@if ($payments->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('free_team.payments.none') }}</p>@else<ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($payments as $p)<li class="flex justify-between gap-3 py-2"><span>{{ Display::date($p->run->paid_on) }}<span class="block text-gray-600">{{ $p->run->reference }}</span></span><span class="tabular-nums">{{ Money::show($p->amount_paisa) }}</span></li>@endforeach</ul>@endif</section>
</x-layouts.panel>
