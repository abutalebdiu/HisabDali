{{-- M52.04 New money lent or borrowed. Works without javascript: boxes that are not needed are simply left alone. Needs what HomeLendingController::create() gives. Added by hand (batch 32). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('home_lending.'.$k, $v); $f = fn (string $k) => $w('fields.'.$k); $back = (string) old('back', 'none'); $title = $w('new.'.$side); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.home_lending.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <form method="POST" action="{{ route('panel.home_lending.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf<input type="hidden" name="side" value="{{ $side }}"><input type="hidden" name="form_key" value="{{ $key }}">
        @foreach (['form', 'form_key', 'side'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <x-form.number name="amount" :label="$f('amount')" class="text-lg" required />
        <fieldset class="rounded-lg border border-gray-200 p-3"><legend class="px-1 font-medium">{{ $w('who') }}</legend><div class="space-y-3">
            @if ($parties !== [])<x-form.select name="party_id" :label="$w('pick')" :options="$parties" :value="$party" /><p class="text-sm text-gray-600">{{ $w('or_new') }}</p>@else @error('party_id')<p class="error">{{ $message }}</p>@enderror @endif
            <div class="grid gap-3 sm:grid-cols-2"><x-form.text name="new_name" :label="$f('new_name')" maxlength="100" /><x-form.mobile name="new_mobile" :label="$f('new_mobile')" /></div></div></fieldset>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required />
            <x-form.select name="account_id" :label="$w('account.'.$side)" :options="$accounts" :value="$account" />
        </div>
        <x-form.checkbox name="opening" :label="$w('opening_box')" :help="$w('opening_help')" />
        <fieldset class="rounded-lg border border-gray-200 p-3"><legend class="px-1 font-medium">{{ $f('back') }}</legend>
            @foreach (['none', 'once', 'parts'] as $way)<label class="flex min-h-11 items-center gap-2"><input type="radio" name="back" value="{{ $way }}" class="h-5 w-5" @checked($back === $way)> {{ $w('back_ways.'.$way) }}</label>
                @if ($way === 'once')<div class="mb-2 pl-7"><x-form.date name="return_on" :label="$f('return_on')" /></div>
                @elseif ($way === 'parts')<div class="grid gap-3 pl-7 sm:grid-cols-3"><x-form.number name="parts" :label="$f('parts')" :decimals="0" /><x-form.select name="every" :label="$f('every')" :options="$w('every')" value="monthly" /><x-form.date name="first_on" :label="$f('first_on')" /></div>@endif @endforeach
            <p class="help mt-2">{{ $w('remind_help', ['n' => Display::number(config('hisabdali.home_lending.remind_before_days', 3))]) }}</p></fieldset>
        <x-form.text name="words" :label="$f('words')" maxlength="300" />
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
