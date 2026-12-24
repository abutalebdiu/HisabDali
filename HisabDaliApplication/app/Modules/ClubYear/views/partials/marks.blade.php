{{-- M51.05 What everybody who reads the report has to know: the days, whether the books of the year are closed, and that nobody audited it. Needs $year, $figures, $row. Added by hand (batch 32). --}}
@php use App\Support\Display; use Illuminate\Support\Carbon; $m = fn (string $k, array $v = []) => __('club_years.'.$k, $v); $day = fn (string $d) => Display::date(Carbon::parse($d)); @endphp
<p style="margin:2px 0">{{ $m('days', ['from' => $day($year['starts_on']), 'until' => $day($year['ends_on'])]) }}@if ($figures['until'] < $year['ends_on']). {{ $m('so_far', ['date' => $day($figures['until'])]) }}@endif</p>
@if (filled($row?->registration))<p style="margin:2px 0">{{ $m('registration') }}: {{ $row->registration }}</p>@endif
@unless ($figures['closed'])<p style="margin:2px 0">{{ $m('not_closed') }}</p>@endunless
<p style="margin:2px 0">{{ $m('no_audit') }}</p>
