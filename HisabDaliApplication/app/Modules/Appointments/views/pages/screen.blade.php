{{-- M42.02 For a TV or tablet in the waiting room (/panel/appointments/screen): big numbers, first names only with ?names=1, no mobile and no service; reads itself again without javascript. Needs $business, $names, $active, $waiting, $more, $plan, $seconds. Added by hand (batch 26). --}}
@php use App\Modules\Appointments\Support\VisitWords; use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta http-equiv="refresh" content="{{ $seconds }}">
    <title>{{ __('appointments.screen.title') }} · {{ $business->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; padding: 2vw; font-family: "Noto Sans Bengali", "Hind Siliguri", "SolaimanLipi", Arial, sans-serif; background: #0f172a; color: #f8fafc; display: flex; flex-direction: column; }
        header { display: flex; justify-content: space-between; align-items: baseline; gap: 2vw; font-size: clamp(18px, 2.4vw, 40px); }
        h2 { font-size: clamp(18px, 2.6vw, 44px); margin: 2vw 0 1vw; color: #cbd5e1; font-weight: 600; }
        ul { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 1.5vw; }
        li { background: #1e293b; border-radius: 1vw; padding: 1.2vw 2vw; text-align: center; min-width: 14vw; }
        .now li { background: #047857; }
        .n { display: block; font-size: clamp(48px, 9vw, 170px); font-weight: 700; line-height: 1.1; }
        .now .n { font-size: clamp(60px, 13vw, 240px); }
        .t { display: block; font-size: clamp(16px, 2vw, 34px); }
        footer { margin-top: auto; padding-top: 2vw; font-size: clamp(12px, 1.1vw, 18px); color: #94a3b8; }
        footer a { color: #cbd5e1; }
    </style>
</head>
<body>
    <header><strong>{{ $business->name }}</strong><span>{{ VisitWords::time(CarbonImmutable::now()) }}</span></header>
    <main>
        @if ($active->isNotEmpty())
            <h2>{{ __('appointments.screen.now') }}</h2>
            <ul class="now">@foreach ($active as $visit)<li><span class="n">{{ Display::number((int) $visit->serial) }}</span>@if ($names && $visit->firstName() !== '')<span class="t">{{ $visit->firstName() }}</span>@endif</li>@endforeach</ul>
        @endif
        <h2>{{ __('appointments.screen.next') }}</h2>
        @if ($waiting->isEmpty())
            <p class="t">{{ __('appointments.screen.nobody') }}</p>
        @else
            <ul>@foreach ($waiting as $visit)@php $turn = $plan->turns[(string) $visit->getKey()] ?? null; @endphp<li><span class="n">{{ Display::number((int) $visit->serial) }}</span>@if ($names && $visit->firstName() !== '')<span class="t">{{ $visit->firstName() }}</span>@endif @if ($turn)<span class="t">{{ VisitWords::wait($turn['from']) }}</span>@endif</li>@endforeach</ul>
            @if ($more > 0)<p class="t">{{ __('appointments.screen.more', ['count' => Display::number($more)]) }}</p>@endif
        @endif
    </main>
    <footer>{{ __('appointments.screen.about') }} · {{ __('appointments.screen.full') }} · <a href="{{ route('panel.appointments.screen', $names ? [] : ['names' => 1]) }}">{{ __('appointments.screen.'.($names ? 'names_off' : 'names_on')) }}</a> · <a href="{{ route('panel.appointments.index') }}">{{ __('appointments.back_to_day') }}</a></footer>
</body>
</html>
