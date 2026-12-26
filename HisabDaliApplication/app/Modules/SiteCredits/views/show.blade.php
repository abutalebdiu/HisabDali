{{-- M64.02 One site: goods taken, what is owed, money for it, everything by day. Needs $site, $party, $of, $rows, $goods, $mayManage, $mayGive, $mayTake, $maySms, $message, $formats, $accounts, $cash, $today, $formKey. Written by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; $self = route('panel.site_credits.show', $site->id); @endphp
<x-layouts.panel :title="$site->name">
    <a href="{{ route('panel.site_credits.customer', $party->id) }}" class="btn-link !px-0">← {{ $party->name }}</a>
    <div class="mb-3 mt-1 flex flex-wrap items-center justify-between gap-2"><h1 class="text-xl font-semibold sm:text-2xl">{{ $site->name }}@unless ($site->isOpen()) <span class="rounded-full bg-gray-100 px-2 text-sm">{{ __('site_credits.is_closed') }}</span>@endunless</h1>@if ($mayManage)<a href="{{ route('panel.customer_sites.edit', $site->id) }}" class="btn-link">{{ __('ui.edit') }}</a>@endif</div>
    <section class="card mb-4">
        <p><span class="text-gray-600">{{ __($of['left'] < 0 ? 'site_credits.ahead' : 'site_credits.owed') }}</span> <span class="text-2xl font-semibold">{{ Money::show(abs($of['left'])) }}</span></p>
        <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">@foreach (['given', 'back', 'paid'] as $k)<div><dt class="text-gray-600">{{ __('site_credits.sums.'.$k) }}</dt><dd class="font-medium">{{ Money::show($of[$k]) }}</dd></div>@endforeach</dl>
        <p class="mt-2 border-t border-gray-100 pt-2 text-sm text-gray-700">{{ implode(' · ', array_filter([$site->place, $site->receiverLabel() === '' ? null : __('site_credits.receives', ['name' => $site->receiverLabel()]), $site->limit_paisa === null ? null : __('site_credits.limit', ['sum' => Money::show($site->limit_paisa)]), $site->note, $site->closed_word])) }}</p>
    </section>
    <div class="mb-4 flex flex-wrap gap-2 print:hidden">
        @if ($mayGive)<a href="{{ route('panel.site_credits.give', $site->id) }}" class="btn-primary !py-3">{{ __('site_credits.buttons.give') }}</a>@endif
        @if (Access::allows('commerce.hardware.delivery.view'))<a href="{{ route('panel.site_deliveries.index', ['show' => 'all', 'site' => $site->id]) }}" class="btn-secondary !py-3">{{ __('site_credits.buttons.delivery') }}</a>@endif
        @if ($maySms && $of['left'] > 0)<a href="{{ route('panel.dues_first.show', $party->id) }}" class="btn-secondary !py-3">{{ __('site_credits.buttons.remind') }}</a>@endif
    </div>
    @if ($mayTake)
        <details class="card mb-4 print:hidden" @if ($errors->hasAny(['amount', 'payment_account_id'])) open @endif><summary class="cursor-pointer font-medium">{{ __('site_credits.buttons.take') }}</summary>
            <form method="POST" action="{{ route('panel.site_credits.take', $site->id) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $formKey }}">
                <x-form.number name="amount" :label="__('site_credits.take.fields.amount')" :decimals="2" required :help="__('site_credits.take.help')" class="text-xl" />
                <x-form.select name="payment_account_id" :label="__('site_credits.take.fields.payment_account_id')" :options="$accounts" :value="$cash" required />
                <x-form.date name="done_on" :label="__('site_credits.take.fields.done_on')" :value="$today" :max="$today" required />
                <x-form.text name="note" :label="__('site_credits.take.fields.note')" maxlength="300" />
                <button type="submit" class="btn-primary justify-center">{{ __('ui.save') }}</button></form></details>
    @endif
    <h2 class="mb-2 text-lg font-semibold">{{ __('site_credits.goods') }}</h2>
    @if ($goods['items'] === [])<p class="card mb-4 text-gray-600">{{ __('site_credits.goods_none') }}</p>@else
        <ul class="card mb-4 divide-y divide-gray-100 !py-1 text-sm">@foreach ($goods['kinds'] as $g)<li class="flex justify-between gap-3 py-2 font-semibold"><span>{{ __('site_credits.in_all', ['name' => $g['name']]) }}</span><span>{{ $g['said'] }}</span></li>@endforeach @foreach ($goods['items'] as $g)<li class="flex justify-between gap-3 py-2"><span>{{ $g['name'] }}</span><span class="font-medium">{{ $g['said'] }}</span></li>@endforeach</ul>
    @endif
    <h2 class="mb-2 text-lg font-semibold">{{ __('site_credits.history') }}</h2>
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => $self.'?export='.$f])
    @if ($rows === [])<p class="card text-gray-600">{{ __('site_credits.nothing_yet') }}</p>@else @include('site_credits::partials.rows', ['untie' => $mayManage ? $site->id : null]) @error('sales')<p class="error">{{ $message }}</p>@enderror @include('site_credits::partials.copy', ['title' => __('site_credits.message.title'), 'text' => $message])@endif
    @if ($mayManage)
        <section class="card mt-4 max-w-2xl print:hidden">
            @if ($site->isOpen())
                <form method="POST" action="{{ route('panel.customer_sites.close', $site->id) }}" class="space-y-2">@csrf<h2 class="font-semibold">{{ __('site_credits.close.title') }}</h2><p class="text-sm text-gray-600">{{ $of['left'] > 0 ? __('site_credits.close.owes', ['sum' => Money::show($of['left'])]) : __('site_credits.close.help') }}</p>@if ($of['left'] !== 0)<x-form.text name="word" :label="__('site_credits.close.word')" maxlength="200" />@endif<button type="submit" class="btn-secondary">{{ __('site_credits.close.button') }}</button></form>
            @else
                <form method="POST" action="{{ route('panel.customer_sites.reopen', $site->id) }}">@csrf<button type="submit" class="btn-secondary">{{ __('site_credits.close.reopen') }}</button></form>
            @endif
        </section>
    @endif
</x-layouts.panel>
