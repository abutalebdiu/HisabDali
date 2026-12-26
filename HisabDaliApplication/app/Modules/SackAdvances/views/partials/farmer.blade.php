{{-- M61.04 On the page of a farmer (cold_lots): advances of lenders against his sacks. Needs $party; $business. Empty for who may not see them, and when there are none. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\SackAdvances\Support\AdvanceReport; use App\Modules\SackAdvances\Support\AdvanceSettings; use App\Support\Display; @endphp
@if (\App\Support\Access\Access::allows('agri.rice_mill.advance.view') && Route::has('panel.sack_advances.show'))
    @php
        $partyId = $party instanceof \Illuminate\Database\Eloquent\Model ? (string) $party->getKey() : (string) $party;
        $advances = AdvanceReport::query($business ?? \App\Support\Access\CurrentBusiness::get(), ['state' => '', 'lender' => '', 'party' => $partyId])->limit(50)->get();
    @endphp
    @if ($advances->isNotEmpty())
        <section class="card mt-4 text-sm"><h2 class="font-semibold">{{ __('sack_advances.title') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100">@foreach ($advances as $a)<li><a href="{{ route('panel.sack_advances.show', $a) }}" class="flex items-start justify-between gap-3 py-2"><span class="min-w-0"><span class="font-medium">{{ $a->lender->name }}</span> @include('sack_advances::partials.state', ['state' => $a->state(AdvanceSettings::today())])<span class="block text-gray-600">{{ __('sack_advances.due_line', ['day' => Display::date($a->due_on)]) }} · {{ __('sack_advances.held_n', ['n' => Display::number(AdvanceReport::held($a))]) }}</span></span><span class="shrink-0 font-medium">{{ Money::show($a->paisa) }}</span></a></li>@endforeach</ul>
        </section>
    @endif
@endif
