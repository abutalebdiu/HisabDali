{{-- M19.05 On the account page: ask to be a delivery agent, or go to the work. Nothing while the service is off. Added by hand (batch 17). --}}
@php $agentLink = App\Modules\Agents\Support\AgentAccess::link(auth()->user()); @endphp
@if ($agentLink !== null)
    <li><a href="{{ route($agentLink === 'work' ? 'agent.home' : 'agent.apply') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'truck', 'class' => 'h-5 w-5 text-emerald-600']) <span class="flex-1">{{ __('agents.link.'.$agentLink) }}</span></a></li>
@endif
