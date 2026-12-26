{{-- M63.05 On the page of a sale: to its instalments, or to make some of what is open. Needs $sale, $open. Shown only while M63 is on (Sales includes it). Added by hand (batch 38). --}}
@php $plan = $sale->party_id === null ? null : \App\Modules\SalePlans\Models\SalePlan::query()->where('voucher_id', $sale->getKey())->first(); @endphp
@if ($plan !== null)@if (\App\Support\Access\Access::allows('commerce.phone_shop.plan.view'))<section class="card"><a href="{{ route('panel.sale_plans.show', $plan) }}" class="btn-secondary w-full justify-center">{{ __('sale_plans.on_sale.see') }}</a></section>@endif
@elseif ($sale->party_id && $open > 0 && ! $sale->isReversed() && \App\Support\Access\Access::allows('commerce.phone_shop.plan.manage'))<section class="card"><a href="{{ route('panel.sale_plans.create', ['sale' => $sale->getKey()]) }}" class="btn-secondary w-full justify-center">{{ __('sale_plans.on_sale.make') }}</a></section>
@endif
