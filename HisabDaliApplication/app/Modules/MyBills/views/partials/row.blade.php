{{-- M56.01 One bill to pay. Needs $r (BillList), $manage. Added by hand (batch 34). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<li class="px-4 py-3">
    <div class="flex items-start justify-between gap-3">
        <a href="{{ $r->url }}" class="hover:underline"><span class="block font-medium">{{ $r->title }}</span><span @class(['block text-sm', 'text-red-700' => $r->late, 'text-gray-600' => ! $r->late])>{{ __('my_bills.'.($r->late ? 'was_due' : 'due'), ['day' => Display::date(CarbonImmutable::parse($r->day))]) }}</span></a>
        <span class="shrink-0 text-right font-semibold">@if ($r->paisa === null)<span class="text-sm font-normal text-gray-600">{{ __('my_bills.no_sum') }}</span>@else{{ Money::show($r->paisa) }}@if ($r->about)<span class="block text-xs font-normal text-gray-600">{{ __('my_bills.about') }}</span>@endif @endif</span>
    </div>
    @if ($r->what === 'loan')<p class="mt-2 text-sm"><a href="{{ $r->url }}" class="btn-secondary">{{ __('my_bills.loan_page') }}</a></p>
    @elseif ($manage && $r->what === 'run')
        <div class="mt-2 flex flex-wrap gap-2"><a href="{{ route('panel.my_bills.runs.pay', $r->run) }}" class="btn-primary">{{ __('my_bills.paid') }}</a>@if ((int) $r->run->paid_paisa === 0 && $r->run->bill_voucher_id === null)<form method="POST" action="{{ route('panel.my_bills.runs.skip', $r->run) }}">@csrf<button type="submit" class="btn-secondary">{{ __('my_bills.skip') }}</button></form>@endif</div>
    @elseif ($manage && $r->first)
        <div class="mt-2 flex flex-wrap gap-2">@foreach (['paid' => 0, 'skip' => 1] as $word => $skip)<form method="POST" action="{{ route('panel.my_bills.early', $r->bill) }}">@csrf<input type="hidden" name="day" value="{{ $r->on }}"><input type="hidden" name="skip" value="{{ $skip }}"><button type="submit" class="btn-secondary">{{ __('my_bills.'.$word) }}</button></form>@endforeach</div>
    @endif
</li>
