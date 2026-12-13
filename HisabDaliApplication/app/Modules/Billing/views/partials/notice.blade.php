{{--
    M32.10 Panel notice of this business's trial and fee, for the panel
    layout (in place of today's trial line; see the batch report). Shows
    nothing while the fee system is off. Added by hand.

    @include('billing::partials.notice', ['business' => $business])
--}}
@php
    $notice = \App\Modules\Billing\Support\Subscriptions::notice($business);
    $tones = [
        'info' => 'bg-sky-50 border-sky-200 text-sky-900',
        'warn' => 'bg-amber-50 border-amber-200 text-amber-900',
        'stop' => 'bg-red-50 border-red-200 text-red-900',
    ];
@endphp

@if ($notice)
    <div class="border-b px-4 py-2 text-sm flex flex-wrap items-center gap-x-3 {{ $tones[$notice['tone']] ?? $tones['info'] }}" role="status">
        <span>{{ $notice['text'] }}</span>
        @if (\Illuminate\Support\Facades\Route::has('panel.subscription.show'))
            <a href="{{ route('panel.subscription.show') }}" class="font-medium underline">{{ __('billing.details') }}</a>
        @endif
    </div>
@endif
