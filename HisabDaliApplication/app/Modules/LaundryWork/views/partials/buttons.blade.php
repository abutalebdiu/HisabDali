{{-- M43.03 The next press for a whole order, one button each. Needs $order with pieces, $steps, $to (board or show). Added by hand (batch 27). --}}
@php
    use App\Modules\LaundryWork\Support\WorkSteps;
    $next = WorkSteps::next($order->pieces, $steps);
    $presses = $next === null ? [] : array_unique([$next, WorkSteps::READY]);
@endphp
<div class="flex flex-wrap items-center gap-2 print:hidden">
    @foreach ($presses as $i => $step)
        <form method="POST" action="{{ route('panel.laundry_work.step', $order) }}">@csrf<input type="hidden" name="to" value="{{ $to }}"><button type="submit" name="step" value="{{ $step }}" class="{{ $i === 0 ? 'btn-primary' : 'btn-secondary' }}">{{ __('laundry_work.press.'.$step) }}<span class="sr-only">: {{ $order->number() }}</span></button></form>
    @endforeach
    @if ($order->state === 'ready')<a href="{{ route('panel.laundry_work.give', $order) }}" class="btn-primary">{{ __('laundry_work.give.go') }}<span class="sr-only">: {{ $order->number() }}</span></a>@endif
</div>
