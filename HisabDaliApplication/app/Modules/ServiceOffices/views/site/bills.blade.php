{{-- M81.16 "মাস শেষের হিসাব" of an office. Needs $office, $me and what OfficeBills::of() gives, $choices, $entries (by bill), $differs (expenses with another sum than was paid), $terms, $payments. Added by hand (batch 48). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceOffices\Support\OfficeBills; use App\Modules\ServiceOffices\Support\OfficeRules; use App\Support\Display;
    $t = fn (string $k, array $v = []) => __('service_offices.bills.'.$k, $v); $box = 'mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm';
    $query = array_filter(['month' => $ask['month'] ?? 'all', 'place' => $ask['place'], 'provider' => $ask['provider'], 'person' => $ask['person'], 'open' => $ask['open'] ? '1' : null]);
    $months = ['all' => $t('all_months')] + collect($choices['months'])->mapWithKeys(fn ($m) => [$m => OfficeBills::month($m)])->all();
@endphp
<x-layouts.market :title="$t('title').', '.$office->name" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        @include('service_offices::partials.head', ['here' => 'bills'])
        @if ($differs->isNotEmpty())
            {{-- Batch 51: the provider undid or took money after the bill went into the own books. Nothing changes there without this press. --}}
            <section class="mt-5 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-sm text-amber-950">
                <h2 class="font-semibold">{{ $t('differs.title') }}</h2>
                @foreach ($differs as $entry)
                    <div class="mt-3 flex flex-wrap items-center gap-3 border-t border-amber-200 pt-3"><p class="min-w-0 flex-1"><span class="font-medium">{{ $entry->bill->booking->words() }}, {{ $entry->bill->provider_name }}</span> · {{ Display::digits($entry->bill->number) }}<span class="block">{{ $t('differs.line', ['book' => Money::show($entry->amount_paisa), 'paid' => Money::show($entry->bill->paid_paisa)]) }}</span></p>
                        <form method="POST" action="{{ route('account.service_offices.bills.right', [$office, $entry->service_bill_id]) }}">@csrf<input type="hidden" name="seen" value="{{ $entry->bill->paid_paisa }}"><button type="submit" class="btn-secondary h-11">{{ $entry->bill->paid_paisa > 0 ? $t('differs.right', ['paid' => Money::show($entry->bill->paid_paisa)]) : $t('differs.back') }}</button></form></div>
                @endforeach
                <p class="mt-3">{{ $t('differs.help') }}</p>
            </section>
        @endif
        @if ($terms->isNotEmpty())
            <section class="{{ $box }}">
                <h2 class="font-semibold text-gray-900">{{ __('service_offices.monthly.title') }}</h2>
                @foreach ($terms as $term)
                    @php $words = ['provider' => $term->providerName(), 'day' => Display::number($term->pay_day), 'limit' => Money::show($term->limit_paisa)]; @endphp
                    <div class="mt-3 flex flex-wrap items-center gap-3 border-t border-gray-100 pt-3 text-sm"><p class="min-w-0 flex-1 text-gray-900">{{ __('service_offices.monthly.'.($term->state === 'on' ? 'on' : 'offer'), $words) }}</p>
                        @if ($term->state === 'offered')<form method="POST" action="{{ route('account.service_offices.monthly.agree', [$office, $term->business_id]) }}">@csrf<input type="hidden" name="seen" value="{{ $term->limit_paisa.'-'.$term->pay_day }}"><button type="submit" class="btn-primary h-11">{{ __('service_offices.monthly.agree') }}</button></form>@endif
                        <form method="POST" action="{{ route('account.service_offices.monthly.stop', [$office, $term->business_id]) }}">@csrf<button type="submit" class="btn-secondary h-11">{{ __('service_offices.monthly.stop') }}</button></form></div>
                @endforeach
                <p class="help">{{ __('service_offices.monthly.stop_help') }}</p>
            </section>
        @endif
        <section class="{{ $box }}">
            <h2 class="text-lg font-semibold text-gray-900">{{ $t('title') }}: {{ OfficeBills::month($ask['month']) }}</h2>
            <form method="GET" action="{{ route('account.service_offices.bills', $office) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                <x-form.select name="month" :label="$t('month')" :value="$ask['month'] ?? 'all'" :options="$months" class="h-11" />
                <x-form.select name="place" :label="$t('place')" :value="$ask['place']" :options="['' => $t('all')] + $choices['places']" class="h-11" />
                <x-form.select name="provider" :label="$t('provider')" :value="$ask['provider']" :options="['' => $t('all')] + $choices['providers']" class="h-11" />
                <x-form.select name="person" :label="$t('person')" :value="$ask['person']" :options="['' => $t('all')] + $choices['people']" class="h-11" />
                <label class="flex items-center gap-2 text-sm text-gray-800"><input type="checkbox" name="open" value="1" @checked($ask['open']) class="h-4 w-4 accent-teal-600"> {{ $t('only_open') }}</label>
                <button type="submit" class="btn-secondary h-11">{{ $t('look') }}</button>
            </form>
            <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                @foreach (['total', 'paid', 'off', 'left'] as $key)<div class="rounded-xl bg-gray-50 p-3"><dt class="text-gray-600">{{ $t('sums.'.$key) }}</dt><dd class="text-lg font-bold text-gray-900">{{ Money::show($$key) }}</dd></div>@endforeach
            </dl>
            @if ($rows->isNotEmpty())<p class="mt-4 flex flex-wrap gap-2"><a href="{{ route('account.service_offices.bills.print', [$office] + $query) }}" class="btn-secondary h-11">{{ $t('print') }}</a> <a href="{{ route('account.service_offices.bills.excel', [$office] + $query) }}" class="btn-secondary h-11">{{ $t('excel') }}</a></p>@endif
            <p class="help">{{ $t('note') }}</p>
        </section>
        @if ($more)<p class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $t('more', ['count' => Display::number((int) OfficeRules::get('bills_max'))]) }}</p>@endif
        @if ($rows->isEmpty())
            <p class="mt-5 rounded-2xl border border-dashed border-gray-300 bg-white p-6 text-center text-gray-600">{{ $t('empty') }}</p>
        @else
            <div class="grid gap-x-5 sm:grid-cols-2">
                @foreach (['by_place' => $places, 'by_provider' => $providers] as $title => $groups)
                    <section class="{{ $box }}"><h2 class="font-semibold text-gray-900">{{ $t($title) }}</h2>
                        <ul class="mt-2 text-sm">@foreach ($groups as $g)<li class="flex justify-between gap-3 border-t border-gray-100 py-2"><span class="min-w-0">{{ $g['name'] }}<span class="block text-xs text-gray-500">{{ $t('count', ['count' => Display::number($g['count'])]) }}@if ($g['left'] > 0) · {{ $t('left', ['amount' => Money::show($g['left'])]) }}@endif</span></span><span class="whitespace-nowrap font-medium">{{ Money::show($g['total']) }}</span></li>@endforeach</ul></section>
                @endforeach
            </div>
            <ul class="mt-5 space-y-3">
                @foreach ($rows as $bill)
                    <li class="rounded-2xl border border-gray-200 bg-white p-4 text-sm shadow-sm">
                        <div class="flex flex-wrap items-start gap-3">
                            <p class="min-w-0 flex-1"><a href="{{ route('account.service_offices.bill', [$office, $bill]) }}" class="font-semibold text-gray-900 hover:text-teal-700">{{ $bill->booking->words() }}</a>
                                <span class="block text-gray-600">{{ $bill->provider_name }} · {{ $bill->booking->officePlace?->label }} · {{ Display::date($bill->issued_at->copy()->timezone('Asia/Dhaka')) }}</span>
                                <span class="block text-gray-600">{{ Display::digits($bill->number) }}@if ($bill->booking->officeAsker) · {{ $bill->booking->officeAsker->name }}@endif @if ($bill->booking->office_reference) · {{ $bill->booking->office_reference }}@endif</span>
                                @if ($bill->pay_by && $bill->isOpen())<span class="block font-medium text-amber-800">{{ $t('pay_by', ['date' => Display::date($bill->pay_by)]) }}</span>@endif</p>
                            <p class="text-right"><span class="block text-base font-bold text-gray-900">{{ Money::show($bill->total_paisa) }}</span>@if ($bill->left() > 0)<span class="block text-amber-800">{{ $t('left', ['amount' => Money::show($bill->left())]) }}</span>@else @include('service_bills::partials.state') @endif</p>
                        </div>
                        @if (isset($entries[(string) $bill->id]))
                            <p class="mt-2 text-xs text-emerald-800">✓ {{ $t('written') }}</p>
                        @elseif ($office->business_id !== null && ! $bill->isOpen() && $bill->paid_paisa > 0)
                            <form method="POST" action="{{ route('account.service_offices.bills.write', [$office, $bill]) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary h-10">{{ $t('write') }}</button></form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($payments->isNotEmpty())
            <section class="{{ $box }}"><h2 class="font-semibold text-gray-900">{{ $t('receipts') }}</h2>
                <ul class="mt-2 text-sm">@foreach ($payments as $payment)<li class="flex justify-between gap-3 border-t border-gray-100 py-2"><a href="{{ route('account.service_offices.receipt', [$office, $payment]) }}" class="text-teal-700 hover:underline">{{ Display::digits($payment->number) }}, {{ $payment->provider_name }}<span class="block text-xs text-gray-500">{{ W::time($payment->taken_at) }}@if ($payment->undone_at) · {{ __('service_offices.panel.undone') }}@endif</span></a><span @class(['whitespace-nowrap', 'text-gray-400 line-through' => $payment->undone_at])>{{ Money::show($payment->amount_paisa) }}</span></li>@endforeach</ul></section>
        @endif
    </div>
</x-layouts.market>
