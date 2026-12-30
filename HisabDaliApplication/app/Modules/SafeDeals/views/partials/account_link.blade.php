{{-- M80.18 On "my account": safe deals, while they are open or for whoever has one. Added by hand (batch 48). --}}
@if (App\Modules\SafeDeals\Support\SafeDealGate::open() || App\Modules\SafeDeals\Models\SafeDeal::query()->ofPerson(auth()->user())->exists())
<li><a href="{{ route('account.safe_deals.index') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-5 w-5 text-violet-600']) <span class="flex-1">{{ __('safe_deals.title') }}</span></a></li>
@endif
