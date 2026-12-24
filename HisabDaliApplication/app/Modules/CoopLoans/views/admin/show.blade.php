{{-- M49.03 One association: may it lend, on which paper, and all papers before. No member and no sum. Needs what CoopLoanPermitController::show gives. Added by hand (batch 30). --}}
@php use App\Support\Display; use Carbon\CarbonImmutable; $w = fn (string $k, array $v = []) => __('coop_loan_permits.'.$k, $v); @endphp
<x-layouts.admin :title="$business->name">
    <p class="mb-2 text-sm"><a href="{{ route('admin.coop_loans.index') }}" class="btn-link !px-0">← {{ $w('business.back') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $business->name }}</h1>
    <p @class(['mt-2 max-w-3xl rounded-lg px-3 py-2 font-medium', 'bg-emerald-50 text-emerald-900' => $open, 'bg-gray-100 text-gray-800' => ! $open])>{{ $w('business.'.($open ? 'can' : 'cannot')) }}@if (! $platform) <span class="font-normal">{{ $w('business.platform_shut') }}</span>@endif</p>
    <p class="mt-2 text-sm text-gray-700">@if ($set['kind']){{ $w('business.says') }}: {{ __('coop_members.kinds.'.$set['kind']) }}@if ($set['reg_number']), {{ $w('business.says_reg', ['number' => $set['reg_number'], 'day' => $set['reg_on'] ? Display::date(CarbonImmutable::parse($set['reg_on'])) : '—']) }}@endif @if ($set['licence_words']), {{ $set['licence_words'] }}@endif @else{{ $w('business.says_nothing') }}@endif</p>
    @if ($running > 0)<p class="mt-1 text-sm text-gray-700">{{ $w('business.loans', ['n' => Display::number($running)]) }}</p>@endif
    <div class="mt-4 max-w-3xl space-y-4 text-sm">
        @if ($permit)<section class="card">@include('coop_loans::admin.paper')@if ($may)@include('coop_loans::admin.shut')@endif</section>@endif
        @if ($may)
            <details class="card" @if ($errors->hasAny(['kind', 'given_by', 'number', 'issued_on', 'valid_until', 'checked_by', 'words', 'permit'])) open @endif><summary class="cursor-pointer font-medium text-indigo-700">{{ $w($permit ? 'business.form_new' : 'business.form') }}</summary>
                <p class="mt-2 text-amber-900">{{ $w('help.sources') }}</p>
                <form method="POST" action="{{ route('admin.coop_loans.open', $business) }}" class="mt-3 space-y-3" novalidate>@csrf @include('coop_loans::admin.fields', ['platform_form' => false])
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $w('business.button') }}</button></form></details>
        @endif
        @php $old = $history->filter(fn ($p) => $p->shut_at !== null); @endphp
        @if ($old->isNotEmpty())<section class="card"><h2 class="mb-2 font-semibold">{{ $w('business.history') }}</h2><ul class="divide-y divide-gray-100">@foreach ($old as $past)<li class="py-2">@include('coop_loans::admin.paper', ['permit' => $past])</li>@endforeach</ul></section>@endif
    </div>
</x-layouts.admin>
