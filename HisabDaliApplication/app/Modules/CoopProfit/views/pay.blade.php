{{-- M49.05 Giving shared profit (/panel/coop_profit/pay): a tick, the sum, one press; and the development fund. Needs what PayoutController::index gives. Added by hand (batch 31). --}}
@php
    use App\Modules\CoopProfit\Support\Payouts; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('coop_profit.pay.'.$k, $v); $picked = (array) old('pick', $one ? [$one] : []); $isFund = old('kind') === 'fund';
@endphp
<x-layouts.panel :title="$w('title')">
    <p class="mb-1 text-sm"><a href="{{ route('panel.coop_profit.index') }}" class="btn-link !px-0">← {{ __('coop_profit.title') }}</a></p>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>@if ($may)<p class="mt-1 max-w-2xl text-sm text-gray-600">{{ $w('help') }}</p>@endif</div>
        <p class="flex flex-wrap gap-2 text-sm"><a href="{{ route('panel.coop_profit.pay.print') }}" class="btn-secondary">{{ $w('print') }}</a><a href="{{ route('panel.coop_profit.given') }}" class="btn-secondary">{{ $w('given') }}</a></p></div>
    @if ($one)<p class="mb-3 text-sm"><a href="{{ route('panel.coop_profit.pay') }}" class="underline">{{ $w('all_open') }}</a></p>
    @else<form method="GET" action="{{ route('panel.coop_profit.pay') }}" class="mb-3 flex max-w-2xl gap-2" role="search"><input type="search" name="q" value="{{ $words }}" class="input" placeholder="{{ __('community_people.search.member') }}" aria-label="{{ __('community_people.search.member') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>@endif
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ $words !== '' ? __('ui.no_match') : $w('none') }}</p>
    @else
        <p class="mb-2 text-sm font-medium">{{ $w('total', ['n' => Display::number($rows->total()), 'sum' => Money::show($total)]) }}</p>
        <form method="POST" action="{{ route('panel.coop_profit.pay.store') }}" class="max-w-3xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $isFund ? $formKey : old('form_key', $formKey) }}"><input type="hidden" name="page" value="{{ $rows->currentPage() }}">@if ($one)<input type="hidden" name="one" value="{{ $one }}">@endif
            @if (! $isFund)@foreach (['pick', 'sums', 'form_key'] as $field)@error($field)<p class="alert-error" role="alert">{{ $message }}</p>@enderror @endforeach @endif
            <ul class="card divide-y divide-gray-100 !p-0">@foreach ($rows as $r) @php $id = (string) $r->party->getKey(); @endphp
                <li class="flex flex-wrap items-center gap-3 px-4 py-3">
                    @if ($may)<input type="checkbox" id="pick_{{ $id }}" name="pick[]" value="{{ $id }}" @checked(in_array($id, $picked, true)) class="h-7 w-7 rounded border-gray-300 text-emerald-600" aria-label="{{ $w('pick', ['name' => $r->party->name]) }}">@endif
                    <label @if ($may) for="pick_{{ $id }}" @endif class="min-w-0 flex-1"><span class="block text-base font-medium">{{ $r->number ? Display::number($r->number).'. ' : '' }}{{ $r->party->name }}</span><span class="block text-sm text-gray-600">{{ $w('left', ['sum' => Money::show($r->paisa)]) }}</span>@unless ($r->now)<span class="block text-sm text-amber-800">{{ $w('former') }}</span>@endunless</label>
                    @if ($may)<span class="w-32"><input type="text" name="sums[{{ $id }}]" value="{{ old('sums.'.$id, Display::number(Money::toTaka($r->paisa))) }}" inputmode="decimal" autocomplete="off" class="input text-right" aria-label="{{ $w('sum_of', ['name' => $r->party->name]) }}">@error('sums.'.$id)<span class="error">{{ $message }}</span>@enderror</span>@endif</li>
            @endforeach</ul>
            @if ($rows->hasPages())<p class="help">{{ $w('pages', ['n' => Display::number($rows->perPage())]) }}</p>{{ $rows->links() }}@endif
            @if ($may)<div class="card grid gap-3 sm:grid-cols-2">
                <x-form.select name="to" id="pay_to" :label="$w('to')" :options="[Payouts::SAVINGS => $w('savings')] + $accounts" :help="$w('savings_help')" required /><x-form.date name="day" id="pay_day" :label="__('coop_profit.fields.day')" :value="$today" required />
                <div class="sm:col-span-2"><x-form.text name="note" id="pay_note" :label="__('coop_profit.fields.note')" maxlength="150" /></div></div>
                <button type="submit" class="btn-primary">{{ $w('button') }}</button>@endif
        </form>
    @endif
    <p class="help mt-3 max-w-2xl">{{ $w('tax') }}</p>
    @if ($fund > 0)<section id="fund" class="card mt-5 max-w-2xl"><h2 class="font-semibold">{{ $w('fund_title') }}</h2><p class="mb-3 text-sm">{{ $w('fund_left', ['sum' => Money::show($fund)]) }}</p>
        @if ($may)<form method="POST" action="{{ route('panel.coop_profit.fund') }}" class="grid gap-3 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="kind" value="fund"><input type="hidden" name="form_key" value="{{ $isFund ? old('form_key', $fundKey) : $fundKey }}">
            <x-form.number name="sum" id="fund_sum" :label="__('coop_profit.fields.sum')" :value="Money::toTaka($fund)" required /><x-form.select name="to" id="fund_to" :label="$w('fund_from')" :options="$accounts" :value="$account" required />
            <x-form.date name="day" id="fund_day" :label="__('coop_profit.fields.day')" :value="$today" required /><x-form.text name="note" id="fund_note" :label="__('coop_profit.fields.note')" maxlength="150" /><p><button type="submit" class="btn-primary">{{ $w('fund_button') }}</button></p></form>@endif</section>@endif
</x-layouts.panel>
