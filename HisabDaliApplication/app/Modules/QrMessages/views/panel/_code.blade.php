{{-- M35.04 On the page of one QR code: may people write from it? Needs $code, $may (may change it). Draws nothing for a lot. Added by hand (batch 23). --}}
@php
    use App\Modules\QrMessages\Support\QrMessageSettings; use App\Modules\QrMessages\Support\QrMessageSwitch; use App\Support\Access\Access;
    $takes = QrMessageSettings::get('enabled') && in_array($code->kind, QrMessageSwitch::KINDS, true);
@endphp
@if ($takes)
    @php $now = $code->messages === null ? 'usual' : ($code->messages ? 'on' : 'off'); $usual = __('qr_messages.switch.'.(QrMessageSwitch::usual((string) $code->business_id, $code->kind) ? 'on' : 'off')); @endphp
    <section class="card text-sm" id="messages">
        <h2 class="font-semibold">{{ __('qr_messages.switch.title') }}</h2>
        <p class="help">{{ __('qr_messages.switch.help') }}</p>
        <form method="POST" action="{{ route('panel.qr_messages.code', $code) }}" class="mt-3 space-y-2">
            @csrf
            @method('PUT')
            @foreach (['usual' => __('qr_messages.switch.usual', ['state' => $usual]), 'on' => __('qr_messages.switch.on'), 'off' => __('qr_messages.switch.off')] as $key => $label)
                <label class="flex items-center gap-3"><input type="radio" name="messages" value="{{ $key }}" class="h-4 w-4 accent-emerald-600" @checked($now === $key) @disabled(! $may)> {{ $label }}</label>
            @endforeach
            @if ($may)<button type="submit" class="btn-primary mt-2">{{ __('ui.save') }}</button><p class="help">{{ __('qr_messages.switch.going_on') }}</p>@endif
        </form>
        @if (Access::allows('core.qr.message.view'))<p class="mt-2"><a href="{{ route('panel.qr_messages.index', ['code' => $code->id, 'status' => 'all']) }}" class="btn-link !px-0">{{ __('qr_messages.switch.see') }}</a></p>@endif
    </section>
@endif
