{{-- M70.02 "কত তৈরি হলো": good and spoilt pieces, what was really used (when asked for, or when no list stands), what is left over. Needs $order, $made, $day, $today, $typed, $lined, $hasList, $sees, $have, $short, $mayShort, $materials, $units, $leftovers, $stores, $mainStore, $free, $formKey. Added by hand (batch 41). --}}
@php
    use App\Modules\FactoryOrders\Models\FactoryRun; use App\Modules\Stock\Support\Num; use App\Support\Display;
    $unit = $order->item->unitSymbol(); $q = fn (int $milli) => Display::quantity(Num::format($milli, 3)); $code = Display::digits((string) $order->operation->code); $left = max(0, $order->milli() - $made['good']);
    $reasons = collect(FactoryRun::REASONS)->mapWithKeys(fn ($r) => [$r => __('factory_orders.reasons.'.$r)])->all(); $leftOpen = ($typed['leftover']['item_id'] ?? '') !== '' || old('leftover.item_id') || $errors->has('leftover.*');
@endphp
<x-layouts.panel :title="__('factory_orders.write_made')">
    <a href="{{ route('panel.factory_orders.show', $order) }}" class="btn-link !px-0">← {{ $code }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('factory_orders.write_made') }}: {{ $order->item->name }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('factory_orders.made_line', ['all' => $q($order->milli()).' '.$unit, 'good' => $q($made['good']), 'left' => $q($left)]) }}</p>

    @if ($short !== [])
        <section class="card mb-4 max-w-3xl border-amber-300 bg-amber-50 text-sm" role="status"><h2 class="font-semibold">{{ __('factory_orders.short_now') }}</h2><ul class="mt-1 list-disc pl-5">@foreach ($short as $line)<li>{{ $line }}</li>@endforeach</ul><p class="mt-2">{{ __($mayShort ? 'factory_orders.short_may' : 'factory_orders.short_no') }}</p></section>
    @endif

    <form method="POST" action="{{ route('panel.factory_orders.made.store', $order) }}" class="max-w-3xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $formKey }}">
        <section class="card space-y-4">
            <div class="grid grid-cols-2 gap-4">
                <x-form.number name="good" :label="__('factory_orders.fields.good').' ('.$unit.')'" :decimals="3" :value="$typed['good']" class="text-lg" />
                <x-form.number name="spoilt" :label="__('factory_orders.fields.spoilt').' ('.$unit.')'" :decimals="3" :value="$typed['spoilt']" class="text-lg" />
            </div>
            @include('dairy_cows::partials.radios', ['name' => 'spoilt_reason', 'label' => __('factory_orders.fields.spoilt_reason'), 'options' => $reasons, 'value' => $typed['spoilt_reason']])
            <p class="help !mt-1">{{ __('factory_orders.help.spoilt') }}</p>
            <div class="max-w-xs"><x-form.date name="day" :label="__('factory_orders.fields.day')" :value="$day" :max="$today" required /></div>
        </section>

        @include('work_wages::partials.who_made')
        @if ($lined)
            <section class="card space-y-3"><h2 class="font-semibold">{{ __('factory_orders.used_title') }}</h2>
                <p class="text-sm text-gray-600">{{ __($hasList ? 'factory_orders.used_help' : 'factory_orders.used_free') }}</p>
                @error('lines')<p class="error">{{ $message }}</p>@enderror
                <input type="hidden" name="lined" value="1">
                @include('factory_boms::factory_boms._lines', ['field' => 'lines', 'rows' => max(count($have) + ($hasList ? 2 : $free), count((array) old('lines', []))), 'have' => $have])
                @if ($hasList)<button type="submit" name="look" value="1" class="btn-secondary">{{ __('factory_orders.again') }}</button>@endif
            </section>
        @endif

        <details class="card" @if ($leftOpen) open @endif><summary class="cursor-pointer font-medium text-emerald-700">{{ __('factory_orders.left_title') }}</summary>
            <p class="help mt-2">{{ __('factory_orders.help.leftover') }}</p>
            <div class="mt-3 grid gap-4 sm:grid-cols-3"><x-form.select name="leftover[item_id]" :label="__('factory_orders.fields.left_item')" :options="$leftovers" :value="$typed['leftover']['item_id'] ?? null" /><x-form.number name="leftover[qty]" :label="__('factory_orders.fields.left_qty')" :decimals="3" :value="$typed['leftover']['qty'] ?? null" /><x-form.number name="leftover[taka]" :label="__('factory_orders.fields.left_taka')" :decimals="2" :value="$typed['leftover']['taka'] ?? null" /></div>
        </details>
        @if ($stores !== [])<div class="card grid gap-4 sm:grid-cols-2"><x-form.select name="store_out_id" :label="__('factory_orders.fields.store_out_id')" :options="$stores" :value="$typed['store_out_id'] ?? $mainStore" /><x-form.select name="store_in_id" :label="__('factory_orders.fields.store_in_id')" :options="$stores" :value="$typed['store_in_id'] ?? $mainStore" /></div>@endif
        <x-form.text name="note" :label="__('factory_orders.fields.run_note')" :value="$typed['note']" maxlength="200" />
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('factory_orders.save_made') }}</button>@if (! $lined && $sees)<button type="submit" name="look" value="1" class="btn-secondary">{{ __('factory_orders.look') }}</button>@endif</div>
        @if (! $lined)<p class="help !mt-1">{{ __($sees ? 'factory_orders.look_help' : 'factory_orders.by_list') }}</p>@endif
    </form>
</x-layouts.panel>
