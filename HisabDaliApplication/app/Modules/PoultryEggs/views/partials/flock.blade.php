{{-- M57.04 Eggs of one flock on its own page: today, the last days, the way to the sheet. Needs only $batch. Added by hand (batch 35). --}}
@php
    use App\Modules\PoultryEggs\Support\EggSettings; use App\Modules\PoultryEggs\Support\EggSheet; use App\Modules\PoultryEggs\Support\EggWords; use App\Modules\PoultryEggs\Support\HeadDays; use App\Modules\PoultryFlocks\Support\Flocks; use App\Modules\PoultryFlocks\Support\PoultrySettings; use App\Support\Access\CurrentBusiness; use App\Support\Display; use Carbon\CarbonImmutable;
    $eggTo = $batch->isRunning() ? EggSettings::today() : min(EggSettings::today(), $batch->operation->ends_on?->toDateString() ?? EggSettings::today()); $eggFrom = CarbonImmutable::parse($eggTo)->subDays((int) EggSettings::get('line_days') - 1)->toDateString(); $eggId = (string) $batch->getKey();
    $eggRows = EggSheet::records(CurrentBusiness::get(), $eggFrom, $eggTo, $eggId); $eggBirds = HeadDays::of([$eggId], $eggFrom, $eggTo)[$eggId] ?? []; $eggLast = $eggRows->filter(fn ($r) => $r->done_on->toDateString() === $eggTo);
    $eggLays = $eggRows->isNotEmpty() || ($batch->isRunning() && in_array(Flocks::use($batch), array_diff((array) PoultrySettings::get('layers'), ['sonali', 'other']), true));
@endphp
@if ($eggLays)
    <section class="card mb-4" aria-label="{{ __('poultry_eggs.title') }}">
        <h2 class="font-semibold">{{ __('poultry_eggs.title') }}</h2>
        @if ($eggLast->isNotEmpty())<p class="mt-1 text-sm">{{ Display::date(CarbonImmutable::parse($eggTo)) }}: <strong>{{ EggWords::both((int) $eggLast->sum('qty')) }}</strong> · {{ __('poultry_eggs.share', ['n' => EggWords::share((int) $eggLast->sum('qty') + (int) $eggLast->sum(fn ($r) => (int) $r->detail('broken', 0)), $eggBirds[$eggTo] ?? 0) ?? '-']) }}</p>@endif
        @include('poultry_eggs::partials.line', ['line' => EggSheet::line($eggRows, $eggBirds)])
        <p class="mt-2 flex flex-wrap gap-x-4 text-sm">@if ($batch->isRunning())<a href="{{ route('panel.poultry_eggs.index') }}" class="btn-link !px-0">{{ __('poultry_eggs.save') }}</a>@endif<a href="{{ route('panel.poultry_eggs.days', ['flock' => $eggId]) }}" class="btn-link !px-0">{{ __('poultry_eggs.days_title') }}</a></p>
    </section>
@endif
