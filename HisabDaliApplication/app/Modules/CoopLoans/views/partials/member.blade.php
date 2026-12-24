{{-- M49.03 On the page of a member: loans that run or wait, and the button for a new request. Needs $party. Included with the permission. Added by hand (batch 30). --}}
@php
    use App\Modules\CoopLoans\Models\CoopLoan; use App\Modules\CoopLoans\Support\LoanFigures; use App\Modules\CoopLoans\Support\LoanGate; use App\Modules\CoopLoans\Support\MemberLoans; use App\Modules\CoopMembers\Support\Members; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display; use Carbon\CarbonImmutable;
    $coopLoans = MemberLoans::open($party); $coopFigures = LoanFigures::of($coopLoans);
    $coopAsked = CoopLoan::query()->where('party_id', $party->getKey())->whereIn('status', [CoopLoan::REQUESTED, CoopLoan::APPROVED])->orderBy('number')->get();
    $coopMayAsk = Access::allows('community.association.loan.record') && LoanGate::open(CurrentBusiness::get()) && Members::isActive($party);
@endphp
@allowed('community.association.loan.view')
<section class="card" aria-labelledby="coop-member-loans">
    <div class="mb-2 flex items-center justify-between gap-3"><h2 id="coop-member-loans" class="font-semibold">{{ __('coop_loans.member.title') }}</h2><a href="{{ route('panel.coop_loans.index') }}" class="btn-link !px-0 text-sm">{{ __('coop_loans.member.all') }}</a></div>
    @if ($coopLoans->isEmpty() && $coopAsked->isEmpty())<p class="text-sm text-gray-600">{{ __('coop_loans.member.none') }}</p>
    @else
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($coopLoans as $row)
                @php $f = $coopFigures[(string) $row->getKey()]; @endphp
                <li class="py-2"><a href="{{ route('panel.coop_loans.show', $row) }}" class="flex items-start justify-between gap-3 hover:underline"><span>{{ Money::show($row->amount_paisa) }}<span class="block text-xs text-gray-600">@if ($f['next']){{ __('coop_loans.member.next', ['day' => Display::date(CarbonImmutable::parse($f['next']['day']))]) }}@endif</span></span><span class="text-right font-medium">{{ __('coop_loans.member.left', ['sum' => Money::show($f['left'])]) }}@if ($f['late'] > 0)<span class="block text-xs font-normal text-amber-800">{{ __('coop_loans.member.late', ['sum' => Money::show($f['late'])]) }}</span>@endif</span></a></li>
            @endforeach
            @foreach ($coopAsked as $row)<li class="py-2"><a href="{{ route('panel.coop_loans.show', $row) }}" class="flex items-start justify-between gap-3 hover:underline"><span>{{ Money::show($row->amount_paisa) }}</span><span class="text-gray-600">{{ __('coop_loans.status.'.$row->status) }}</span></a></li>@endforeach
        </ul>
    @endif
    @if ($coopMayAsk)<a href="{{ route('panel.coop_loans.create', ['member' => $party->getKey()]) }}" class="btn-secondary mt-3">{{ __('coop_loans.member.new') }}</a>@endif
</section>
@endallowed
