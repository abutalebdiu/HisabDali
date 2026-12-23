{{-- M43.03 How many pieces of an order are done and where the others are. Needs $order with pieces. Added by hand (batch 27). --}}
@php use App\Modules\LaundryWork\Support\WorkBoard; use App\Modules\LaundryWork\Support\WorkSteps; use App\Support\Display; $p = WorkBoard::progress($order); @endphp
<span class="block text-sm text-gray-700">{{ __('laundry_work.progress', ['all' => Display::number($p['all']), 'done' => Display::number($p['done'])]) }}
    @foreach ($p['by'] as $where => $n)<span @class(['ml-1 inline-block rounded-full px-2 text-xs', 'bg-amber-100 text-amber-900' => in_array($where, ['missing', 'damaged'], true), 'bg-gray-100 text-gray-700' => ! in_array($where, ['missing', 'damaged'], true)])>{{ __((in_array($where, WorkSteps::ALL, true) ? 'laundry_work.at.' : 'laundry_work.pieces.').$where) }} {{ Display::number($n) }}</span>@endforeach
</span>
