{{-- M81.16 What a renewal changes: before and now. Needs $difference (key => [old, new]). Added by hand (batch 48). --}}
@php use App\Modules\ServicePlans\Support\ContractWords; $say = fn ($key, $v) => implode(', ', (array) ContractWords::value($key, $v)); @endphp
@if ($difference === [])<p class="text-sm text-gray-700">{{ __('service_contracts.renew.same') }}</p>
@else
    <h2 class="font-semibold text-gray-900">{{ __('service_contracts.renew.changed') }}</h2>
    <ul class="mt-2 space-y-2 text-sm">@foreach ($difference as $key => [$old, $new])<li class="rounded-lg bg-amber-50 px-3 py-2"><span class="block font-medium text-gray-900">{{ __('service_contracts.terms.'.$key) }}</span><span class="block text-gray-600">{{ __('service_contracts.renew.was') }}: {{ $say($key, $old) }}</span><span class="block text-gray-900">{{ __('service_contracts.renew.now') }}: <b>{{ $say($key, $new) }}</b></span></li>@endforeach</ul>
@endif
