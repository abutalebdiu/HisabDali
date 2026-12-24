{{-- M51.02 What is given to a club: big buttons, this month, reports that are due, and the list. Needs $rows, $words, $kind, $project, $projectName, $month (by kind), $today, $reports (grants). Added by hand (batch 31). --}}
@php
    use App\Modules\ClubGifts\Models\ClubGift; use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('club_gifts.'.$k, $v); $big = 'btn-primary justify-center !py-4 text-base';
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @allowed('community.club.gift.record')
        <div class="mb-4 grid gap-3 sm:grid-cols-3"><a href="{{ route('panel.club_gifts.create') }}" class="{{ $big }}">{{ $w('actions.gift') }}</a>@allowed('community.club.member.view')<a href="{{ route('panel.club_dues.sheet') }}" class="{{ $big }}">{{ $w('actions.sheet') }}</a>@endallowed<a href="{{ route('panel.club_gifts.things.create') }}" class="{{ $big }}">{{ $w('actions.thing') }}</a></div>
    @endallowed
    @include('club_gifts::partials.nav', ['at' => 'index'])
    @if ($reports->isNotEmpty())<section class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"><p class="font-medium">{{ $w('reports_due') }}</p><ul class="mt-1 space-y-1">@foreach ($reports as $grant)<li><a href="{{ route('panel.club_grants.show', $grant) }}" class="underline">{{ $grant->party?->name }}: {{ $grant->name }}</a>, {{ Display::date($grant->report_on) }}</li>@endforeach</ul></section>@endif
    <section class="card mb-4"><h2 class="font-semibold">{{ $w('this_month', ['month' => Fmt::month($today->format('Y-m'))]) }}: {{ Money::show(array_sum($month)) }}</h2>
        <dl class="mt-2 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">@foreach ($month as $key => $paisa)@if ($paisa !== 0 || $key !== 'foreign')<div><dt class="text-gray-600">{{ $w('kinds.'.$key) }}</dt><dd class="text-base font-medium">{{ Fmt::money($paisa) }}</dd></div>@endif @endforeach</dl></section>
    @if ($projectName)<p class="mb-3 text-sm">{{ $w('fields.operation_id') }}: <strong>{{ $projectName }}</strong> · <a href="{{ route('panel.club_gifts.index') }}" class="underline">{{ $w('all') }}</a></p>@endif
    <form method="GET" action="{{ route('panel.club_gifts.index') }}" class="mb-3 flex flex-wrap gap-2" role="search">@if ($project)<input type="hidden" name="project" value="{{ $project }}">@endif
        <input type="search" name="q" value="{{ $words }}" class="input min-w-0 flex-1 sm:max-w-xs" placeholder="{{ $w('search') }}" aria-label="{{ $w('search') }}">
        <select name="kind" class="input !w-auto" aria-label="{{ $w('fields.kind') }}"><option value="">{{ $w('all_kinds') }}</option>@foreach (array_keys(ClubGift::ACCOUNTS) as $one)<option value="{{ $one }}" @selected($kind === $one)>{{ $w('kinds.'.$one) }}</option>@endforeach</select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ $words !== '' || $kind !== '' || $project ? __('ui.no_match') : $w('none') }}</p>
    @else @include('club_gifts::partials.rows') @endif
</x-layouts.panel>
