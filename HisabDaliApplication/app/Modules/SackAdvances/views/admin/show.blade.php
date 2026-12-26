{{-- M61.04 One storage: the lenders whose licence was looked at, and all papers before. No farmer and no sum. Needs what SackAdvancePermitController::show gives. Added by hand (batch 37). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('sack_advance_permits.'.$k, $v); @endphp
<x-layouts.admin :title="$business->name">
    <p class="mb-2 text-sm"><a href="{{ route('admin.sack_advances.index') }}" class="btn-link !px-0">← {{ $w('business.back') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $business->name }}</h1>
    <p @class(['mt-2 max-w-3xl rounded-lg px-3 py-2 font-medium', 'bg-emerald-50 text-emerald-900' => $open, 'bg-gray-100 text-gray-800' => ! $open])>{{ $w('business.'.($open ? 'can' : 'cannot')) }}@if (! $platform) <span class="font-normal">{{ $w('business.platform_shut') }}</span>@endif</p>
    @if ($running > 0)<p class="mt-1 text-sm text-gray-700">{{ $w('business.running', ['n' => Display::number($running)]) }}</p>@endif
    <div class="mt-4 max-w-3xl space-y-4 text-sm">
        @foreach ($permits as $permit)<section class="card">@include('sack_advances::admin.paper')@if ($may)@include('sack_advances::admin.shut')@endif</section>@endforeach
        @if ($may)
            <details class="card" @if ($errors->hasAny(['lender_name', 'kind', 'given_by', 'number', 'issued_on', 'valid_until', 'checked_by', 'words', 'permit'])) open @endif><summary class="cursor-pointer font-medium text-indigo-700">{{ $w('business.form') }}</summary>
                <p class="mt-2 text-amber-900">{{ $w('help.sources') }}</p>
                <form method="POST" action="{{ route('admin.sack_advances.open', $business) }}" class="mt-3 space-y-3" novalidate>@csrf @include('sack_advances::admin.fields', ['platform_form' => false])
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $w('business.button') }}</button></form></details>
        @endif
        @if ($history->isNotEmpty())<section class="card"><h2 class="mb-2 font-semibold">{{ $w('business.history') }}</h2><ul class="divide-y divide-gray-100">@foreach ($history as $past)<li class="py-2">@include('sack_advances::admin.paper', ['permit' => $past])</li>@endforeach</ul></section>@endif
    </div>
</x-layouts.admin>
