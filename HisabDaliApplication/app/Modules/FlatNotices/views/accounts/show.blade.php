{{-- M50.05 One published account of a month: board, words, SMS, taking back. Needs what MonthAccountController::show() gives. Added by hand (batch 31). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('flat_notices.account.'.$k, $v); $title = $w('of_month', ['month' => $account->monthLabel()]); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.flat_notices.accounts.month', $account->ym()) }}" class="btn-link !px-0">← {{ $w('all_of_month') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-3 mt-1 text-sm text-gray-600">{{ $w('version', ['n' => Display::number($account->version)]) }} · {{ $account->stateLabel() }} · {{ $w('who', ['who' => $account->publisher?->name ?? $w('somebody'), 'date' => Display::date($account->published_at->timezone('Asia/Dhaka'))]) }}</p>
    @foreach (['form', 'reason'] as $box)@error($box)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($stale)<p class="card mb-4 max-w-2xl !border-amber-300 bg-amber-50 text-sm text-amber-900" role="status">{{ $w('stale_help') }} @if ($may)<a href="{{ route('panel.flat_notices.accounts.month', $account->ym()) }}" class="underline">{{ $w('make_new') }}</a>@endif</p>@endif
    <div class="max-w-2xl space-y-4">
        @if ($account->isPublished())<p class="flex flex-wrap gap-2"><a href="{{ route('panel.flat_notices.accounts.print', $account) }}" class="btn-primary">{{ __('flat_notices.print') }}</a>@if ($may)<a href="{{ route('panel.flat_notices.accounts.sms', $account) }}" class="btn-secondary">{{ __('flat_notices.sms.button') }}</a>@endif</p>@endif
        @if ($sent > 0)<p class="text-sm text-gray-600">{{ $w('sent', ['n' => Display::number($sent)]) }}</p>@endif
        <div>@include('flat_notices::partials.account', ['table' => 'card w-full !p-0 text-sm'])</div>
        @if ($account->isPublished())<div class="card">@include('flat_notices::partials.copy', ['id' => 'account_text', 'rows' => 12])</div>
            @if ($may)<details class="card" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ $w('withdraw') }}</summary><form method="POST" action="{{ route('panel.flat_notices.accounts.withdraw', $account) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.text name="reason" :label="__('flat_notices.fields.reason')" maxlength="200" :help="$w('withdraw_help')" required /><button type="submit" class="btn-danger">{{ $w('withdraw') }}</button></form></details>@endif
        @elseif (filled($account->close_reason))<p class="card text-sm">{{ __('flat_notices.fields.reason') }}: {{ $account->close_reason }}</p>@endif
    </div>
</x-layouts.panel>
