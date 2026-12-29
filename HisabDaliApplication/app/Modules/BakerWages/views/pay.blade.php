{{-- M67.05 Give the money, or an advance (/panel/baker_wages/pay?person=…). Needs what BakerWageReckonController::pay gives. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; $again = is_string(old('form_key')); @endphp
<x-layouts.panel :title="__('baker_wages.pay.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('baker_wages.pay.title') }}@if ($one): {{ $one->name }}@endif</h1>
    @include('baker_wages::partials.nav', ['at' => 'pay'])
    @if ($people->isEmpty())<p class="card mb-4 max-w-3xl text-gray-600">{{ __('baker_wages.pay.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.baker_wages.pay.store', array_filter(['person' => $one?->getKey()])) }}" class="max-w-3xl space-y-3" novalidate>@csrf <input type="hidden" name="form_key" value="{{ $again ? old('form_key') : $formKey }}">
            @error('pay')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($people as $p) @php $id = (string) $p->getKey(); $due = $owed[$id] ?? 0; $on = $again ? (bool) old("pay.$id.on") : true; @endphp
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3"><label class="flex min-w-0 flex-1 items-center gap-3"><input type="checkbox" name="pay[{{ $id }}][on]" value="1" class="h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @checked($on)><span class="min-w-0"><span class="block font-medium">{{ $p->name }}</span><span class="text-sm">@include('baker_wages::partials.owed', ['paisa' => $due])</span></span></label>
                        <div class="w-32"><x-form.number :name="'pay['.$id.'][amount]'" :value="$due > 0 ? Money::toTaka($due) : null" :aria-label="__('baker_wages.fields.amount').': '.$p->name" /></div>
                        @error("pay.$id")<p class="error w-full" role="alert">{{ $message }}</p>@enderror</li>
                @endforeach
            </ul>
            <div class="card grid gap-3 sm:grid-cols-2">
                <x-form.select name="account_id" :label="__('baker_wages.fields.account_id')" :options="$accounts" :value="$account" required /><x-form.date name="day" :label="__('baker_wages.fields.day')" :value="$today" required />
                <div class="sm:col-span-2"><x-form.text name="note" :label="__('baker_wages.fields.note')" maxlength="120" /></div>
                @if ($errors->has('ahead') || old('ahead') || ($one && ($owed[(string) $one->getKey()] ?? 0) <= 0))<div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm sm:col-span-2">@error('ahead')<p role="alert">{{ $message }}</p>@enderror<label class="mt-1 flex items-center gap-2 font-medium"><input type="checkbox" name="ahead" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(old('ahead'))>{{ __('baker_wages.pay.ahead') }}</label><p class="help">{{ __('baker_wages.pay.ahead_help') }}</p></div>@endif
            </div>
            <button type="submit" class="btn-primary py-3">{{ __('baker_wages.buttons.pay_now') }}</button>
        </form>
    @endif
    @if ($one === null && $names !== [] && \App\Modules\BakerWages\Support\Makers::hrOn(\App\Support\Access\CurrentBusiness::get()))<section class="card mt-4 max-w-3xl"><h2 class="font-semibold">{{ __('baker_wages.pay.ahead_to') }}</h2><p class="help">{{ __('baker_wages.pay.ahead_help') }}</p><p class="mt-2 flex flex-wrap gap-2">@foreach ($names as $id => $name)<a href="{{ route('panel.baker_wages.pay', ['person' => $id]) }}" class="btn-secondary">{{ $name }}</a>@endforeach</p></section>@endif
</x-layouts.panel>
