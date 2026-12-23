{{-- M47.04 What was agreed and written so far of a piece of work. Needs $w, $sofar in paisa. Added by hand (batch 29). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<span class="block font-semibold tabular-nums">{{ $w->percent_bp !== null ? __('free_team.percent_n', ['n' => Display::quantity($w->percent_bp / 100)]) : Money::show($w->total_paisa) }}</span><span class="text-xs text-gray-600">{{ __('free_team.works.written', ['sum' => Money::show($sofar)]) }}</span>
