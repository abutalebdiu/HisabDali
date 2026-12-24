{{-- M51.02 On the page of a project or event (CommunityWorks): what was given for it, and its grants. Needs $work. Include it with @includeIf; it shows nothing without gift.view. Added by hand (batch 31). --}}
@php use App\Modules\ClubGifts\Models\ClubThing; use App\Modules\ClubGifts\Support\GiftList; use App\Modules\ClubGifts\Support\Grants; use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Support\Access\CurrentBusiness; @endphp
@allowed('community.club.gift.view')
    @php
        $business = CurrentBusiness::get(); $id = (string) $work->getKey(); $g_rows = GiftList::query($business, '', '', $id)->limit(5)->get(); $g_grants = Grants::query($business)->where('operation_id', $id)->with('party')->orderBy('agreed_on')->get(); $g_figures = Grants::figures($business, $g_grants); $g_things = ClubThing::query()->where('operation_id', $id)->whereNull('cancelled_at')->orderByDesc('got_on')->limit(5)->get();
    @endphp
    <section class="card mb-4 max-w-3xl text-sm"><h2 class="text-base font-semibold">{{ __('club_gifts.work.title') }}</h2>
        @if ($g_grants->isNotEmpty())<ul class="mt-2 space-y-1">@foreach ($g_grants as $grant)<li><a href="{{ route('panel.club_grants.show', $grant) }}" class="underline">{{ $grant->party?->name }}: {{ $grant->name }}</a>, {{ Grants::cameWords($grant, $g_figures[(string) $grant->getKey()]) }}</li>@endforeach</ul>@endif
        @if ($g_rows->isEmpty() && $g_things->isEmpty())<p class="mt-2 text-gray-600">{{ __('club_gifts.work.none') }}</p>@endif
        @if ($g_rows->isNotEmpty())<ul class="mt-2 space-y-1">@foreach ($g_rows as $gift)<li class="flex justify-between gap-3"><a href="{{ route('panel.club_gifts.show', $gift) }}" class="underline">{{ Fmt::date($gift->voucher->voucher_date->toDateString()) }} · {{ $gift->voucher->party?->name }}</a><span @class(['line-through text-gray-500' => ! $gift->counts()])>{{ Money::show((int) $gift->voucher->total_paisa) }}</span></li>@endforeach</ul>@endif
        @if ($g_things->isNotEmpty())<ul class="mt-2 space-y-1">@foreach ($g_things as $thing)<li><a href="{{ route('panel.club_gifts.things.show', $thing) }}" class="underline">{{ implode(', ', array_filter([$thing->what, $thing->how_much])) }}</a></li>@endforeach</ul>@endif
        <p class="mt-3 flex flex-wrap gap-x-4 gap-y-2">@if ($work->isOpen()) @allowed('community.club.gift.record')<a href="{{ route('panel.club_gifts.create', ['project' => $id]) }}" class="btn-secondary">{{ __('club_gifts.actions.gift') }}</a>@endallowed @endif <a href="{{ route('panel.club_gifts.index', ['project' => $id]) }}" class="self-center underline">{{ __('club_gifts.work.all') }}</a></p>
    </section>
@endallowed
