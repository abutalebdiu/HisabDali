{{-- M60.03 How far one target is reached. Needs $target, $figure (Targets::figures). Added by hand (batch 36). --}}
@php use App\Modules\CompanyDues\Support\Words; use App\Support\Display; $w = min(100, $figure['percent']); @endphp
<div class="text-sm">
    <p class="flex flex-wrap justify-between gap-x-3"><span class="font-medium">{{ __('company_dues.target.reached', ['sum' => Words::amount($target, $figure['reached'])]) }}</span><span class="text-gray-600">{{ __('company_dues.target.of', ['sum' => Words::amount($target, $target->target_amount)]) }} · {{ __('company_dues.target.percent', ['n' => Display::number($figure['percent'])]) }}</span></p>
    <div class="my-1.5 h-2.5 overflow-hidden rounded-full bg-gray-100" aria-hidden="true"><div @class(['h-full rounded-full', 'bg-emerald-600' => $figure['left'] === 0, 'bg-sky-500' => $figure['left'] > 0]) style="width: {{ $w }}%"></div></div>
    <p class="text-gray-700">@if ($figure['left'] === 0){{ __('company_dues.target.done') }}@else{{ __('company_dues.target.left', ['sum' => Words::amount($target, $figure['left'])]) }}@endif
        @if ($figure['state'] === 'over') · {{ __('company_dues.target.over') }}@elseif ($figure['state'] === 'coming') · {{ __('company_dues.target.coming') }}@else · {{ __('company_dues.target.days', ['n' => Display::number($figure['days'])]) }}@if ($figure['left'] > 0) · {{ __('company_dues.target.a_day', ['sum' => Words::amount($target, $figure['a_day'])]) }}@endif @endif</p>
</div>
