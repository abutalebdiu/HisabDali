{{-- M53.01 One line: may this member log in, and what is seen then. Needs $member with membership.role. Added by hand (batch 32). --}}
@php $login = $member->membership; $key = $login?->role?->key; @endphp
@if ($member->is_head){{ __('family.members.head_login') }}
@elseif ($member->isStopped()){{ __('family.members.stopped') }}
@elseif ($login === null){{ __('family.members.no_login') }}
@else
    {{ \App\Modules\Family\Support\Levels::is($key) ? __('family.levels.'.$key.'.name') : __('family.members.other_role', ['role' => $login->role?->optionLabel()]) }}
    @if ($login->badge() !== 'active')<span class="block text-xs text-amber-800">{{ __('family.members.'.['invited' => 'waiting', 'expired' => 'expired', 'removed' => 'login_off'][$login->badge()]) }}</span>@endif
@endif
