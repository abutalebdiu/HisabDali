{{-- M74.05 The short form of a cost. Needs what CoachingCostController::create() gives. Works without javascript. Added by hand (batch 44). --}}
@php $w = fn (string $k, array $v = []) => __('coaching_costs.'.$k, $v); $f = fn (string $k) => $w('fields.'.$k); $title = $w('kinds.'.$kind); @endphp
<x-layouts.panel :title="$title">
    @allowed('education.coaching.cost.view')<p class="mb-2 text-sm"><a href="{{ route('panel.coaching_costs.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>@endallowed
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <form method="POST" action="{{ route('panel.coaching_costs.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="kind" value="{{ $kind }}">
        @foreach (['form', 'form_key', 'kind'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <x-form.number name="amount" :label="$f('amount')" class="!py-3 text-2xl font-semibold" required />
        @if ($kind === 'other')<x-form.select name="heading_id" :label="$f('heading_id')" :options="$headings" required />@endif
        <x-form.text name="words" :label="$f('words')" maxlength="300" :help="$w('help.words')" />
        @if ($batches !== [])@php $chosen = old('batch', $batch); @endphp<div><label for="batch" class="label">{{ $f('batch') }}</label><select id="batch" name="batch" class="input" @error('batch') aria-invalid="true" @enderror><option value="">{{ $w('whole') }}</option>@foreach ($batches as $id => $name)<option value="{{ $id }}" @selected($chosen === (string) $id)>{{ $name }}</option>@endforeach</select><p class="help">{{ $w('help.batch') }}</p>@error('batch')<p class="error">{{ $message }}</p>@enderror</div>@endif
        @include('dairy_cows::partials.radios', ['name' => 'pay', 'label' => $f('pay'), 'options' => $w('pay'), 'value' => 'now', 'required' => true])
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.select name="account_id" :label="$f('account_id')" :options="$accounts" :value="$account" />
            <x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required />
            @if ($suppliers !== [])<x-form.select name="party_id" :label="$f('party_id')" :options="$suppliers" />@endif
            <x-form.text name="who" :label="$f($suppliers === [] ? 'party_id' : 'who')" maxlength="100" />
        </div>
        <p class="help !mt-1">{{ $w('help.who') }}</p>
        <button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto sm:!px-8">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
