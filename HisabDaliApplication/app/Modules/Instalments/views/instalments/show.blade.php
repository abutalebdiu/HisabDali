{{--
    M13.10 One plan (/panel/instalments/{plan}): what is left, every instalment
    and its state, paying one or all, new terms, the entries, taking back and
    the history of the terms. Added by hand (batch 21).
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Vouchers\Support\Vouchers;
    use App\Support\Access\Access;
    use App\Support\Display;
    $day = fn (?string $d) => $d ? Display::date(\Carbon\CarbonImmutable::parse($d)) : '';
    $paidRows = count(array_filter($rows, fn ($r) => $r['state'] === 'paid'));
    $live = $vouchers->filter->isPosted();
    $paidVouchers = $live->where('voucher_type', 'asset_instalment');
    $sum = fn ($v) => (int) $v->paid_paisa + (int) $v->lines->where('line_kind', 'charge')->sum('amount_paisa');
    $mayPay = $plan->isActive() && Access::allows('core.ledger.instalment.pay');
    $assetUrl = $plan->asset->isLand() ? (Access::allows('agri.farm.plot.view') ? route('panel.plots.show', $plan->asset) : null) : (Access::allows('core.asset.asset.view') ? route('panel.assets.show', $plan->asset) : null);
@endphp
<x-layouts.panel :title="$plan->asset->name.' · '.$plan->code">
    <a href="{{ route('panel.instalments.index', ['tab' => $plan->isActive() ? 'bought' : 'done']) }}" class="btn-link !px-0">← {{ __('instalments.title') }}</a>

    <div class="mt-2 grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h1 class="text-xl font-semibold sm:text-2xl">{{ $plan->asset->name }}</h1>
                        <p class="text-sm text-gray-700">{{ $plan->party->name }}</p>
                        <p class="text-xs text-gray-500">{{ $plan->code }} · {{ __('instalments.show.bought_on') }} {{ Display::date($plan->bought_on) }}</p>
                        <p class="mt-1 text-xs"><span @class(['rounded-full px-2 py-0.5', 'bg-emerald-50 text-emerald-700' => ! $plan->isCancelled(), 'bg-gray-200 text-gray-700' => $plan->isCancelled()])>{{ __('instalments.plan_states.'.$plan->state) }}@if ($plan->ended_on) · {{ Display::date($plan->ended_on) }}@endif</span></p>
                    </div>
                    <div class="text-right"><p class="text-xs text-gray-500">{{ __('instalments.show.left') }}</p><p @class(['text-2xl font-bold', 'text-red-700' => $money['left'] > 0])>{{ Money::show($money['left']) }}</p>
                        @if ($money['left'] > $money['owed'])<p class="text-xs text-gray-500">{{ __('instalments.show.owed') }}: {{ Money::show($money['owed']) }}</p>@endif</div>
                </div>
                @unless ($plan->isCancelled())
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-gray-100" aria-hidden="true"><div class="h-2 rounded-full bg-emerald-600" style="width: {{ count($rows) ? round($paidRows * 100 / count($rows)) : 0 }}%"></div></div>
                    <p class="mt-1 text-xs text-gray-600">{{ __('instalments.show.progress', ['count' => Display::number(count($rows)), 'paid' => Display::number($paidRows)]) }}</p>
                @endunless
                @if ($plan->is_opening)<p class="mt-3 rounded-lg bg-indigo-50 px-3 py-2 text-sm text-indigo-900">{{ __('instalments.show.opening_note') }}</p>@endif
                <div class="mt-4 flex flex-wrap gap-2">
                    @if ($mayPay)<a href="#pay" class="btn-primary">{{ __('instalments.pay.title') }}</a>@endif
                    @if ($plan->isActive() && Access::allows('core.ledger.instalment.update'))<a href="{{ route('panel.instalments.change', $plan) }}" class="btn-secondary">{{ __('instalments.change.title') }}</a>@endif
                    <a href="{{ route('panel.instalments.print_plan', $plan) }}" class="btn-secondary">{{ __('instalments.print') }}</a>
                </div>
            </section>

            @if ($mayPay)
                <section class="card" id="pay" aria-labelledby="pay-title">
                    <h2 id="pay-title" class="font-semibold">{{ __('instalments.pay.title') }}</h2>
                    @if ($late > 0)<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('instalments.pay.late', ['amount' => Money::show($late)]) }}</p>@endif
                    @if ($next)<p class="mt-2 text-sm text-gray-600">{{ __('instalments.pay.next', ['amount' => Money::show($next['left']), 'date' => $day($next['due_on'])]) }}</p>@endif
                    <form method="POST" action="{{ route('panel.instalments.pay', $plan) }}" class="mt-3 grid gap-4 sm:grid-cols-2" novalidate>
                        @csrf
                        <input type="hidden" name="key" value="{{ (string) \Illuminate\Support\Str::uuid7() }}">
                        <x-form.number name="amount" :label="__('instalments.fields.amount')" :value="$next ? Money::toTaka($next['left']) : null" :help="__('instalments.help.amount')" required />
                        <x-form.select name="account_id" :label="__('instalments.fields.pay_account_id')" :options="$accounts" :value="$defaultAccount" required />
                        @include('funds::partials.pick', ['selected' => $plan->firstVoucher?->fund_id])
                        <x-form.date name="voucher_date" :label="__('instalments.fields.voucher_date')" :value="$today" :max="$today" required />
                        <x-form.text name="notes" :label="__('instalments.fields.notes')" maxlength="500" />
                        <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('instalments.pay.button') }}</button></div>
                    </form>
                    <details class="mt-4 border-t border-gray-100 pt-3" id="settle" @if ($errors->hasAny(['settle_amount', 'settle_account_id', 'settle_voucher_date'])) open @endif>
                        <summary class="cursor-pointer font-medium">{{ __('instalments.settle.title') }}</summary>
                        <p class="mt-2 text-sm text-gray-600">{{ __('instalments.settle.intro', ['least' => Money::show($early['least']), 'fair' => Money::show($early['fair']), 'most' => Money::show($early['most'])]) }}</p>
                        <form method="POST" action="{{ route('panel.instalments.settle', $plan) }}" class="mt-3 grid gap-4 sm:grid-cols-2" novalidate>
                            @csrf
                            <input type="hidden" name="settle_key" value="{{ (string) \Illuminate\Support\Str::uuid7() }}">
                            @if ($plan->firstVoucher?->fund_id)<input type="hidden" name="fund_id" value="{{ $plan->firstVoucher->fund_id }}">@if ($errors->has('fund_sure'))<label class="flex items-center gap-2 text-sm font-medium sm:col-span-2"><input type="checkbox" name="fund_sure" value="1" class="h-5 w-5"> {{ __('funds.sure') }}</label>@endif @endif
                            <x-form.number name="settle_amount" :label="__('instalments.fields.settle_amount')" :value="Money::toTaka($early['fair'])" required />
                            <x-form.select name="settle_account_id" :label="__('instalments.fields.pay_account_id')" :options="$accounts" :value="$defaultAccount" required />
                            <x-form.date name="settle_voucher_date" :label="__('instalments.fields.voucher_date')" :value="$today" :max="$today" required />
                            <x-form.text name="settle_notes" :label="__('instalments.fields.notes')" maxlength="500" />
                            <div class="sm:col-span-2"><button type="submit" class="btn-secondary">{{ __('instalments.settle.button') }}</button></div>
                        </form>
                    </details>
                </section>
            @endif

            @unless ($plan->isCancelled())<section class="card" aria-labelledby="rows-title"><h2 id="rows-title" class="mb-2 font-semibold">{{ __('instalments.show.rows') }}</h2>@include('instalments::partials.rows')</section>@endunless
        </div>

        <aside class="space-y-4">
            <section class="card text-sm">
                <dl class="space-y-2">
                    @foreach (array_filter([
                        [$plan->is_opening ? 'price_opening' : 'price', $plan->price_paisa, true], ['down', $plan->down_paisa, ! $plan->is_opening], ['over', $plan->charge_paisa - $plan->rebate_paisa, true],
                        ['whole', $plan->price_paisa + $plan->charge_paisa - $plan->rebate_paisa, true], ['paid', $money['paid'], true], ['interest_paid', $money['interest'], $plan->charge_paisa > 0], ['rebate', $plan->rebate_paisa, $plan->rebate_paisa > 0],
                    ], fn ($r) => $r[2]) as [$key, $value])
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('instalments.show.'.$key) }}</dt><dd class="font-medium">{{ Money::show($value) }}</dd></div>
                    @endforeach
                </dl>
                <dl class="mt-3 space-y-2 border-t border-gray-100 pt-3">
                    <div><dt class="text-gray-500">{{ __('instalments.show.thing') }}</dt><dd class="font-medium">@if ($assetUrl)<a href="{{ $assetUrl }}" class="hover:underline">{{ $plan->asset->label() }}</a>@else{{ $plan->asset->label() }}@endif</dd></div>
                    <div><dt class="text-gray-500">{{ __('instalments.show.seller') }}</dt><dd class="font-medium">@if (Access::allows('core.party.party.view'))<a href="{{ route('panel.parties.show', $plan->party) }}" class="hover:underline">{{ $plan->party->name }}</a>@else{{ $plan->party->name }}@endif</dd></div>
                    <div><dt class="text-gray-500">{{ __('instalments.show.often') }}</dt><dd>{{ __('instalments.how_often.'.$plan->freq.($plan->every > 1 ? '_n' : ''), ['n' => Display::number($plan->every)]) }}. {{ $plan->remind_before_days > 0 ? __('instalments.show.remind', ['days' => Display::number($plan->remind_before_days)]) : __('instalments.show.remind_day') }}</dd></div>
                    @if ($plan->account)<div><dt class="text-gray-500">{{ __('instalments.show.account') }}</dt><dd>{{ $plan->account->label() }}</dd></div>@endif
                    @if ($plan->notes)<div><dt class="text-gray-500">{{ __('instalments.fields.notes') }}</dt><dd class="whitespace-pre-line">{{ $plan->notes }}</dd></div>@endif
                    @if ($plan->creator)<div class="text-gray-500">{{ __('instalments.show.written_by', ['name' => $plan->creator->name]) }}</div>@endif
                </dl>
            </section>

            <section class="card text-sm" aria-labelledby="vouchers-title"><h2 id="vouchers-title" class="mb-2 font-semibold">{{ __('instalments.show.vouchers') }}</h2>
                <ul class="divide-y divide-gray-100">
                    @foreach ($vouchers as $voucher)
                        <li @class(['flex items-start justify-between gap-2 py-2', 'text-gray-400' => ! $voucher->isPosted()])>
                            <span><a href="{{ route('panel.vouchers.show', $voucher) }}" class="underline">{{ $voucher->number }}</a><span class="block text-xs">{{ Vouchers::label($voucher->voucher_type) }} · {{ Display::date($voucher->voucher_date) }}</span></span>
                            <span class="text-right">{{ Money::show($voucher->voucher_type === 'asset_instalment' ? $sum($voucher) : (int) $plan->price_paisa) }}@unless ($voucher->isPosted())<span class="block text-xs">{{ __('instalments.show.reversed') }}</span>@endunless</span>
                        </li>
                    @endforeach
                </ul>
            </section>

            @if ($changes->isNotEmpty())
                <section class="card text-sm" aria-labelledby="history-title"><h2 id="history-title" class="mb-2 font-semibold">{{ __('instalments.show.history') }}</h2>
                    @foreach ($changes as $change)
                        <div class="border-t border-gray-100 py-2 first:border-0"><p class="font-medium">{{ $change->reason }}</p><p class="text-xs text-gray-500">{{ Display::date($change->created_at->timezone('Asia/Dhaka')) }}@if ($change->creator) · {{ $change->creator->name }}@endif</p>
                            @foreach (['was' => $change->before, 'now' => $change->after] as $when => $t)<p class="mt-1 text-xs text-gray-700">{{ __('instalments.show.'.$when) }}: {{ __('instalments.show.terms', ['open' => Display::number($t['open']), 'each' => Money::show((int) $t['each_paisa']), 'next' => $day($t['next_on']), 'last' => $day($t['last_on']), 'left' => Money::show((int) $t['left_paisa'])]) }}</p>@endforeach</div>
                    @endforeach
                </section>
            @endif

            @allowed('core.ledger.instalment.reverse')
                @if ($reverseBlock)<p class="card text-sm text-gray-600">{{ $reverseBlock }}</p>
                @elseif ($paidVouchers->isNotEmpty())
                    <details class="card text-sm" @if ($errors->hasAny(['reason', 'voucher_id'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('instalments.reverse.title') }}</summary>
                        <p class="help">{{ __('instalments.reverse.help') }}</p>
                        <form method="POST" action="{{ route('panel.instalments.reverse', $plan) }}" class="mt-3 space-y-3" novalidate>@csrf
                            <x-form.select name="voucher_id" :label="__('instalments.fields.voucher_id')" required :value="(string) $paidVouchers->last()->id" :options="$paidVouchers->reverse()->mapWithKeys(fn ($v) => [(string) $v->id => $v->number.' · '.Money::show($sum($v))])->all()" />
                            <x-form.text name="reason" :label="__('instalments.fields.reason')" required maxlength="250" />
                            <button type="submit" class="btn-danger">{{ __('instalments.reverse.button') }}</button>
                        </form></details>
                @elseif ($plan->isActive())
                    <details class="card text-sm" @if ($errors->has('cancel_reason')) open @endif><summary class="cursor-pointer font-semibold">{{ __('instalments.cancel.title') }}</summary>
                        <p class="help">{{ __('instalments.cancel.help') }}</p>
                        <form method="POST" action="{{ route('panel.instalments.cancel', $plan) }}" class="mt-3 space-y-3" novalidate>@csrf
                            <x-form.text name="cancel_reason" :label="__('instalments.fields.cancel_reason')" required maxlength="250" />
                            <button type="submit" class="btn-danger">{{ __('instalments.cancel.button') }}</button>
                        </form></details>
                @endif
            @endallowed
        </aside>
    </div>
</x-layouts.panel>
