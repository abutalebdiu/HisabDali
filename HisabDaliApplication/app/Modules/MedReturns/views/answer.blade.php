{{-- M83.04 What the company said: one answer for all, or line by line; money, other goods, no. Needs what MedReturnController::answer gives. Works without javascript. Written by hand (batch 46). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Display; $all = is_string(old('all')) ? old('all') : ''; @endphp
<x-layouts.panel :title="__('med_returns.answer.title')">
    <a href="{{ route('panel.med_returns.show', $paper) }}" class="btn-link !px-0">← {{ __('med_returns.paper_no', ['no' => Display::number($paper->number)]) }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('med_returns.answer.title') }}</h1>
    <p class="mb-3 text-gray-700">{{ $paper->party->name }}</p>
    <form method="POST" action="{{ route('panel.med_returns.answer.store', $paper) }}" class="max-w-3xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $formKey }}">
        @error('form')<p class="error">{{ $message }}</p>@enderror @error('rows')<p class="error">{{ $message }}</p>@enderror
        <fieldset class="card"><legend class="sr-only">{{ __('med_returns.answer.all') }}</legend><p class="mb-1 font-semibold" aria-hidden="true">{{ __('med_returns.answer.all') }}</p>
            @foreach (['' => __('med_returns.answer.one_by_one')] + \Illuminate\Support\Arr::only(__('med_returns.how'), ['money', 'lost', 'back']) as $key => $label)<label class="flex items-center gap-3 py-1.5"><input type="radio" name="all" value="{{ $key }}" class="h-5 w-5" @checked($all === (string) $key)> {{ $label }}</label>@endforeach
        </fieldset>
        <section><h2 class="font-semibold">{{ __('med_returns.answer.each') }}</h2><p class="help mb-2">{{ __('med_returns.answer.help') }}</p>
            @foreach ($paper->lines as $line)
                @continue(! isset($open[(string) $line->id]))
                @php $i = (string) $line->id; $o = $open[$i]; $u = $units[(string) $line->item_id]['units']; $how = is_string(old("rows.$i.how")) ? old("rows.$i.how") : ''; $came = $how === 'goods' || $errors->has("rows.$i.came_*"); @endphp
                <div class="card mb-3 space-y-2">
                    <p><span class="font-medium">{{ $line->item->name }}</span><span class="block text-sm text-gray-600">{{ __('med_returns.create.batch', ['no' => $line->lot->lot_no]) }} · {{ __('med_returns.why.'.$line->why) }} · {{ __('med_returns.answer.waits', ['qty' => StockQty::text($line->item, Num::format($o['qty'], 3))]) }}@if ($mayCost) · {{ __('med_returns.cost', ['sum' => Money::show($o['cost'])]) }}@endif</span></p>
                    <div><label for="how_{{ $i }}" class="label">{{ __('med_returns.fields.how') }}</label><select id="how_{{ $i }}" name="rows[{{ $i }}][how]" class="input"><option value="">{{ __('med_returns.wait') }}</option>@foreach (__('med_returns.how') as $key => $label)@if ($key !== 'back' || $line->why !== 'spoilt' || $line->lot->isExpired($today))<option value="{{ $key }}" @selected($how === $key)>{{ $label }}</option>@endif @endforeach</select>@error("rows.$i.how")<p class="error">{{ $message }}</p>@enderror</div>
                    <div class="grid grid-cols-2 gap-2"><x-form.number :name="'rows['.$i.'][qty]'" :label="__('med_returns.fields.qty')" :value="rtrim(rtrim(Num::format($o['qty'], 3), '0'), '.')" :decimals="3" /><x-form.select :name="'rows['.$i.'][unit_id]'" :label="__('med_returns.fields.unit_id')" :options="$u" :value="(string) $line->item->base_unit_id" /></div>
                    <details @if ($came) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('med_returns.answer.came') }}</summary><p class="help my-2">{{ __('med_returns.answer.came_help') }}</p>
                        <div class="grid grid-cols-2 gap-2"><x-form.number :name="'rows['.$i.'][came_qty]'" :label="__('med_returns.fields.came_qty')" :decimals="3" /><x-form.select :name="'rows['.$i.'][came_unit_id]'" :label="__('med_returns.fields.came_unit_id')" :options="$u" :value="(string) $line->item->base_unit_id" />
                            <x-form.text :name="'rows['.$i.'][came_lot]'" :label="__('med_returns.fields.came_lot')" maxlength="40" /><x-form.date :name="'rows['.$i.'][came_expires_on]'" :label="__('med_returns.fields.came_expires_on')" />
                            <x-form.number :name="'rows['.$i.'][came_sum]'" :label="__('med_returns.fields.came_sum')" /></div></details>
                </div>
            @endforeach
        </section>
        <section class="card space-y-3"><div><h2 class="font-semibold">{{ __('med_returns.answer.money') }}</h2><p class="help">{{ __('med_returns.answer.money_help') }}</p></div>
            <div class="grid gap-3 sm:grid-cols-2"><div><x-form.number name="less" :label="__('med_returns.fields.less')" />@if ($owed !== null)<p class="help">{{ __('med_returns.answer.owed', ['sum' => Money::show(max(0, $owed))]) }} {{ __('med_returns.answer.more') }}</p>@endif</div><x-form.number name="cash" :label="__('med_returns.fields.cash')" /><x-form.select name="account_id" :label="__('med_returns.fields.account_id')" :options="$accounts" :value="$cash" /></div>
            <p class="text-sm text-gray-600">{{ __('med_returns.answer.diff') }}</p></section>
        <section class="card grid gap-3 sm:grid-cols-2"><x-form.date name="answered_on" :label="__('med_returns.fields.answered_on')" :value="$today" :max="$today" required /><x-form.text name="note" :label="__('med_returns.fields.note')" maxlength="300" /><p class="text-sm text-gray-600 sm:col-span-2">{{ __('med_returns.answer.back_help') }}</p></section>
        <button type="submit" class="btn-primary w-full justify-center !py-3 sm:w-auto">{{ __('med_returns.answer.save') }}</button>
    </form>
</x-layouts.panel>
