{{-- M81.16 In the summary of the booking form: a member reads that their discount comes on the bill; anybody else, that there is a membership, once and calmly. Added by hand (batch 48). --}}
@php use App\Modules\ServiceMembers\Support\MemberView; $viewer = MemberView::viewer(); @endphp
@if ($viewer?->provider_off)
    <li>{{ __('service_members.form.member') }}</li>
@elseif ($viewer === null && MemberView::selling())
    <li>{{ __('service_members.form.other') }} <a href="{{ route('account.service_membership') }}" class="font-medium text-teal-700 hover:underline">{{ __('service_members.form.see') }}</a></li>
@endif
