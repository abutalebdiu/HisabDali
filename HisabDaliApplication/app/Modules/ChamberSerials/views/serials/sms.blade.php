{{-- M76.01 Before the SMS goes: its words and what it takes. Needs $serial, $state. Added by hand (batch 44). --}}
@php use App\Modules\ChamberSerials\Support\SerialSms; use App\Support\Access\Access; use App\Support\Display; $w = fn (string $k, array $v = []) => __('chamber_serials.'.$k, $v); $p = $state['preview']; @endphp
<x-layouts.panel :title="$w('sms_do')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('sms_do') }}</h1><p class="mb-3 text-gray-600">{{ $serial->plain() }}</p>
    <section class="card max-w-2xl space-y-3 text-sm">
        @if ($state['body'] === null)<p>{{ $w('errors.sms_'.$state['block']) }}</p>
        @else
            <p class="rounded-lg bg-gray-50 px-3 py-2 text-base">{{ $state['body'] }}</p>
            <p class="text-base font-medium">{{ $w('sms_cost', ['segments' => Display::number($p['segments']), 'balance' => Display::number($p['balance'])]) }}</p>
            @if (! $p['enough'])<p class="text-amber-800">{{ $w('errors.sms_balance') }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ $w('sms_buy') }}</a>@endif</p>
            @elseif ($state['block'] === 'hours')<p class="text-amber-800">{{ $w('errors.sms_hours', SerialSms::hourWords()) }}</p>
            @else<form method="POST" action="{{ route('panel.chamber_serials.sms.send', $serial) }}">@csrf<button type="submit" class="btn-primary w-full sm:w-auto">{{ $w('sms_send') }}</button></form>@endif
        @endif
        <p><a href="{{ route('panel.chamber_serials.show', $serial) }}" class="underline">{{ $serial->label() }}</a></p>
    </section>
</x-layouts.panel>
