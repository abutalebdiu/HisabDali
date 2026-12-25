{{-- M54.05 One month: what stands in the way, the paper with everybody and one yes; or the closed month with who gets and who owes. Needs $book, $seen, $hurdles, $changed, $last, $sms, $settle and the month. Added by hand (batch 33). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\MessMoney\Support\MemberAccount; use App\Support\Access\Access; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('mess_money.months.'.$k, $v); $closed = $book['closed']; $hard = array_filter($hurdles, fn ($h) => $h['hard']); $soft = array_filter($hurdles, fn ($h) => ! $h['hard']);
@endphp
<x-layouts.panel :title="$w('paper', ['month' => $label])">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mess_months.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('paper', ['month' => $label]) }}</h1>
    @include('mess_money::partials.months', ['route' => 'panel.mess_months.show'])
    @error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    @if ($closed !== null)<p class="mb-3 text-sm text-gray-700">{{ $w('closed_by', ['day' => Display::date($closed->closed_at->timezone('Asia/Dhaka')), 'name' => $closed->closer?->name ?? '-']) }}</p>@endif
    @if ($changed)<p class="mb-3 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('mess_money.rate.changed') }}</p>@endif
    @if ($hurdles !== [])<section class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900"><h2 class="font-semibold">{{ $w('hurdles') }}</h2><ul class="mt-1 list-disc space-y-1 pl-5">@foreach ($hurdles as $h)<li>{{ $h['text'] }}@if ($h['url']) <a class="font-medium underline" href="{{ $h['url'] }}">{{ $w('go') }}</a>@endif</li>@endforeach</ul></section>@endif

    <section class="card mb-4 max-w-3xl text-sm"><p>{{ __('mess_money.rate.costs') }}: <strong>{{ Money::signed($book['total']) }}</strong> · {{ __('mess_money.rate.meals') }}: <strong>{{ MemberAccount::meals($book['units']) }}</strong>@if ($book['rate_paisa'] !== null) · {{ __('mess_money.rate.rate') }}: <strong>{{ Money::signed($book['rate_paisa']) }}</strong>@endif</p>
        <p class="mt-2 flex flex-wrap gap-4"><a class="btn-link !px-0" href="{{ route('panel.mess_months.print', $month) }}" target="_blank" rel="noopener">{{ $w('print') }}</a><a class="btn-link !px-0" href="{{ route('panel.mess_months.export', $month) }}">{{ $w('excel') }}</a>@if ($closed !== null && $sms && Access::allows('home.mess.account.manage'))<a class="btn-link !px-0" href="{{ route('panel.mess_months.sms', $month) }}">{{ $w('send') }}</a>@endif</p></section>

    @if ($closed !== null)
        <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ $w('settle') }}</h2><p class="help">{{ $w('settle_help') }}</p>
            @if ($settle === [])<p class="mt-1">{{ $w('settled') }}</p>@endif
            <ul class="divide-y divide-gray-100">@foreach ($settle as $s)<li class="flex flex-wrap items-center justify-between gap-2 py-2"><span>{{ $s['name'] }}</span><span class="flex items-center gap-3">@include('mess_money::partials.balance', ['paisa' => $s['balance']]) @if ($s['member_id'] !== null)
                @if ($s['balance'] > 0)@allowed('home.mess.account.manage')<a class="btn-secondary" href="{{ route('panel.mess_money.back', ['member' => $s['member_id']]) }}">{{ $w('pay') }}</a>@endallowed @else @allowed('home.mess.cost.record')<a class="btn-secondary" href="{{ route('panel.mess_money.give', ['member' => $s['member_id']]) }}">{{ $w('take') }}</a>@endallowed @endif @endif</span></li>@endforeach</ul>
            <p class="help">{{ $w('never') }}</p></section>
    @endif

    <section class="max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('mess_money.rate.people') }}</h2>@if ($book['people'] === [])<p class="card text-gray-600">{{ __('mess_money.rate.none') }}</p>@else @include('mess_money::partials.people')@endif</section>

    @if ($closed === null && $hard === [] && Access::allows('home.mess.account.manage'))
        <form method="POST" action="{{ route('panel.mess_months.close', $month) }}" class="card mt-4 max-w-3xl space-y-3">@csrf<input type="hidden" name="seen" value="{{ $seen }}">
            <p class="text-sm">{{ $w('yes_help') }}</p>
            @if ($soft !== [])<label class="flex items-center gap-2"><input type="checkbox" name="anyway" value="1" class="h-5 w-5"> {{ $w('anyway') }}</label>@endif
            <button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ $w('yes') }}</button></form>
    @endif
    @if ($last && Access::allows('home.mess.account.manage'))
        <details class="card mt-4 max-w-3xl" @if ($errors->has('why')) open @endif><summary class="cursor-pointer font-medium">{{ $w('open') }}</summary>
            <form method="POST" action="{{ route('panel.mess_months.open', $month) }}" class="mt-3 space-y-3">@csrf<p class="text-sm">{{ $w('open_help') }}</p>
                <div class="flex flex-wrap gap-3">@foreach ((array) $w('why') as $k => $said)<label class="flex items-center gap-2 py-1"><input type="radio" name="why" value="{{ $k }}"> {{ $said }}</label>@endforeach</div>@error('why')<p class="error">{{ $message }}</p>@enderror
                <button type="submit" class="btn-secondary">{{ $w('open') }}</button></form></details>
    @endif
</x-layouts.panel>
