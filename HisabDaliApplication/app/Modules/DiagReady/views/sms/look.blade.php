{{-- M77.05 Before the SMS goes: its words and what it takes; while none can go, why, and the text to copy. Needs $bill, $state, $text (null = nothing waits to be collected). Added by hand (batch 45). --}}
@php use App\Modules\DiagReady\Support\PaperSms; use App\Support\Access\Access; use App\Support\Display; $w = fn (string $k, array $v = []) => __('diag_ready.'.$k, $v); $p = $state['preview']; @endphp
<x-layouts.panel :title="$w('message.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('message.title') }}</h1><p class="mb-3 text-gray-600">{{ $bill->label() }}</p>
    <section class="card max-w-2xl space-y-3 text-sm">
        @error('sms')<p class="error" role="alert">{{ $message }}</p>@enderror
        @if ($state['body'] === null)<p>{{ $w('errors.sms_'.$state['block']) }}</p>
            @if ($text !== null)<p class="select-all rounded-lg bg-gray-50 px-3 py-2 text-base">{{ $text }}</p><p class="text-gray-600">{{ $w('message.copy') }}</p>@endif
        @else
            <p class="select-all rounded-lg bg-gray-50 px-3 py-2 text-base">{{ $state['body'] }}</p>
            <p class="text-base font-medium">{{ $w('message.cost', ['segments' => Display::number($p['segments']), 'balance' => Display::number($p['balance'])]) }}</p>
            @if (! $p['enough'])<p class="text-amber-800">{{ $w('errors.sms_balance') }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ $w('message.buy') }}</a>@endif</p><p class="text-gray-600">{{ $w('message.copy') }}</p>
            @elseif ($state['block'] === 'hours')<p class="text-amber-800">{{ $w('errors.sms_hours', PaperSms::hourWords()) }}</p>
            @else<form method="POST" action="{{ route('panel.diag_ready.sms.send', $bill) }}">@csrf<button type="submit" class="btn-primary w-full sm:w-auto">{{ $w('message.send') }}</button></form>@endif
        @endif
        <p><a href="{{ route('panel.diag_ready.index', ['n' => $bill->number]) }}" class="underline">{{ $bill->label() }}</a></p>
    </section>
</x-layouts.panel>
