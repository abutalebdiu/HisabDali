{{-- M53.02 Common costs and those of each member; prints nothing for a book of one person. Needs $members. Added by hand (batch 32). --}}
@if ($members)
    <section class="card mb-4">
        <h2 class="mb-2 font-semibold">{{ __('home_reports.members') }}</h2>
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($members['rows'] as $m)<li class="flex justify-between gap-3 py-2"><span>{{ $m['name'] }}</span><span class="font-medium tabular-nums">{{ \App\Modules\Ledger\Support\Money::signed($m['paisa']) }}</span></li>@endforeach</ul>
        <p class="help">{{ __('home_reports.members_help') }}</p>
    </section>
@endif
