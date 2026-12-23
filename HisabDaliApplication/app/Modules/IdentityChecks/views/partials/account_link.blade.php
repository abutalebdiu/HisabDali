{{-- M80.13 On "my account": the verified mark, with how far it is. Hidden while new checks are not taken and there is none. Added by hand (batch 22). --}}
@php $identity = App\Modules\IdentityChecks\Support\IdentityChecks::stateOf(auth()->user()); @endphp
@if ($identity !== 'none' || App\Modules\IdentityChecks\Support\IdentitySettings::get('open'))
    <li><a href="{{ route('account.verify') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-5 w-5 text-emerald-600']) <span class="flex-1">{{ __('identity_checks.link.title') }}</span><span @class(['text-xs', 'font-medium text-emerald-700' => $identity === 'verified', 'text-gray-500' => $identity !== 'verified'])>{{ __('identity_checks.link.'.$identity) }}</span></a></li>
@endif
