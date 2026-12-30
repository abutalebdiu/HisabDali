{{-- M70.03, M71.03, M72.03 One person: done and not reckoned, owed, reckonings, money (/panel/…_wages/people/{party}). Needs what WorkWageController::person gives. Added by hand (batch 42). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $id = $party->getKey(); @endphp
<x-layouts.panel :title="$party->name">
    <a href="{{ route($base.'index') }}" class="btn-link !px-0">← {{ __('work_wages.titles.'.$trade) }}</a>
    <div class="mb-3 flex max-w-3xl flex-wrap items-start justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ $party->name }}@if ($plan['contract']) <span class="text-sm font-normal text-gray-600">({{ \App\Modules\WorkWages\Support\Trades::words('sardar', $trade) }})</span>@endif</h1>
        @if ($manage && ($hrOn || $plan['contract']) && ! $plan['hr'])<div class="flex flex-wrap gap-2"><a href="{{ route($base.'reckon', ['person' => $id]) }}" class="btn-primary">{{ __('work_wages.buttons.reckon') }}</a><a href="{{ route($base.'pay', ['person' => $id]) }}" class="btn-secondary">{{ __('work_wages.buttons.'.($owed > 0 ? 'pay' : 'ahead')) }}</a></div>@elseif ($manage && $owed > 0)<a href="{{ route($base.'pay', ['person' => $id]) }}" class="btn-secondary">{{ __('work_wages.buttons.pay') }}</a>@endif</div>
    @foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @includeWhen(! $hrOn && ! $plan['contract'], 'work_wages::partials.hr_needed')
    @if ($salary)
        <section class="card mb-4 max-w-3xl border-amber-300 bg-amber-50 text-sm"><p>{{ __('work_wages.hr.'.($here ? 'both' : 'text'), ['name' => $party->name]) }}</p>
            @if ($manage)<form method="POST" action="{{ route($base.'here', $party) }}" class="mt-2">@csrf<button type="submit" name="on" value="{{ $here ? 0 : 1 }}" class="btn-secondary">{{ __('work_wages.hr.'.($here ? 'off' : 'on')) }}</button></form>@endif</section>
    @endif
    @include('work_wages::partials.figures')
    <div class="space-y-4">
        @if ($plan['lines'] !== [])<section class="card max-w-3xl"><h2 class="font-semibold">{{ __('work_wages.ready') }}</h2>@include('work_wages::partials.due_lines', ['lines' => $plan['lines'], 'most' => 50])</section>@endif
        @include('work_wages::partials.runs')
    </div>
</x-layouts.panel>
