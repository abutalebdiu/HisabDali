{{-- M65.03 Commission that came later in one sum (/panel/mfs_commissions/received?float=…). Needs what MfsCommissionController::create gives. Added by hand (batch 39). --}}
<x-layouts.panel :title="__('mfs_commissions.received.title')">
    @include('mfs_floats::partials.nav', ['at' => 'commissions'])
    @include('mfs_commissions::partials.nav', ['at' => 'received'])
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('mfs_commissions.received.title') }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('mfs_commissions.received.help') }}</p>
    @if ($floats === [])<p class="card max-w-2xl text-gray-600">{{ __('mfs_commissions.rates.no_floats') }} <a href="{{ route('panel.mfs_floats.index') }}" class="underline">{{ __('mfs_commissions.floats') }}</a></p>
    @else
        <form method="POST" action="{{ route('panel.mfs_commissions.store') }}" class="card grid max-w-2xl gap-4 sm:grid-cols-2" novalidate>@csrf <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) && ! $errors->has('form_key') ? old('form_key') : $formKey }}">@error('form_key')<p class="error sm:col-span-2">{{ $message }}</p>@enderror
            <x-form.select name="float_id" :label="__('mfs_commissions.fields.float_id')" :options="$floats" :value="$float ?? (count($floats) === 1 ? array_key_first($floats) : null)" required />
            <x-form.number name="amount" :label="__('mfs_commissions.fields.amount')" class="text-lg" required />
            <x-form.date name="from_on" :label="__('mfs_commissions.fields.from_on')" :value="$from" :help="__('mfs_commissions.received.days_help')" required />
            <x-form.date name="to_on" :label="__('mfs_commissions.fields.to_on')" :value="$to" required />
            <x-form.date name="came_on" :label="__('mfs_commissions.fields.came_on')" :value="$today" required />
            <x-form.select name="account_id" :label="__('mfs_commissions.fields.account_id')" :options="$accounts" :help="__('mfs_commissions.received.into_help')" />
            @if ($errors->has('again') || old('again'))<div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm sm:col-span-2">@error('again')<p role="alert">{{ $message }}</p>@enderror<x-form.checkbox name="again" :label="__('mfs_commissions.fields.again')" /></div>@endif
            <div class="sm:col-span-2"><button type="submit" class="btn-primary py-3">{{ __('ui.save') }}</button> <a href="{{ route('panel.mfs_commissions.index') }}" class="btn-secondary py-3">{{ __('ui.cancel') }}</a></div>
        </form>
    @endif
</x-layouts.panel>
