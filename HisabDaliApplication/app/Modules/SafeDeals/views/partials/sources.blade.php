{{-- M80.18 What is known of the law about keeping other people's money, with its sources; a lawyer checks it. Added by hand (batch 48). --}}
@php use App\Modules\SafeDeals\Support\SafeDealGate; @endphp
<p>{{ __('safe_deals_admin.law.act') }} <a href="{{ SafeDealGate::ACT }}" class="underline" target="_blank" rel="noopener noreferrer">{{ __('safe_deals_admin.law.act_link') }}</a></p>
<p class="mt-1">{{ __('safe_deals_admin.law.circular') }} <a href="{{ SafeDealGate::CIRCULAR }}" class="underline" target="_blank" rel="noopener noreferrer">{{ __('safe_deals_admin.law.circular_link') }}</a></p>
<p class="mt-1">{{ __('safe_deals_admin.law.commerce') }}</p>
<p class="mt-1 font-medium">{{ __('safe_deals_admin.law.so') }}</p>
<p class="mt-1">{{ __('safe_deals_admin.law.check') }}</p>
