{{-- M63.03 The next step of a ticket as one button. Needs $ticket, $wait (the customer has to say yes first). Added by hand (batch 38). --}}
@php $next = \App\Modules\Repairs\Support\Steps::next($ticket, $wait); @endphp
@if ($next !== null)
    <form method="POST" action="{{ route('panel.repair_work.step', $ticket) }}" class="flex flex-wrap gap-2">@csrf<input type="hidden" name="step" value="{{ $ticket->step }}">
        <button type="submit" class="btn-primary">{{ __('repairs.next.'.($ticket->step === 'parts' ? 'fixing_again' : $next)) }}</button>
        @if ($ticket->step === 'fixing')<button type="submit" name="wait" value="1" class="btn-secondary">{{ __('repairs.next.parts') }}</button>@endif</form>
@elseif ($wait && in_array($ticket->state, ['planned', 'active'], true))<p class="text-sm text-amber-900">{{ __('repairs.show.waits_yes') }} {{ __('repairs.work.counter') }}</p>@endif
