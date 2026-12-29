{{-- M74.04 What cannot be worked out for one teacher, told before the sum. Needs $row (Reckon::month), $manage. Added by hand (batch 44). --}}
@php
    use App\Support\Display; use App\Support\Access\Access; use Illuminate\Support\Facades\Route;
    $whys = array_column($row['open'], 'why');
    $days = in_array('not_written', $whys, true) && Route::has('panel.coaching_days.index') && Access::allows('education.coaching.presence.view') ? route('panel.coaching_days.index') : null;
@endphp
@if ($row['hr'])<p class="mt-1 text-sm text-amber-800">{{ __('edu_pay.open.in_hr') }}</p>@endif
@if ($row['open'] !== [])
    <ul class="mt-1 space-y-1 text-sm text-amber-800">
        @foreach ($row['open'] as $o)<li>{{ __('edu_pay.open.'.($o['why'] === 'no_rate' && $o['n'] === 0 ? 'no_rate_yet' : $o['why']), ['batch' => $o['name'], 'n' => Display::number($o['n'])]) }}</li>@endforeach
    </ul>
    @if ($manage && in_array('no_rate', $whys, true))<a href="{{ route('panel.coaching_pay.rates.create', ['teacher' => $row['teacher']->getKey()]) }}" class="btn-link !px-0 text-sm">{{ __('edu_pay.buttons.rate') }}</a>@endif
    @if ($days)<a href="{{ $days }}" class="btn-link !px-0 text-sm">{{ __('edu_pay.buttons.days') }}</a>@endif
@endif
