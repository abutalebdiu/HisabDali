{{-- M48.07 One asset of the mosque: papers, use, rent and what came in (/panel/mosque_assets/{asset}). Needs what AssetsController::show gives. Added by hand (batch 30). --}}
@php
    use App\Models\Document; use App\Modules\Ledger\Support\Money; use App\Modules\MosqueAssets\Support\AssetsBook; use App\Support\Display;
    $f = fn (string $key) => __('mosque_assets.fields.'.$key); $date = fn ($day) => $day ? Display::date($day) : null; $live = $asset->isActive();
    $facts = array_filter($place ? ['area_value' => AssetsBook::area($asset, $business), 'address' => $asset->address ?: $asset->placeLabel(), 'used_for' => $row->used_for ? __('mosque_assets.uses.'.$row->used_for) : null, 'mouza' => $row->mouza, 'dag' => Display::digits((string) $row->dag), 'khatian' => Display::digits((string) $row->khatian), 'deed_no' => Display::digits((string) $row->deed_no), 'deed_on' => $date($row->deed_on), 'waqf_no' => Display::digits((string) $row->waqf_no), 'mutawalli' => $row->mutawalli]
        : ['pieces' => $row->pieces !== null ? Display::number((string) $row->pieces) : null, 'kept_at' => $row->kept_at, 'condition' => $row->condition ? __('mosque_assets.conditions.'.$row->condition) : null, 'looked_on' => $date($row->looked_on)], fn ($v) => filled($v));
    $came = array_filter(['came' => $row->came ? __('mosque_assets.came.'.$row->came) : null, 'came_by' => $row->came_by, 'came_on' => $date($row->came_on), 'cost' => $asset->purchase_cost_paisa ? Money::show($asset->purchase_cost_paisa) : null]);
    $rented = $place && ($row->rent_paisa !== null || filled($row->used_by) || filled($row->rent_words));
@endphp
<x-layouts.panel :title="$asset->name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mosque_assets.index', $place ? [] : ['group' => 'things']) }}" class="btn-link !px-0">← {{ __('mosque_assets.title') }}</a></p>
    <div class="mb-3 flex max-w-3xl flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $asset->name }}</h1><p class="text-gray-700">{{ $asset->typeLabel() }} · {{ Display::digits((string) $asset->code) }}</p>
            @unless ($live)<p class="text-sm text-gray-600">{{ __('assets.statuses.'.$asset->status) }}@if ($asset->status_on), {{ Display::date($asset->status_on) }}@endif @if ($asset->status_reason): {{ $asset->status_reason }}@endif</p>@endunless</div>
        @if ($manage && $live)<a href="{{ route('panel.mosque_assets.edit', $asset) }}" class="btn-secondary">{{ __('mosque_assets.buttons.change') }}</a>@endif
    </div>
    @foreach (['form', 'reason'] as $e)@error($e)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($row->dispute)<section class="mb-4 max-w-3xl rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900"><h2 class="font-semibold">{{ __('mosque_assets.sections.dispute') }}</h2><p class="whitespace-pre-line">{{ $row->dispute }}</p></section>@endif

    <div class="max-w-3xl space-y-4">
        <section class="card">
            @if ($facts === [] && $came === [])<p class="text-sm text-gray-600">{{ __('mosque_assets.nothing_written') }}</p>@endif
            <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">@foreach ($facts + $came as $key => $value)<div><dt class="text-gray-600">{{ $f($key) }}</dt><dd class="font-medium">{{ $value }}</dd></div>@endforeach</dl>
            @if ($asset->notes)<p class="mt-3 whitespace-pre-line text-sm text-gray-700">{{ $asset->notes }}</p>@endif
            @if ($more)<p class="mt-3 text-sm"><a href="{{ $more }}" class="btn-link !px-0">{{ __('mosque_assets.buttons.more') }}</a></p>@endif
        </section>

        @if ($papers !== [])
            <section id="papers" class="card"><h2 class="font-semibold">{{ __('mosque_assets.papers.title') }}</h2><p class="text-sm text-gray-600">{{ __('mosque_assets.papers.help') }}</p>
                <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($papers as $p)<li class="flex flex-wrap items-center justify-between gap-2 py-2"><span>{{ $p['label'] }}@if ($p['document'])<span class="block text-emerald-800">{{ __('mosque_assets.papers.there') }}</span>@elseif ($p['absent'])<span class="block text-gray-600">{{ __('mosque_assets.papers.absent') }}</span>@else<span class="block text-amber-800">{{ __('mosque_assets.papers.missing') }}</span>@endif</span>
                    <span class="flex flex-wrap items-center gap-2">@if ($p['document'])<a href="{{ route('panel.documents.show', $p['document']) }}" class="btn-link !px-0">{{ __('mosque_assets.buttons.see') }}</a>@elseif ($live)
                        @if ($mayPaper)<a href="{{ route('panel.documents.create', ['owner' => $owner, 'kind' => $p['key'], 'back' => '/panel/mosque_assets/'.$asset->getKey()]) }}" class="btn-secondary">{{ __('mosque_assets.buttons.paper_add') }}</a>@endif
                        @if ($manage)<form method="POST" action="{{ route('panel.mosque_assets.paper', $asset) }}">@csrf<input type="hidden" name="kind" value="{{ $p['key'] }}"><input type="hidden" name="absent" value="{{ $p['absent'] ? 0 : 1 }}"><button type="submit" class="btn-link !px-0 text-xs">{{ __('mosque_assets.buttons.'.($p['absent'] ? 'not_absent' : 'absent')) }}</button></form>@endif
                    @endif</span></li>@endforeach</ul></section>
        @endif
        @include('documents::partials.attached', ['owner' => $asset])

        @if ($place || $thisYear || $lastYear)
            <section id="income" class="card"><h2 class="font-semibold">{{ __('mosque_assets.sections.rent') }}</h2>
                @if ($rented)<p class="mt-1 text-sm text-gray-700">{{ implode(' · ', array_filter([$row->used_by, AssetsBook::rentWords($row), $row->rent_from ? __('mosque_assets.rent.from', ['date' => Display::date($row->rent_from)]) : null, $row->rent_words])) }}</p>@endif
                <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">
                    <div><dt class="text-gray-600">{{ __('mosque_assets.income.agreed') }}</dt><dd class="font-semibold tabular-nums">{{ $agreed === null ? '—' : Money::show($agreed) }}</dd></div>
                    <div><dt class="text-gray-600">{{ __('mosque_assets.income.in_year', ['year' => Display::digits((string) $year)]) }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($thisYear) }}</dd></div>
                    <div><dt class="text-gray-600">{{ __('mosque_assets.income.in_year', ['year' => Display::digits((string) ($year - 1))]) }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($lastYear) }}</dd></div>
                </dl>
                @if ($incomes->isNotEmpty())<ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($incomes as $v)<li class="flex justify-between gap-3 py-2"><span>@if ($vouchers)<a href="{{ route('panel.vouchers.show', $v) }}" class="hover:underline">{{ Display::date($v->voucher_date) }}</a>@else{{ Display::date($v->voucher_date) }}@endif @if ($v->notes)<span class="block text-gray-600">{{ $v->notes }}</span>@endif</span><span class="shrink-0 font-semibold tabular-nums">{{ Money::show((int) $v->total_paisa) }}</span></li>@endforeach</ul>@endif
                @if ($manage && $live && $accounts !== [])
                    <details class="mt-3 border-t border-gray-100 pt-3" @if ($errors->hasAny(['amount', 'day', 'account_id', 'fund_id', 'words'])) open @endif><summary class="cursor-pointer font-medium text-emerald-800">+ {{ __('mosque_assets.buttons.income') }}</summary>
                        <form method="POST" action="{{ route('panel.mosque_assets.income', $asset) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
                            <x-form.number name="amount" :label="$f('amount')" :value="$row->rent_per === 'month' ? Money::toTaka($row->rent_paisa) : null" required />
                            <x-form.date name="day" :label="$f('day')" :value="$today" required />
                            <x-form.select name="account_id" :label="$f('account_id')" :options="$accounts" :value="$account" required />
                            @include('funds::partials.pick')
                            <x-form.text name="words" :label="$f('words')" maxlength="200" :placeholder="__('mosque_assets.examples.words')" />
                            <div class="self-end"><button type="submit" class="btn-primary">{{ __('mosque_assets.buttons.income_keep') }}</button></div>
                            <p class="text-xs text-gray-600 sm:col-span-2">{{ __('mosque_assets.income.help') }}</p>
                        </form></details>
                @endif
            </section>
        @endif

        @if ($manage)
            <details class="card text-sm" @if ($errors->hasAny(['reason'])) open @endif><summary class="cursor-pointer font-medium">{{ __('mosque_assets.'.($live ? 'away' : 'back')) }}</summary>
                @if ($uses !== [])<ul class="mt-2 list-disc pl-5 text-gray-600">@foreach ($uses as $use)<li>{{ $use }}</li>@endforeach</ul>@endif
                <form method="POST" action="{{ route('panel.mosque_assets.away', $asset) }}" class="mt-3 flex flex-wrap items-end gap-2" novalidate>@csrf @if ($live)<div class="min-w-0 flex-1"><x-form.text name="reason" :label="$f('reason')" maxlength="250" required /></div>@endif<button type="submit" class="btn-secondary">{{ __('mosque_assets.buttons.'.($live ? 'away' : 'back')) }}</button></form>
                <form method="POST" action="{{ route('panel.mosque_assets.destroy', $asset) }}" class="mt-4 border-t border-gray-100 pt-3">@csrf @method('DELETE')<p class="text-gray-600">{{ __('mosque_assets.help.delete') }}</p><button type="submit" class="btn-link !px-0 !text-red-700">{{ __('mosque_assets.buttons.delete') }}</button></form>
            </details>
        @endif
    </div>
</x-layouts.panel>
