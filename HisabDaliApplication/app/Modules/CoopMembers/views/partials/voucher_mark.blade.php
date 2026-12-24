{{-- M49.01 On the page of a voucher: the member or members it is about. Needs $voucher. Added by hand (batch 30). --}}
@allowed('community.association.member.view')
    <p class="mb-4 mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">@foreach (\App\Modules\CoopMembers\Support\ShareKeeper::people($voucher) as $member)<a href="{{ route('panel.coop_members.show', $member) }}" class="underline">{{ $member->name }}</a>@endforeach<a href="{{ route('panel.coop_members.receipt', $voucher) }}" class="underline">{{ __('coop_members.moves.receipt') }}</a></p>
@endallowed
