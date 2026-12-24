{{-- M51 On the page of a member or donor of a club: the subscription, and what was given (only with gift.view). Needs $party, $kind, $row, $now. Included by community_people::show. Added by hand (batch 31). --}}
@php
    use App\Modules\ClubGifts\Support\GiftReport; use App\Modules\ClubGifts\Support\Gifts; use App\Modules\ClubPeople\Support\ClubDues; use App\Modules\ClubPeople\Support\ClubSettings; use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Modules\MosqueDonations\Support\Subscriptions; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display;
    $business = CurrentBusiness::get(); $p = fn (string $k, array $v = []) => __('club_gifts.person.'.$k, $v); $id = $party->getKey(); $year = substr(ClubSettings::today(), 0, 4); $may_take = Access::allows('community.club.gift.record');
    $dues = $kind === 'member' && Access::allows('community.club.member.view'); $sub = $dues ? ClubDues::one($business, $party) : null; $see = Access::allows('community.club.gift.view'); $last = $see ? Gifts::of($party, 5) : collect(); $abroad = filled($row->donor_from);
@endphp
@if ($dues)
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('club_people.dues.title') }}</h2>
        @if ($sub)<p class="mt-2 text-sm"><a href="{{ route('panel.club_dues.show', $party) }}" class="underline">{{ Subscriptions::rate($sub['now'] ?? $sub['plans']->last()) }}</a> · {{ Subscriptions::until($sub) }}@if ($sub['state']['owed'] > 0) · <span class="text-amber-800">{{ __('club_people.dues.not_come', ['sum' => Money::show($sub['state']['owed'])]) }}</span>@endif</p>
        @elseif ($row->member_kind === ClubSettings::LIFE)<p class="mt-2 text-sm text-gray-600">{{ __('club_people.dues.life') }}</p>
        @else<p class="mt-2 text-sm text-gray-600">{{ __('club_people.dues.has_none') }}@if ($now) @allowed('community.club.member.manage')<a href="{{ route('panel.club_dues.set', ['party' => $id]) }}" class="underline">{{ __('club_people.dues.set_title') }}</a>@endallowed @endif</p>@endif
        @if ($may_take && $see)<p class="mt-3 flex flex-wrap gap-2">@if ($sub)<a href="{{ route('panel.club_gifts.create', ['party' => $id, 'kind' => 'subscription']) }}" class="btn-primary">{{ __('club_people.dues.take') }}</a>@endif @if ($now)<a href="{{ route('panel.club_gifts.create', ['party' => $id, 'kind' => 'admission']) }}" class="btn-secondary">{{ $p('take_fee') }}</a>@endif</p>@endif
    </section>
@endif
@if ($see)
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ $p('title') }}</h2>
        <p class="mt-2 text-sm">{{ $p('year', ['year' => Display::digits($year)]) }}: <strong>{{ Fmt::money(GiftReport::givenBy($business, $party, $year.'-01-01', ClubSettings::today())) }}</strong></p>
        @if ($last->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ $p('none') }}</p>
        @else<h3 class="mt-3 text-sm font-medium">{{ $p('last') }}</h3><ul class="mt-1 space-y-1 text-sm">@foreach ($last as $g)<li class="flex justify-between gap-3"><a href="{{ route('panel.club_gifts.show', $g) }}" class="underline">{{ Fmt::date($g->voucher->voucher_date->toDateString()) }} · {{ $g->kindLabel() }}</a><span @class(['line-through text-gray-500' => ! $g->counts()])>{{ Money::show((int) $g->voucher->total_paisa) }}</span></li>@endforeach</ul>@endif
        <p class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-sm">@if ($may_take && $now)<a href="{{ $abroad ? route('panel.club_gifts.foreign.create', ['party' => $id]) : route('panel.club_gifts.create', ['party' => $id]) }}" class="btn-secondary">{{ $abroad ? __('club_foreign.actions.take') : __('club_gifts.actions.gift') }}</a>@endif @if ($last->isNotEmpty())<a href="{{ route('panel.club_gifts.statement', $party) }}" class="self-center underline">{{ $p('statement') }}</a>@endif</p>
    </section>
@endif
