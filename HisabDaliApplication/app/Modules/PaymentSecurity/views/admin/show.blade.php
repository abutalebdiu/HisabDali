{{-- M26.09 One earlier run of the security test (admin). Needs $run. Added by hand (batch 16). --}}
@php
    use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
@endphp
<x-layouts.admin :title="__('payment_security.title')">
    <a href="{{ route('admin.payment_security.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('payment_security.title') }}</a>
    <h1 class="mb-1 mt-2 text-xl font-semibold sm:text-2xl">{{ $time($run->created_at) }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $run->source === 'command' ? __('payment_security.by_command') : ($run->runner?->name ?? '—') }} · {{ __('payment_security.result.'.($run->passed ? 'passed' : 'failed'), ['count' => Display::number($run->failed), 'all' => Display::number($run->musts)]) }}
        @if ($run->ended_at) · {{ $time($run->ended_at) }}: {{ __('payment_security.why.'.$run->ended_why) }}@elseif ($run->valid_until) · {{ __('payment_security.allowed', ['time' => $time($run->valid_until)]) }}: {{ collect(array_keys((array) $run->gateways))->map(fn ($g) => __('site.checkout.payments.'.$g.'.title'))->implode(', ') }}@endif</p>
    <section class="card">@include('payment_security::admin._findings', ['run' => $run])</section>
</x-layouts.admin>
