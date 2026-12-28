{{-- M65.04 Buying recharge balance, and what was bought (/panel/mfs_recharges/loads?company=…). Needs what MfsRechargeController::loads gives. Added by hand (batch 39). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $en = app()->getLocale() === 'en'; @endphp
<x-layouts.panel :title="__('mfs_recharges.loads.title')">
    @include('mfs_floats::partials.nav', ['at' => 'recharges'])
    @include('mfs_recharges::partials.nav', ['at' => 'loads'])
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('mfs_recharges.loads.title') }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('mfs_recharges.loads.help') }}</p>
    @if ($floats === [])<p class="card mb-4 max-w-2xl text-gray-600">{{ __('mfs_recharges.none') }} @allowed('commerce.mfs_agent.float.manage')<a href="{{ route('panel.mfs_floats.create') }}" class="underline">{{ __('mfs_recharges.add_float') }}</a>@endallowed</p>
    @else
        <form method="POST" action="{{ route('panel.mfs_recharges.loads.store') }}" class="card mb-4 grid max-w-2xl gap-4 sm:grid-cols-2" novalidate>@csrf <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) && ! $errors->has('form_key') ? old('form_key') : $formKey }}">@error('form_key')<p class="error sm:col-span-2">{{ $message }}</p>@enderror
            <x-form.select name="float_id" :label="__('mfs_recharges.fields.float_id')" :options="$floats" :value="$float ?? (count($floats) === 1 ? array_key_first($floats) : null)" required />
            <x-form.select name="account_id" :label="__('mfs_recharges.fields.account_id')" :options="$accounts" :value="$account" required />
            <x-form.number name="paid" :label="__('mfs_recharges.fields.paid')" class="py-3 text-xl" required />
            <x-form.number name="got" :label="__('mfs_recharges.fields.got')" class="py-3 text-xl" required />
            <x-form.date name="day" :label="__('mfs_recharges.fields.day')" :value="$today" required />
            <div class="sm:col-span-2">@include('mfs_floats::partials.sure')</div>
            <div class="sm:col-span-2"><button type="submit" class="btn-primary py-3">{{ __('mfs_recharges.loads.save') }}</button></div>
        </form>
    @endif
    @if ($loads->isNotEmpty())
        <section class="card max-w-2xl"><h2 class="font-semibold">{{ __('mfs_recharges.loads.list') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($loads as $l)
                <li class="flex items-start justify-between gap-3 py-2"><span class="min-w-0"><span class="block font-medium">{{ Display::date($l->day) }} · {{ $l->float->name }}</span><span class="block text-gray-600">{{ __('mfs_recharges.loads.from', ['where' => $en ? ($l->account->name_en ?: $l->account->name_bn) : $l->account->name_bn]) }}</span>
                    @if ($l->stands() && $mayUndo)@include('mfs_commissions::partials.undo', ['action' => route('panel.mfs_recharges.loads.undo', $l)])@endif</span>
                    <span class="shrink-0 text-right"><span @class(['tabular-nums', 'text-gray-400 line-through' => ! $l->stands()])>{{ $earns || (string) $l->created_by === (string) auth()->id() ? __('mfs_recharges.loads.row', ['paid' => Money::show($l->paid_paisa), 'got' => Money::show($l->got_paisa)]) : __('mfs_recharges.loads.row_got', ['got' => Money::show($l->got_paisa)]) }}</span>@if ($l->stands())@if ($earns && $l->top() > 0)<span class="block text-emerald-700">{{ __('mfs_recharges.loads.top', ['sum' => Money::show($l->top())]) }}</span>@endif @else<span class="block text-red-700">{{ __('mfs_commissions.undo.undone') }}</span>@endif</span></li>
            @endforeach</ul></section>
    @endif
</x-layouts.panel>
