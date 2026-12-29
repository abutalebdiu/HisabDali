{{-- M74.03 Under the sheet: what the signs mean, how many lessons there were. Needs $count. Added by hand (batch 44). --}}
@php use App\Support\Display; $n = fn (string $k) => Display::number($count[$k]); @endphp
<p>{{ implode(', ', array_filter([__('edu_days.sheet.count', ['planned' => $n('planned'), 'held' => $n('held'), 'missed' => $n('missed')]), $count['extra'] > 0 ? __('edu_days.sheet.count_extra', ['n' => $n('extra')]) : null, $count['open'] > 0 ? __('edu_days.sheet.count_open', ['n' => $n('open')]) : null])) }}</p>
<p>{{ __('edu_days.sheet.legend') }}: @foreach (['present', 'late', 'absent', 'told'] as $k){{ __('edu_days.marks.'.$k) }} {{ __('edu_days.states.'.$k) }}{{ $loop->last ? '' : ', ' }}@endforeach</p>
<p>{{ __('edu_days.sheet.help') }}</p>
