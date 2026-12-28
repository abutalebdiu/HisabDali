{{-- M65.01 Which cash is the drawer of the counter, and below what he is told. Needs $drawer, $accounts. Written by hand (batch 39). --}}
<x-layouts.panel :title="__('mfs_floats.drawer')">
    <a href="{{ route('panel.mfs_floats.index') }}" class="btn-link !px-0">← {{ __('mfs_floats.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('mfs_floats.drawer') }}</h1>
    <form method="POST" action="{{ route('panel.mfs_floats.drawer.update') }}" class="card max-w-xl space-y-4" novalidate>
        @csrf @method('PUT')
        <x-form.select name="account_id" :label="__('mfs_floats.drawer_account')" :options="$accounts" :value="$drawer->account_id" required :help="__('mfs_floats.help.drawer')" />
        <x-form.number name="low" :label="__('mfs_floats.fields.low_paisa')" :value="$drawer->low_paisa === null ? null : \App\Modules\Ledger\Support\Money::toTaka($drawer->low_paisa)" :decimals="2" :help="__('mfs_floats.help.low')" />
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.mfs_floats.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
