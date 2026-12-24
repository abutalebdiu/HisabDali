{{-- M49.02 The savings of a member on the member's own page (coop_members::show). Needs $party. Only for who may see savings. Added by hand (batch 30). --}}
@php
    use App\Modules\CoopSavings\Support\Savings;
    use App\Modules\CoopSavings\Support\SheetList;
    use App\Support\Access\Access;
    $saves = Access::allows('community.association.saving.view');
@endphp
@if ($saves)
    @php $savingStates = Savings::states((string) $party->business_id, [(string) $party->getKey()], \App\Modules\CoopMembers\Support\CoopSettings::today())[(string) $party->getKey()] ?? []; $savingMain = $savingStates[Savings::MAIN] ?? null; @endphp
    <section class="card mb-4" aria-labelledby="coop_saving_title">
        <div class="flex items-start justify-between gap-3"><h2 id="coop_saving_title" class="font-semibold">{{ __('coop_savings.title') }}</h2><strong class="text-lg tabular-nums">{{ SheetList::sum(Savings::balance($party)) }}</strong></div>
        <p class="text-sm text-gray-700">{{ SheetList::rate($savingMain['now'] ?? null) }}</p>
        @if ($savingMain)<p class="text-sm">@include('coop_savings::partials.state', ['state' => $savingMain])</p>@endif
        <p class="mt-2 text-sm"><a href="{{ route('panel.coop_savings.member', $party) }}" class="underline">{{ __('coop_savings.member.open') }}</a></p>
    </section>
@endif
