{{-- M50.03 The short form of a cost. Needs what FlatCostController::create() gives. Added by hand (batch 31). --}}
@php $w = fn (string $k, array $v = []) => __('flat_costs.'.$k, $v); $f = fn (string $k) => $w('fields.'.$k); $title = $w('kinds.'.$kind); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.flat_costs.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if ($kind === 'guard' && $hasPay)<p class="card max-w-2xl">{{ $w('errors.pay') }}</p>
    @else
    @if ($kind === 'cleaning' && $hasPay)<p class="card mb-3 max-w-2xl !border-amber-200 bg-amber-50 text-sm text-amber-900">{{ $w('pay.cleaning') }}</p>@endif
    <form method="POST" action="{{ route('panel.flat_costs.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="kind" value="{{ $kind }}">
        @foreach (['form', 'form_key', 'kind'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @if ($kind === 'other')<x-form.select name="heading_id" :label="$f('heading_id')" :options="$headings" required />@else @error('heading_id')<p class="error" role="alert">{{ $message }}</p>@enderror @endif
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.number name="amount" :label="$f('amount')" class="text-lg" required />
            <x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required />
            <x-form.select name="account_id" :label="$f('account_id')" :options="$accounts" :value="$account" required />
            @include('funds::partials.pick', ['selected' => $fund])
        </div>
        <x-form.text name="words" :label="$f('words')" maxlength="300" :help="$w('help.words')" />
        @if ($works !== [])<x-form.select name="work_id" :label="$f('work_id')" :options="$works" :value="$work?->getKey()" />@endif
        @if ($suppliers !== [])<x-form.select name="party_id" :label="$f('party_id')" :options="$suppliers" />@endif
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('ui.save') }}</button>
    </form>@endif
</x-layouts.panel>
