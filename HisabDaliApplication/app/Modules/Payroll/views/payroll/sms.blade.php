{{-- M79.07 Telling them by SMS: who, what it says, what it costs; sent only when pressed. Needs $run, $plan. Added by hand (batch 19). --}}
@php use App\Support\Access\Access; use App\Support\Display; $p = $plan['preview']; @endphp
<x-layouts.panel :title="__('payroll.sms.title')">
    <a href="{{ route('panel.payroll.show', $run) }}" class="btn-link !px-0">← {{ $run->title() }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('payroll.sms.title') }}: {{ $run->title() }}</h1>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('payroll.sms.help') }}</p>
    @foreach (['sms', 'run'] as $field) @error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach
    <section class="card max-w-3xl space-y-3 text-sm">
        @if ($plan['ready'] === [])
            <p>{{ __('payroll.sms.nobody') }}</p>
        @else
            <p class="text-gray-500">{{ __('payroll.sms.example') }}:</p><p class="rounded-lg bg-gray-50 px-3 py-2">{{ $plan['ready'][0]['body'] }}</p>
            <p class="font-medium">{{ __('payroll.sms.cost', ['count' => Display::number($p['count']), 'segments' => Display::number($p['segments']), 'balance' => Display::number($p['balance'])]) }}</p>
            <p class="text-gray-600">{{ collect($plan['ready'])->map(fn ($r) => $r['line']->name)->join(', ') }}</p>
        @endif
        @if ($plan['more'] > 0)<p>{{ __('payroll.sms.more', ['count' => Display::number($plan['more'])]) }}</p>@endif
        @if ($plan['sent'] > 0)<p>{{ __('payroll.sms.sent', ['count' => Display::number($plan['sent'])]) }}</p>@endif
        @if ($plan['without'] !== [])<p class="text-amber-800">{{ __('payroll.sms.without', ['names' => implode(', ', $plan['without'])]) }}</p>@endif
        @if ($plan['ready'] !== [])
            @if ($p['enough'])<form method="POST" action="{{ route('panel.payroll.sms.send', $run) }}">@csrf<button type="submit" class="btn-primary">{{ __('payroll.sms.send') }}</button></form>
            @else<p class="text-amber-800">{{ __('payroll.sms.not_enough') }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ __('payroll.sms.buy') }}</a>@endif</p>@endif
        @endif
    </section>
</x-layouts.panel>
