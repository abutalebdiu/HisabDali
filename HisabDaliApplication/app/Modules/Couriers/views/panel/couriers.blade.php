{{-- M19.04 The courier companies and the seller's own accounts with them (/panel/seller/couriers). A saved key is never shown. Needs $couriers, $accounts (by courier id). Added by hand (batch 17). --}}
@php
    use App\Modules\Couriers\Support\Couriers; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('commerce.seller.delivery.update');
    $taka = fn (?int $v) => $v === null ? '—' : '৳'.Display::number($v);
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
@endphp
<x-layouts.panel :title="__('parcel.account.title')">
    <a href="{{ route('panel.parcels.index') }}" class="btn-link !px-0">← {{ __('parcel.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold sm:text-2xl">{{ __('parcel.account.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('parcel.account.intro') }}</p>
    @if ($couriers->isEmpty())<p class="card text-gray-600">{{ __('parcel.account.empty') }}</p>@endif
    <div class="space-y-4">
        @foreach ($couriers as $courier)
            @php $driver = Couriers::driverClass($courier); $account = $accounts->get($courier->id); @endphp
            <section id="{{ $courier->key }}" class="card scroll-mt-24 text-sm">
                <h2 class="text-base font-semibold">{{ $courier->label() }}@if ($courier->phone) <span class="text-sm font-normal text-gray-500">{{ Display::digits($courier->phone) }}</span>@endif</h2>
                <dl class="mt-2 grid gap-2 sm:grid-cols-4">
                    @foreach (['charge_district' => 'district', 'charge_division' => 'division', 'charge_country' => 'country'] as $column => $tier)<div><dt class="text-gray-500">{{ __('parcel.account.tiers.'.$tier) }}</dt><dd>{{ $taka($courier->{$column}) }}</dd></div>@endforeach
                    <div><dt class="text-gray-500">{{ __('parcel.account.max_kg') }}</dt><dd>{{ $courier->max_kg ? Display::number($courier->max_kg) : '—' }}</dd></div>
                </dl>
                @if ($driver === null)
                    <p class="mt-2 text-gray-600">{{ __('parcel.account.by_hand') }}</p>
                @else
                    @if ($account?->checked_at)<p @class(['mt-2', 'text-emerald-800' => $account->check_ok, 'text-rose-800' => ! $account->check_ok])>{{ $account->check_ok ? __('parcel.account.good', ['time' => $time($account->checked_at)]) : $account->check_note.' ('.$time($account->checked_at).')' }}</p>@endif
                    @if ($may)
                        <details class="mt-3" @if ($errors->has($courier->key.'.*') || $account) open @endif>
                            <summary class="btn-link !px-0 cursor-pointer">{{ __('parcel.account.own') }}</summary>
                            <form method="POST" action="{{ route('panel.seller_couriers.save', $courier) }}" class="mt-3 space-y-3" novalidate autocomplete="off">
                                @csrf
                                @method('PUT')
                                <p class="help">{{ __('parcel.account.keys_help') }}</p>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    @foreach ($driver::fields() as $field => $secret)
                                        <div>
                                            <label for="{{ $courier->key }}_{{ $field }}" class="label">{{ __('parcel.account.keys.'.$field) }}@if ($account?->secret($field)) <span class="font-normal text-emerald-800">({{ __('parcel.account.key_there') }})</span>@endif</label>
                                            <input id="{{ $courier->key }}_{{ $field }}" type="{{ $secret ? 'password' : 'text' }}" name="keys[{{ $field }}]" maxlength="500" class="input font-mono" autocomplete="{{ $secret ? 'new-password' : 'off' }}">
                                        </div>
                                    @endforeach
                                </div>
                                @error('keys.*')<p class="error">{{ $message }}</p>@enderror
                                <x-form.checkbox name="enabled" id="{{ $courier->key }}_enabled" :label="__('parcel.account.enabled')" :checked="(bool) $account?->enabled" />
                                @error($courier->key.'.enabled')<p class="error">{{ $message }}</p>@enderror
                                @if ($driver::hasSandbox())<x-form.checkbox name="sandbox" id="{{ $courier->key }}_sandbox" :label="__('parcel.account.sandbox')" :checked="(bool) $account?->sandbox" :help="__('parcel.account.sandbox_help')" />@endif
                                <x-form.checkbox name="auto_finish" id="{{ $courier->key }}_auto" :label="__('parcel.account.auto_finish')" :checked="(bool) $account?->auto_finish" :help="__('parcel.account.auto_help')" />
                                <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
                            </form>
                            @if ($account)
                                <div class="mt-4 space-y-2 border-t border-gray-200 pt-3">
                                    <p>{{ __('parcel.account.notice') }}</p>
                                    <p class="break-all rounded bg-gray-50 px-3 py-2 font-mono text-xs" translate="no">{{ route('courier.notice', $account->notice_key) }}</p>
                                    <div class="flex flex-wrap gap-2">
                                        <form method="POST" action="{{ route('panel.seller_couriers.check', $courier) }}">@csrf<button type="submit" class="btn-secondary">{{ __('parcel.account.check') }}</button></form>
                                        <form method="POST" action="{{ route('panel.seller_couriers.forget', $courier) }}" onsubmit="return confirm(@js(__('parcel.account.forget_sure')))">@csrf @method('DELETE')<button type="submit" class="btn-danger">{{ __('parcel.account.forget') }}</button></form>
                                    </div>
                                </div>
                            @endif
                        </details>
                    @endif
                @endif
            </section>
        @endforeach
    </div>
</x-layouts.panel>
