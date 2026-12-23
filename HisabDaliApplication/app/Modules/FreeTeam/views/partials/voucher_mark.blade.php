{{-- M47.04 On the page of a voucher: the person of the team it is about. Needs $voucher. Added by hand (batch 29). --}}
@php $row = \App\Modules\FreeTeam\Support\TeamKeeper::rowOf($voucher); @endphp
@if ($row)@allowed('service.freelance.team.view')<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.free_team.person', $row->person_id) }}" class="underline">{{ $row->person->name() }}: {{ __('free_team.title') }}</a></p>@endallowed @endif
