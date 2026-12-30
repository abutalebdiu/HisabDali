{{-- M85.03 One other cost of one or several ponds. Needs $kind, $ponds, $ticked, $cycles, $payments, $payment, $parties, $today, $formKey. Added by hand (batch 47). --}}
@php use App\Modules\FishDaily\Support\PondCosts; $w = fn (string $k, array $v = []) => __('fish_daily.costs.'.$k, $v); $f = fn (string $k) => __('fish_daily.fields.'.$k); $kind = old('kind', $kind); @endphp
<x-layouts.panel :title="$w('new')">
    <a href="{{ route('panel.fish_daily.costs') }}" class="btn-link !px-0">← {{ $w('title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $w('new') }}</h1>
    @if ($ponds->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('fish_daily.care.no_ponds') }}</p>
    @else
        <form method="POST" action="{{ route('panel.fish_daily.costs.store') }}" class="card max-w-3xl space-y-4" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            @foreach (['form_key', 'form'] as $bagName)@error($bagName)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            <fieldset><legend class="label">{{ $f('kind') }}</legend><div class="grid grid-cols-2 gap-2 sm:grid-cols-3">@foreach (array_keys(PondCosts::KINDS) as $k)<label class="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-3 text-sm"><input type="radio" name="kind" value="{{ $k }}" class="h-5 w-5" @checked($kind === $k)> {{ $w('kinds.'.$k) }}</label>@endforeach</div>@error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <x-form.text name="words" :label="$f('words')" maxlength="200" :help="$w('labour_help')" />
            <div class="grid gap-4 sm:grid-cols-2">@include('fish_daily::partials.pay')<x-form.date name="done_on" :label="$f('done_on')" :value="$today" :max="$today" required /></div>
            @include('fish_daily::partials.ponds', ['ticked' => $ticked])
            @include('fish_daily::partials.of_cycle', ['alone' => true])
            <button type="submit" class="btn-primary">{{ $w('save') }}</button>
        </form>
    @endif
</x-layouts.panel>
