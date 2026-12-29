{{-- M77.02 What a centre sets for its bills (/panel/diag_bills/settings). Needs $set. Added by hand (batch 45). --}}
<x-layouts.panel :title="__('diag_bills.nav.settings')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('diag_bills.nav.settings') }}</h1>
    @include('diag_bills::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.diag_bills.settings.keep') }}" class="card max-w-2xl space-y-5" novalidate>@csrf @method('PUT')
        <x-form.number name="less_percent" :label="__('diag_bills.fields.less_percent_max')" :value="$set['less_percent']" :decimals="0" :help="__('diag_bills.settings.less_help')" />
        <fieldset><legend class="label">{{ __('diag_bills.fields.owed') }}</legend>@foreach (__('diag_bills.settings.owed') as $k => $words)<label class="flex items-start gap-2 py-1.5"><input type="radio" name="owed" value="{{ $k }}" class="mt-0.5 h-5 w-5 text-emerald-600" @checked(old('owed', $set['owed']) === $k)> <span>{{ $words }}</span></label>@endforeach</fieldset>
        <button type="submit" class="btn-primary">{{ __('diag_bills.buttons.keep') }}</button>
    </form>
</x-layouts.panel>
