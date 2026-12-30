{{-- M84.03 Money of one job (/panel/garage_bills/job/…/money): an advance, what is there, what goes back. Needs $job, $money, $papers, $accounts, $cash, $key. Added by hand (batch 47). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\GarageBills\Support\JobMoney; use App\Support\Access\Access; $spare = JobMoney::spare($money); @endphp
<x-layouts.panel :title="__('garage_bills.money.title', ['n' => $job->number()])">
    @include('garage_bills::partials.head', ['heading' => __('garage_bills.money.title', ['n' => $job->number()])])
    <div class="max-w-2xl space-y-4">
        <section class="card space-y-1"><p class="flex justify-between gap-3"><span>{{ __($money['billed'] ? 'garage_bills.show.total' : 'garage_bills.money.total') }}</span><span>{{ Money::show($money['total']) }}</span></p><p class="flex justify-between gap-3 font-semibold"><span>{{ __('garage_bills.money.free') }}</span><span>{{ Money::show($money['paid']) }}</span></p>
            @if ($money['billed'] && $money['due'] > 0)<p class="flex justify-between gap-3 font-semibold text-rose-700"><span>{{ __('garage_bills.show.due') }}</span><span>{{ Money::show($money['due']) }}</span></p>@endif</section>
        @if ($job->step !== 'cancelled' && (! $money['billed'] || $money['due'] > 0))@include('garage_bills::partials.pay', ['title' => __($money['billed'] ? 'garage_bills.show.pay' : 'garage_bills.money.advance'), 'button' => __('garage_bills.show.pay_save'), 'sum' => $money['billed'] ? $money['due'] : null, 'help' => $money['billed'] ? null : __('garage_bills.money.advance_help')])@endif
        @if ($papers->isEmpty())<p class="text-gray-600">{{ __('garage_bills.money.none') }}</p>@else @include('garage_bills::partials.papers')@endif
        @if ($spare > 0 && Access::allows('service.garage.bill.manage'))@include('garage_bills::partials.back', ['left' => $spare])@endif
    </div>
</x-layouts.panel>
