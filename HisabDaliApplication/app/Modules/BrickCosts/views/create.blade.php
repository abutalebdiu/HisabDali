{{-- M72.02 One cost of the kiln. Needs $options (seasons), $season, $kind, $lots, $lot, $accounts, $account, $suppliers, $today, $key. Works without javascript. Added by hand (batch 42). --}}
@php use App\Modules\BrickCosts\Support\Costs; $f = fn (string $k) => __('brick_costs.fields.'.$k); $words = fn (string $group, array $keys) => collect($keys)->mapWithKeys(fn ($k) => [$k => __('brick_costs.'.$group.'.'.$k)])->all(); @endphp
<x-layouts.panel :title="__('brick_costs.new')">
    @allowed('commerce.brick.cost.view')<a href="{{ route('panel.brick_costs.index', array_filter(['season' => $season?->operation_id])) }}" class="btn-link !px-0">← {{ __('brick_costs.title') }}</a>@endallowed
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('brick_costs.new') }}</h1>
    @if ($season === null)@include('brick_costs::partials.no_season')
    @else
        <form method="POST" action="{{ route('panel.brick_costs.store') }}" enctype="multipart/form-data" class="card max-w-2xl space-y-5" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ $key }}">
            @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
            @include('dairy_cows::partials.radios', ['name' => 'kind', 'label' => $f('kind'), 'options' => $words('kinds', array_keys(Costs::KINDS)), 'value' => $kind, 'required' => true])
            <x-form.number name="sum" :label="$f('sum')" :decimals="2" class="!py-3 text-2xl font-semibold" required />
            <div class="grid grid-cols-2 gap-3"><x-form.number name="qty" :label="$f('qty')" :decimals="3" /><x-form.select name="unit" :label="$f('unit')" :options="$words('units', Costs::UNITS)" /></div>
            <p class="help !mt-1">{{ __('brick_costs.help.qty') }}</p>
            @include('dairy_cows::partials.radios', ['name' => 'pay', 'label' => $f('pay'), 'options' => __('brick_costs.pay'), 'value' => 'now', 'required' => true])
            <x-form.select name="account_id" :label="$f('account_id')" :options="$accounts" :value="$account" />
            <div class="grid gap-3 sm:grid-cols-2">@if ($suppliers !== [])<x-form.select name="party_id" :label="$f('party_id')" :options="$suppliers" />@endif<x-form.text name="who" :label="$suppliers === [] ? $f('party_id') : $f('who')" maxlength="100" /></div>
            <p class="help !mt-1">{{ __('brick_costs.help.who') }}</p>
            <x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required />
            <div class="grid gap-3 sm:grid-cols-2"><x-form.select name="season" :label="$f('season')" :options="$options" :value="$season->operation_id" required />@if ($lots !== [])<x-form.select name="lot" :label="$f('lot')" :options="$lots" :value="$lot" :help="__('brick_costs.help.lot')" />@endif</div>
            <x-form.text name="words" :label="$f('words')" maxlength="300" />
            <div><label class="label" for="photo">{{ $f('photo') }}</label><input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="input"><p class="help">{{ __('brick_costs.help.photo') }}</p>@error('photo')<p class="error">{{ $message }}</p>@enderror</div>
            <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ __('ui.save') }}</button><button type="submit" name="more" value="1" class="btn-secondary">{{ __('brick_costs.more') }}</button></div>
        </form>
        <p class="help mt-3 max-w-2xl">{{ __('brick_costs.help.one_way') }} <a class="underline" href="{{ route('panel.brick_costs.use', ['season' => $season->operation_id]) }}">{{ __('brick_costs.use.title') }}</a></p><p class="help max-w-2xl">{{ __('brick_costs.help.wages') }}</p>
    @endif
</x-layouts.panel>
