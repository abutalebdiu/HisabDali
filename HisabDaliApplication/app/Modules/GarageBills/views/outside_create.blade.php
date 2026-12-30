{{-- M84.03 Parts bought at one shop, for one or several vehicles (/panel/garage_outside/create?job=…&line=…). The first row stands open. Needs $jobs, $waiting (parts on cards without a cost), $job, $line, $suppliers, $others, $accounts, $cash, $today, $rows, $key. Added by hand (batch 47). --}}
@php
    $said = fn (int $i) => collect(['line_id', 'name', 'cost', 'price'])->contains(fn ($k) => filled(old("rows.$i.$k"))) || $errors->has("rows.$i.*"); $moreOpen = collect(range(1, $rows - 1))->contains($said);
    $new = filled(old('shop_name')) || $errors->has('shop_name') || $errors->has('shop_mobile') || $suppliers + $others === []; $pay = in_array(old('pay'), ['part', 'later'], true) ? old('pay') : 'now';
@endphp
<x-layouts.panel :title="__('garage_bills.outside.new')">
    <p class="mb-1 text-sm"><a href="{{ $job ? route('panel.garage_jobs.show', $job) : route('panel.garage_outside.index') }}" class="btn-link !px-0">← {{ $job ? __('garage_bills.show.job') : __('garage_bills.outside.title') }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('garage_bills.outside.new') }}</h1><p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('garage_bills.outside.help') }}</p>
    <form method="POST" action="{{ route('panel.garage_outside.store') }}" class="max-w-2xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @foreach (['form', 'rows', 'line'] as $field)@error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
        @for ($i = 0; $i < $rows; $i++)
            @if ($i === 1)<details class="card" @if ($moreOpen) open @endif><summary class="cursor-pointer font-semibold">+ {{ __('garage_bills.outside.more') }}</summary>@endif
            <fieldset @class(['card' => $i === 0, 'border-t border-gray-100 pt-3 mt-3' => $i > 0])><legend class="sr-only">{{ __('garage_bills.outside.row', ['n' => \App\Support\Display::number($i + 1)]) }}</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    @if ($waiting !== [])<x-form.select :name="'rows['.$i.'][line_id]'" :label="__('garage_bills.fields.line_id')" :options="['' => __('garage_bills.outside.choose_line')] + $waiting" :value="$i === 0 ? $line?->getKey() : null" />@endif
                    <x-form.select :name="'rows['.$i.'][job_id]'" :label="__('garage_bills.fields.job_id')" :options="['' => __('garage_bills.outside.choose_job')] + $jobs" :value="$job" />
                    <x-form.text :name="'rows['.$i.'][name]'" :label="__('garage_bills.fields.name')" maxlength="120" />
                </div>
                <div class="mt-3 grid grid-cols-3 gap-3"><x-form.number :name="'rows['.$i.'][qty]'" :label="__('garage_bills.fields.qty')" :decimals="3" :value="$i === 0 && $line === null ? 1 : null" /><x-form.number :name="'rows['.$i.'][cost]'" :label="__('garage_bills.fields.cost')" /><x-form.number :name="'rows['.$i.'][price]'" :label="__('garage_bills.fields.price')" /></div>
                @if ($i === 0)<p class="help">{{ __('garage_bills.outside.price_help') }}</p>@endif
            </fieldset>
            @if ($i === $rows - 1 && $i > 0)</details>@endif
        @endfor
        <section class="card space-y-3">
            <fieldset><legend class="label">{{ __('garage_bills.fields.pay') }}</legend>@foreach (['now', 'part', 'later'] as $one)<label class="flex items-center gap-2 py-1.5"><input type="radio" name="pay" value="{{ $one }}" class="size-5" @checked($pay === $one)> {{ __('garage_bills.outside.pay.'.$one) }}</label>@endforeach<p class="help">{{ __('garage_bills.outside.pay_help') }}</p></fieldset>
            <x-form.number name="paid" :label="__('garage_bills.outside.paid_now')" />
            <div class="grid grid-cols-2 gap-3"><x-form.select name="account_id" :label="__('garage_bills.fields.account_id')" :options="$accounts" :value="$cash" /><x-form.date name="day" :label="__('garage_bills.fields.day')" :value="$today" /></div>
            @if ($suppliers + $others !== [])<div><label for="party_id" class="label">{{ __('garage_bills.fields.party_id') }}</label><select id="party_id" name="party_id" class="input"><option value="">{{ __('garage_bills.outside.choose_shop') }}</option>
                @foreach ($suppliers as $id => $name)<option value="{{ $id }}" @selected(old('party_id') === (string) $id)>{{ $name }}</option>@endforeach
                @if ($others !== [])<optgroup label="{{ __('garage_bills.outside.others') }}">@foreach ($others as $id => $name)<option value="{{ $id }}" @selected(old('party_id') === (string) $id)>{{ $name }}</option>@endforeach</optgroup>@endif</select>@error('party_id')<p class="error">{{ $message }}</p>@enderror</div>@endif
            <details @if ($new) open @endif><summary class="cursor-pointer py-1 text-sm font-medium text-emerald-700">+ {{ __('garage_bills.outside.new_shop') }}</summary><div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.text name="shop_name" :label="__('garage_bills.fields.shop_name')" maxlength="100" /><x-form.mobile name="shop_mobile" :label="__('garage_bills.fields.shop_mobile')" /></div><p class="help">{{ __('garage_bills.outside.shop_help') }}</p></details>
        </section>
        <button type="submit" class="btn-primary w-full !py-3 text-base sm:w-auto">{{ __('garage_bills.outside.save') }}</button>
    </form>
</x-layouts.panel>
