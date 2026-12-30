{{-- M80.18 Open or shut, as a small mark. Needs $on. Added by hand (batch 48). --}}
<span @class(['ml-1 inline-block rounded-full px-2 py-0.5 text-xs font-normal', 'bg-emerald-50 text-emerald-800' => $on, 'bg-gray-100 text-gray-700' => ! $on])>{{ __('safe_deals_admin.state.'.($on ? 'open' : 'shut')) }}</span>
