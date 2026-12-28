{{-- M62.04 One tailor: in hand, done this week, ready and not reckoned, owed, reckonings, money (/panel/tailor_wages/people/{party}). Needs what TailorWageController::person gives. Added by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $id = $party->getKey(); $hrOn = \App\Modules\TailorWages\Support\WagePeople::hrOn(\App\Support\Access\CurrentBusiness::get()); @endphp
<x-layouts.panel :title="$party->name">
    <a href="{{ route('panel.tailor_wages.index') }}" class="btn-link !px-0">← {{ __('tailor_wages.title') }}</a>
    <div class="mb-3 flex max-w-3xl flex-wrap items-start justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ $party->name }}</h1>
        @if ($manage && $hrOn && ! $plan['hr'])<div class="flex flex-wrap gap-2"><a href="{{ route('panel.tailor_wages.reckon', ['person' => $id]) }}" class="btn-primary">{{ __('tailor_wages.buttons.reckon') }}</a><a href="{{ route('panel.tailor_wages.pay', ['person' => $id]) }}" class="btn-secondary">{{ __('tailor_wages.buttons.'.($owed > 0 ? 'pay' : 'ahead')) }}</a></div>@elseif ($manage && $owed > 0)<a href="{{ route('panel.tailor_wages.pay', ['person' => $id]) }}" class="btn-secondary">{{ __('tailor_wages.buttons.pay') }}</a>@endif</div>
    @foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @includeWhen(! $hrOn, 'tailor_wages::partials.hr_needed')
    @if ($salary)
        <section class="card mb-4 max-w-3xl border-amber-300 bg-amber-50 text-sm"><p>{{ __('tailor_wages.hr.'.($here ? 'both' : 'text'), ['name' => $party->name]) }}</p>
            @if ($manage)<form method="POST" action="{{ route('panel.tailor_wages.here', $party) }}" class="mt-2">@csrf<button type="submit" name="on" value="{{ $here ? 0 : 1 }}" class="btn-secondary">{{ __('tailor_wages.hr.'.($here ? 'off' : 'on')) }}</button></form>@endif</section>
    @endif
    @include('tailor_wages::partials.figures')
    <div class="space-y-4">
        @if ($plan['lines'] !== [])<section class="card max-w-3xl"><h2 class="font-semibold">{{ __('tailor_wages.ready') }}</h2>@include('tailor_wages::partials.due_lines', ['lines' => $plan['lines'], 'link' => $manage, 'most' => 50])</section>@endif
        @include('tailor_wages::partials.hand', ['link' => $manage])
        @include('tailor_wages::partials.runs', ['links' => true])
    </div>
</x-layouts.panel>
