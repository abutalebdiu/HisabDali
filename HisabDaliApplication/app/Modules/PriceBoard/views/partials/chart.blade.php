{{-- M29.02 The picture of a trend, without javascript. Needs $chart (Support\Chart::of), $label (what it shows, in words). Added by hand (batch 25). --}}
<svg viewBox="0 0 {{ \App\Modules\PriceBoard\Support\Chart::WIDTH }} {{ \App\Modules\PriceBoard\Support\Chart::HEIGHT }}" class="h-auto w-full max-w-xl" role="img" aria-label="{{ $label }}">
    @foreach ($chart['grid'] as $g)
        <line x1="56" x2="350" y1="{{ $g['y'] }}" y2="{{ $g['y'] }}" stroke="#e5e7eb" stroke-width="1" />
        <text x="52" y="{{ $g['y'] + 3.5 }}" text-anchor="end" font-size="10" fill="#6b7280">{{ $g['label'] }}</text>
    @endforeach
    @foreach ($chart['dates'] as $d)<text x="{{ $d['x'] }}" y="194" text-anchor="{{ $d['anchor'] }}" font-size="10" fill="#6b7280">{{ $d['label'] }}</text>@endforeach
    @foreach ($chart['bands'] as $band)<polygon points="{{ $band }}" fill="#059669" fill-opacity="0.13" />@endforeach
    @foreach ($chart['lines'] as $line)<polyline points="{{ $line }}" fill="none" stroke="#047857" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />@endforeach
    @foreach ($chart['points'] as $p)
        <g><title>{{ $p['title'] }}</title>@if ($p['dot'])<circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="3" fill="#047857" stroke="#ffffff" stroke-width="1" />@endif<circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="7" fill="transparent" /></g>
    @endforeach
</svg>
