{{-- M70.03, M71.03, M72.03 Give the money, or an advance (/panel/…_wages/pay?person=…). Needs what WorkWageReckonController::pay gives. Added by hand (batch 42). --}}
@php use App\Modules\Ledger\Support\Money; $again = is_string(old('form_key')); @endphp
<x-layouts.panel :title="__('work_wages.pay.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('work_wages.pay.title') }}@if ($one): {{ $one->name }}@endif</h1>
    @include('work_wages::partials.nav', ['at' => 'pay'])
    @if ($trade === 'brick' && $one)<p class="mb-3">@include('brick_dadons::partials.settle_link', ['partyId' => (string) $one->getKey()])</p>@endif
    @if ($people->isEmpty())<p class="card mb-4 max-w-3xl text-gray-600">{{ __('work_wages.pay.none') }}</p>
    @else
        <form method="POST" action="{{ route($base.'pay.store', array_filter(['person' => $one?->getKey()])) }}" class="max-w-3xl space-y-3" novalidate>@csrf <input type="hidden" name="form_key" value="{{ $again ? old('form_key') : $formKey }}">
            @error('pay')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($people as $p) @php $id = (string) $p->getKey(); $due = $owed[$id] ?? 0; $on = $again ? (bool) old("pay.$id.on") : true; @endphp
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3"><label class="flex min-w-0 flex-1 items-center gap-3"><input type="checkbox" name="pay[{{ $id }}][on]" value="1" class="h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @checked($on)><span class="min-w-0"><span class="block font-medium">{{ $p->name }}</span><span class="text-sm">@include('work_wages::partials.owed', ['paisa' => $due])</span></span></label>
                        <div class="w-32"><x-form.number :name="'pay['.$id.'][amount]'" :value="$due > 0 ? Money::toTaka($due) : null" :aria-label="__('work_wages.fields.amount').': '.$p->name" /></div>
                        @error("pay.$id")<p class="error w-full" role="alert">{{ $message }}</p>@enderror</li>
                @endforeach
            </ul>
            <div class="card grid gap-3 sm:grid-cols-2">
                <x-form.select name="account_id" :label="__('work_wages.fields.account_id')" :options="$accounts" :value="$account" required /><x-form.date name="day" :label="__('work_wages.fields.day')" :value="$today" required />
                <div class="sm:col-span-2"><x-form.text name="note" :label="__('work_wages.fields.note')" maxlength="120" /></div>
                @if ($errors->has('ahead') || old('ahead') || ($one && ($owed[(string) $one->getKey()] ?? 0) <= 0))<div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm sm:col-span-2">@error('ahead')<p role="alert">{{ $message }}</p>@enderror<label class="mt-1 flex items-center gap-2 font-medium"><input type="checkbox" name="ahead" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(old('ahead'))>{{ __('work_wages.pay.ahead') }}</label><p class="help">{{ __('work_wages.pay.ahead_help') }}</p></div>@endif
            </div>
            <button type="submit" class="btn-primary py-3">{{ __('work_wages.buttons.pay_now') }}</button>
        </form>
    @endif
    @if ($one === null && $names !== [])<section class="card mt-4 max-w-3xl"><h2 class="font-semibold">{{ __('work_wages.pay.ahead_to') }}</h2><p class="help">{{ __('work_wages.pay.ahead_help') }}</p><p class="mt-2 flex flex-wrap gap-2">@foreach ($names as $id => $name)<a href="{{ route($base.'pay', ['person' => $id]) }}" class="btn-secondary">{{ $name }}</a>@endforeach</p></section>@endif
</x-layouts.panel>
