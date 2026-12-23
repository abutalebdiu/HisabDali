{{-- M43.05 On the page of an order (laundry_orders): its claims. Needs $order. Added by hand (batch 27). --}}
@allowed('service.laundry.claim.view')
    @php $claims = \App\Modules\LaundryClaims\Support\Claims::ofOrder($order); @endphp
    @if ($claims->isNotEmpty())
        <section class="card"><h2 class="font-semibold">{{ __('laundry_claims.title') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($claims as $claim)<li class="flex justify-between gap-3 py-2"><a href="{{ route('panel.laundry_claims.show', $claim) }}" class="underline">{{ $claim->what() }}</a><span class="text-gray-700">{{ __('laundry_claims.kinds.'.$claim->kind) }} · {{ __('laundry_claims.states.'.$claim->state) }}</span></li>@endforeach</ul></section>
    @endif
@endallowed
