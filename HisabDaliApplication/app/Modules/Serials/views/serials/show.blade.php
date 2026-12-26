{{-- M63.01 One piece: which good, from whom, to whom, its warranty, all that happened to it. Needs $unit, $cost (paisa or null), $warranties, $claims, $others. Written by hand (batch 38). --}}
@php use App\Support\Access\Access; use App\Support\Display; $seesSale = Access::allows('core.sales.sale.view'); $seesBuy = Access::allows('core.purchase.purchase.view'); @endphp
<x-layouts.panel :title="$unit->number">
    <a href="{{ route('panel.serials.index') }}" class="btn-link !px-0">← {{ __('serials.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="font-mono text-xl font-semibold sm:text-2xl">{{ $unit->label() }}</h1><p class="text-gray-700">{{ $unit->item?->name }}</p></div>
        <span @class(['rounded-full px-3 py-1 text-sm', 'bg-emerald-100 text-emerald-800' => $unit->state === 'in_stock', 'bg-gray-100 text-gray-700' => $unit->state !== 'in_stock'])>{{ __('serials.states.'.$unit->state) }}</span>
    </div>
    <div class="grid max-w-4xl gap-4 lg:grid-cols-2">
        <dl class="card grid grid-cols-[8rem_1fr] gap-x-4 gap-y-2 text-sm">
            <dt class="text-gray-600">{{ __('serials.columns.bought') }}</dt>
            <dd>@if ($unit->purchase)@if ($seesBuy)<a href="{{ route('panel.purchases.show', $unit->purchase) }}" class="btn-link !px-0">{{ $unit->purchase->number }}</a> · {{ Display::date($unit->purchase->voucher_date) }}@if ($unit->purchase->party) · {{ $unit->purchase->party->name }}@endif @else{{ Display::date($unit->purchase->voucher_date) }}@endif @else{{ __('serials.was_there') }}@endif</dd>
            @if ($cost !== null)<dt class="text-gray-600">{{ __('serials.cost') }}</dt><dd>{{ Display::money(\App\Modules\Stock\Support\Num::taka($cost)) }}</dd>@endif
            <dt class="text-gray-600">{{ __('serials.columns.sold') }}</dt>
            <dd>@if ($unit->sale)@if ($seesSale)<a href="{{ route('panel.sales.show', $unit->sale) }}" class="btn-link !px-0">{{ $unit->sale->number }}</a> · {{ Display::date($unit->sale->voucher_date) }} · {{ $unit->sale->party?->name ?? __('sales.cash_buyer') }}@else{{ Display::date($unit->sale->voucher_date) }}@endif @else—@endif</dd>
            @if ($unit->note)<dt class="text-gray-600">{{ __('serials.note') }}</dt><dd>{{ $unit->note }}</dd>@endif
        </dl>
        @allowed('commerce.phone_shop.warranty.view')
        <section class="card space-y-2 text-sm">
            <h2 class="font-semibold">{{ __('serials.warranty') }}</h2>
            @forelse ($warranties as $w)
                <p><a href="{{ route('panel.warranties.show', $w) }}" class="btn-link !px-0">{{ __('warranties.standing.'.$w->standing()) }}</a> · {{ __('warranties.until', ['day' => Display::date($w->ends_on)]) }} · {{ __('warranties.by.'.$w->given_by) }}</p>
            @empty<p class="text-gray-600">{{ __('serials.no_warranty') }}</p>@endforelse
            @foreach ($claims as $claim)<p><a href="{{ route('panel.warranty_claims.show', $claim) }}" class="btn-link !px-0">{{ __('warranty_claims.no', ['n' => Display::number($claim->no)]) }}</a> · {{ __('warranty_claims.states.'.$claim->state) }} · {{ Display::date($claim->came_on) }}</p>@endforeach
            <p class="flex flex-wrap gap-2 pt-1">
                @if ($unit->state === 'sold' && $claims->every(fn ($c) => $c->state === 'done'))@allowed('commerce.phone_shop.warranty.manage')<a href="{{ route('panel.warranty_claims.create', ['number' => $unit->number]) }}" class="btn-secondary">{{ __('serials.claim') }}</a>@endallowed @endif
                @if (Route::has('panel.repairs.index'))@allowed('commerce.phone_shop.repair.view')<a href="{{ route('panel.repairs.index', ['q' => $unit->number]) }}" class="btn-secondary">{{ __('serials.repairs') }}</a>@endallowed @endif
            </p>
        </section>
        @endallowed
    </div>
    @if ($others->isNotEmpty())<p class="card mt-4 max-w-4xl text-sm">{{ __('serials.others') }} @foreach ($others as $o)<a href="{{ route('panel.serials.show', $o) }}" class="btn-link !px-1">{{ $o->item?->name }} ({{ __('serials.states.'.$o->state) }})</a>@endforeach</p>@endif

    <section class="card mt-4 max-w-4xl text-sm">
        <h2 class="mb-2 font-semibold">{{ __('serials.history') }}</h2>
        <ul class="divide-y">
            @foreach ($unit->moves as $move)
                <li @class(['py-2', 'text-gray-500 line-through' => $move->undone_at !== null])>{{ Display::date($move->created_at->timezone('Asia/Dhaka')) }} · {{ __('serials.moves.'.$move->kind) }}@if ($move->voucher) · {{ $move->voucher->number }}@endif @if ($move->kind === 'number') · {{ __('serials.before', ['number' => $move->number]) }}@endif @if ($move->note) · {{ $move->note }}@endif</li>
            @endforeach
        </ul>
    </section>

    @allowed('commerce.phone_shop.serial.manage')
        <div class="mt-4 max-w-4xl space-y-3 text-sm">
            <details class="card" @if ($errors->hasAny(['number', 'numbers', 'number2'])) open @endif><summary class="cursor-pointer font-medium">{{ __('serials.renumber') }}</summary>
                <form method="POST" action="{{ route('panel.serials.update', $unit) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf @method('PUT')
                    <x-form.text name="number" :label="__('serials.fields.number')" :value="$unit->number" maxlength="60" required />
                    <x-form.text name="number2" :label="__('serials.fields.number2')" :value="$unit->number2" maxlength="60" />
                    @error('numbers')<p class="error sm:col-span-2">{{ $message }}</p>@enderror
                    <x-form.text name="word" id="word_number" :label="__('serials.fields.word')" :value="''" maxlength="200" required />
                    @if ($unit->kind === 'imei')<label class="flex items-center gap-2"><input type="checkbox" name="anyway" value="1" class="size-5"> {{ __('serials.anyway') }}</label>@endif
                    <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div>
                </form></details>
            @allowed('core.inventory.stock.adjust')
                @if ($unit->state === 'in_stock')
                    <details class="card"><summary class="cursor-pointer font-medium">{{ __('serials.gone') }}</summary>
                        <form method="POST" action="{{ route('panel.serials.gone', $unit) }}" class="mt-3 space-y-3" novalidate>@csrf
                            <p class="help !mt-0">{{ __('serials.gone_help') }}</p>
                            <div class="flex flex-wrap gap-3"><label class="flex min-h-11 items-center gap-2"><input type="radio" name="kind" value="adjust_out" class="size-5" checked> {{ __('serials.gone_kinds.adjust_out') }}</label><label class="flex min-h-11 items-center gap-2"><input type="radio" name="kind" value="damage" class="size-5"> {{ __('serials.gone_kinds.damage') }}</label></div>
                            <x-form.text name="word" id="word_gone" :label="__('serials.fields.word')" :value="''" maxlength="200" required />
                            <button type="submit" class="btn-primary">{{ __('serials.gone_save') }}</button>
                        </form></details>
                @elseif ($unit->state === 'gone')
                    <form method="POST" action="{{ route('panel.serials.found', $unit) }}" class="card space-y-3" novalidate>@csrf
                        <x-form.text name="word" id="word_found" :label="__('serials.found_word')" :value="''" maxlength="200" required />
                        <button type="submit" class="btn-primary">{{ __('serials.found') }}</button>
                    </form>
                @endif
            @endallowed
            @if ($unit->state === 'in_stock' && $unit->moves->every(fn ($m) => in_array($m->kind, ['came', 'number'], true)))
                <form method="POST" action="{{ route('panel.serials.destroy', $unit) }}">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-rose-700">{{ __('serials.drop') }}</button><p class="help !mt-0">{{ __('serials.drop_help') }}</p></form>
            @endif
        </div>
    @endallowed
</x-layouts.panel>
