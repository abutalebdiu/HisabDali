{{--
    M68.05 Things are asked for on the telephone (/panel/gear_hires/create?out=…&back=…&party=…):
    the days first, so that the page can say how many are free, then who, what and money now.
    Works without a script. Needs what GearHireController::create gives. Added by hand (batch 41).
--}}
@php use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable; $keep = array_filter(['out' => $out, 'back' => $back]); $who = $party ? ['party' => $party->getKey()] : []; @endphp
<x-layouts.panel :title="__('gear_hires.new')">
    <a href="{{ route('panel.gear_hires.index') }}" class="btn-link !px-0">← {{ __('gear_hires.title') }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('gear_hires.new') }}</h1>
    @if ($gears->isEmpty())<p class="card max-w-2xl">{{ __('gear_hires.form.no_gears') }} @if (Access::allows('service.events.gear.manage'))<a href="{{ route('panel.event_gears.create') }}" class="btn-link">{{ __('ui.add_new', ['item' => __('event_gears.singular')]) }}</a>@endif</p>
    @else
    <form method="GET" action="{{ route('panel.gear_hires.create') }}" class="card mb-4 max-w-3xl">@foreach ($who as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <h2 class="mb-2 font-semibold">{{ __('gear_hires.form.when') }}</h2>
        <div class="grid grid-cols-2 gap-3"><div><label for="ask_out" class="label">{{ __('gear_hires.fields.out_on') }}</label><input type="date" id="ask_out" name="out" value="{{ $out }}" class="input" required></div><div><label for="ask_back" class="label">{{ __('gear_hires.fields.back_on') }}</label><input type="date" id="ask_back" name="back" value="{{ $back }}" class="input" required></div></div>
        @if ($out && $back && ! $ready)<p class="error">{{ __('gear_hires.errors.day_back') }}</p>@endif
        <button type="submit" @class(['mt-3', 'btn-primary' => ! $ready, 'btn-secondary' => $ready])>{{ __('gear_hires.form.ask') }}</button></form>
    @if ($ready)
    <section class="card mb-4 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('gear_hires.form.customer') }}</h2>
        @if ($party)<p class="font-medium">{{ $party->name }} <a href="{{ route('panel.gear_hires.create', $keep) }}" class="ml-2 text-sm font-normal underline">{{ __('gear_hires.form.other') }}</a></p>
        @else
            <form method="GET" action="{{ route('panel.gear_hires.create') }}" class="flex items-end gap-2" role="search">@foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<div class="min-w-0 flex-1"><label for="find_q" class="label">{{ __('gear_hires.form.find') }}</label><input type="search" id="find_q" name="q" value="{{ $words }}" maxlength="60" class="input"></div><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
            @if ($found === [])<p class="mt-2 text-sm text-gray-600">{{ __('gear_hires.form.nobody') }}</p>
            @elseif ($found)<ul class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-200">@foreach ($found as $id => $label)<li><a href="{{ route('panel.gear_hires.create', $keep + ['party' => $id]) }}" class="block px-3 py-3 hover:bg-gray-50">{{ $label }}</a></li>@endforeach</ul>@endif
        @endif
    </section>
    <form method="POST" action="{{ route('panel.gear_hires.store') }}" class="max-w-3xl" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="out_on" value="{{ $out }}"><input type="hidden" name="back_on" value="{{ $back }}">
        @if ($party)<input type="hidden" name="party_id" value="{{ $party->getKey() }}">
        @else<section class="card mb-4"><div class="grid gap-3 sm:grid-cols-2"><x-form.text name="name" :label="__('gear_hires.fields.name')" :value="$name" maxlength="100" required /><x-form.mobile name="mobile" :label="__('gear_hires.fields.mobile')" :value="$mobile" /></div>
            @if ($errors->has('same_person') || old('same_person'))<div class="mt-2"><x-form.checkbox name="same_person" :label="__('gear_hires.form.same')" /></div>@endif</section>@endif
        @foreach (['out_on', 'back_on'] as $f) @error($f)<p class="alert-error">{{ $message }}</p>@enderror @endforeach
        <section class="card mb-4"><h2 class="mb-1 font-semibold">{{ __('gear_hires.form.what') }}</h2><p class="text-sm text-gray-600">{{ Display::date(CarbonImmutable::parse($out)) }} → {{ Display::date(CarbonImmutable::parse($back)) }}</p>
            <div class="my-2 max-w-[12rem]"><x-form.number name="days" :label="__('gear_hires.fields.days')" :value="$days" :decimals="0" :help="__('gear_hires.form.days_help')" /></div>
            @include('gear_hires::partials.things')</section>
        <section class="card mb-4">@include('gear_hires::partials.more')</section>
        <section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('gear_hires.form.money') }}</h2>
            <div class="grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('gear_hires.fields.paid')" /><x-form.number name="deposit" :label="__('gear_hires.fields.deposit')" /></div>
            <div class="mt-3"><x-form.select name="account_id" :label="__('gear_hires.fields.account_id')" :options="$accounts" :value="$cash" /></div><p class="help">{{ __('gear_hires.form.money_help') }}</p></section>
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('gear_hires.form.save') }}</button>
    </form>
    @endif
    @endif
</x-layouts.panel>
