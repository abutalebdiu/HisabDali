{{-- M81.16 The way to the own membership of services, in the list of the account page; only while one can be bought, or this person has or had one. Added by hand (batch 48). --}}
@if (\App\Modules\ServiceMembers\Support\MemberView::link())
    <li><a href="{{ route('account.service_membership') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'sparkle', 'class' => 'h-5 w-5 text-emerald-600']) <span class="flex-1">{{ __('service_members.title') }}</span></a></li>
@endif
