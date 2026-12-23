{{-- M47.01 Walk from week to week. Needs $week (Support\Week), $to (route name). Added by hand (batch 29). --}}
@php use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<div class="flex flex-wrap items-center gap-3 text-sm"><a href="{{ route($to, ['week' => $week->before]) }}" class="btn-secondary">← {{ __('free_time.week.before') }}</a><span class="font-medium">{{ __('free_time.week.range', ['from' => Display::date(CarbonImmutable::parse($week->from)), 'to' => Display::date(CarbonImmutable::parse($week->until))]) }}</span>
    @if ($week->after)<a href="{{ route($to, ['week' => $week->after]) }}" class="btn-secondary">{{ __('free_time.week.after') }} →</a>@if (! $week->isNow)<a href="{{ route($to) }}" class="btn-link">{{ __('free_time.week.now') }}</a>@endif @endif</div>
