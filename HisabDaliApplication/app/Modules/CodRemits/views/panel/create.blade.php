{{-- M18.07 A new handing over by one carrier: tick the orders, or give the courier's own file. Needs $kind, $name, $orders, $accounts, $reasons, $max. Added by hand (batch 16). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $ticked = \App\Support\TickBox::sent('orders') ? \App\Support\TickBox::picked('orders') : null; $some = $orders->take($max); @endphp
<x-layouts.panel :title="__('cod_remit.new')">
    <a href="{{ route('panel.cod_remits.index') }}" class="btn-link !px-0">← {{ __('cod_remit.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold sm:text-2xl">{{ $name ?: __('cod_remit.kinds.'.$kind) }}</h1>
    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('cod_remit.new_help') }}</p>
    <form method="POST" action="{{ route('panel.cod_remits.store') }}" enctype="multipart/form-data" class="space-y-4" novalidate>
        @csrf
        <input type="hidden" name="carrier_kind" value="{{ $kind }}">
        <input type="hidden" name="holder_name" value="{{ $name }}">
        <section class="card grid gap-3 sm:grid-cols-3">
            <x-form.date name="remitted_on" :label="__('cod_remit.fields.remitted_on')" :value="now('Asia/Dhaka')->toDateString()" required />
            <x-form.select name="account_id" :label="__('cod_remit.fields.account_id')" :value="array_key_first($accounts)" :options="$accounts" required />
            <x-form.text name="reference" :label="__('cod_remit.fields.reference')" :help="__('cod_remit.reference_help')" maxlength="60" />
        </section>
        <section class="card">
            <label for="file" class="label">{{ __('cod_remit.fields.file') }}</label>
            <input type="file" id="file" name="file" accept=".csv,.xlsx" class="block w-full text-sm">
            <p class="help">{{ __('cod_remit.file_help') }}</p>
            @error('file')<p class="error">{{ $message }}</p>@enderror
        </section>
        <section class="card overflow-x-auto p-0">
            <h2 class="px-4 pt-4 font-semibold">{{ __('cod_remit.tick') }}</h2>
            <p class="px-4 text-sm text-gray-600">{{ __('cod_remit.tick_help') }}</p>
            {{ \App\Support\TickBox::mark('orders') }}@error('orders')<p class="error px-4">{{ $message }}</p>@enderror
            <table class="table mt-2">
                <thead><tr><th><span class="sr-only">{{ __('cod_remit.tick') }}</span></th><th>{{ __('cod_remit.order') }}</th><th>{{ __('cod_remit.buyer') }}</th><th>{{ __('cod_remit.since') }}</th><th class="text-right">{{ __('cod_remit.sums.expected') }}</th></tr></thead>
                <tbody>
                    @foreach ($some as $o)
                        <tr>
                            <td><input type="checkbox" name="orders[]" id="o_{{ $o->order_id }}" value="{{ $o->order_id }}" class="h-5 w-5" @checked($ticked === null || in_array((string) $o->order_id, $ticked, true))></td>
                            <td class="whitespace-nowrap font-mono"><label for="o_{{ $o->order_id }}">{{ $o->number }}</label>@if ($o->tracking_no)<span class="block text-xs text-gray-500">{{ $o->tracking_no }}</span>@endif</td>
                            <td>{{ $o->buyer_name }}@if (isset($reasons[$o->order_id]))<span class="block text-xs text-rose-700">{{ __('cod_remit.before', ['why' => __('cod_remit.reasons.'.$reasons[$o->order_id])]) }}</span>@endif</td>
                            <td @class(['whitespace-nowrap', 'text-rose-700' => $o->late])>{{ Display::digits($o->since->timezone('Asia/Dhaka')->format('d-m-Y')) }}</td>
                            <td class="whitespace-nowrap text-right">{{ Money::show($o->left) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
        <button type="submit" class="btn-primary">{{ __('cod_remit.next') }}</button>
    </form>
</x-layouts.panel>
