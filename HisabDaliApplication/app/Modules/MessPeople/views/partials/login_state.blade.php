{{-- M54.01 One line: may this member open the app. Needs $member with membership.role. Added by hand (batch 33). --}}
@php
    $login = $member->membership; $w = fn (string $k) => __('mess_people.login.'.$k);
    $state = match (true) { $login === null || $login->status === 'removed' => 'none', $login->isOwner() => 'owner', ! \App\Modules\Mess\Support\MessRoles::is($login->role?->key) => 'staff', default => ['invited' => 'waiting', 'expired' => 'expired'][$login->badge()] ?? 'on' };
@endphp
{{ $w($state) }}
