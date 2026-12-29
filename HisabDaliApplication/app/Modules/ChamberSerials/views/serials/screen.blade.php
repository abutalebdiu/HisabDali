{{-- M76.01 For a TV or tablet in the waiting room: the number that is in and the next ones. Everybody reads it, so no name may ever stand here. Reads itself again without javascript. Needs $business, $place (of several chambers, or null), $sitting (or null), $seconds. Added by hand (batch 44). --}}
@php use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta http-equiv="refresh" content="{{ $seconds }}">
    <title>{{ __('chamber_serials.screen.title') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; padding: 2vw; font-family: "Noto Sans Bengali", "Hind Siliguri", "SolaimanLipi", Arial, sans-serif; background: #0f172a; color: #f8fafc; display: flex; flex-direction: column; text-align: center; }
        h1 { font-size: clamp(18px, 2.4vw, 40px); margin: 0; font-weight: 600; }
        h2 { font-size: clamp(20px, 3vw, 52px); margin: 2vw 0 1vw; color: #cbd5e1; font-weight: 600; }
        .in { font-size: clamp(110px, 30vw, 460px); font-weight: 700; line-height: 1; color: #34d399; }
        .next span { display: inline-block; background: #1e293b; border-radius: 1vw; padding: 1vw 2.5vw; margin: .5vw; font-size: clamp(36px, 7vw, 120px); font-weight: 700; }
        footer { margin-top: auto; padding-top: 2vw; font-size: clamp(12px, 1.1vw, 18px); } footer a { color: #cbd5e1; }
    </style>
</head>
<body>
    <h1>{{ $business->name }}@if ($place) · {{ $place->name }}@endif</h1>
    <main>
        <h2>{{ __('chamber_serials.screen.in') }}</h2>
        <div class="in">{{ $sitting === null || $sitting->in->isEmpty() ? '-' : $sitting->in->map(fn ($s) => Display::number($s->number))->join(', ') }}</div>
        @if ($sitting !== null && $sitting->waiting->isNotEmpty())<h2>{{ __('chamber_serials.screen.next') }}</h2><div class="next">@foreach ($sitting->waiting->take(3) as $s)<span>{{ Display::number($s->number) }}</span>@endforeach</div>@endif
    </main>
    <footer><a href="{{ route('panel.chamber_serials.index') }}">{{ __('chamber_serials.nav.index') }}</a></footer>
</body>
</html>
