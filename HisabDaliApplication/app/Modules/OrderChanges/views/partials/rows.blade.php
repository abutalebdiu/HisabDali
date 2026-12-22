{{-- M17.08 What changes, line by line. Needs $change and $order. Added by hand (batch 14). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\OrderChanges\Support\OrderChanges; @endphp
<ul class="mt-2 space-y-1">
    @foreach (OrderChanges::rows($change, $order) as $row)
        <li><span class="font-medium">{{ $row['title'] }}</span>: <span class="line-through opacity-70">{{ $row['was'] }}@if ($row['was_rate'] !== $row['now_rate']) × {{ Money::show($row['was_rate']) }}@endif</span>
            → {{ $row['gone'] ? __('order_change.gone') : $row['now'] }}@if (! $row['gone'] && $row['was_rate'] !== $row['now_rate']) × {{ Money::show($row['now_rate']) }}@endif</li>
    @endforeach
</ul>
<p class="mt-2">{{ __('order_change.reasons.'.$change->reason) }}@if ($change->note): {{ $change->note }}@endif</p>
<p class="mt-1 font-semibold">{{ __('order_change.total', ['old' => Money::show($change->old_total_paisa), 'new' => Money::show($change->new_total_paisa)]) }}</p>
