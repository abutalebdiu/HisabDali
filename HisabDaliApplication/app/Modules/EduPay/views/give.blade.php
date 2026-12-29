{{-- M74.04 Money for one teacher or all at once (/panel/coaching_pay/give). Needs what EduPayGiveController::create gives. Added by hand (batch 44). --}}
@php use App\Modules\Ledger\Support\Money; $again = old('form_key') !== null; @endphp
<x-layouts.panel :title="__('edu_pay.give.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('edu_pay.give.title') }}</h1>
    @include('edu_pay::partials.nav', ['at' => 'give'])
    @if ($teachers->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('edu_pay.give.none') }} <a href="{{ route('panel.coaching_pay.month') }}" class="btn-link !px-0">{{ __('edu_pay.nav.month') }}</a></p>
    @else
        <form method="POST" action="{{ route('panel.coaching_pay.give.store', array_filter(['teacher' => $one])) }}" class="max-w-3xl space-y-3" novalidate>
            @csrf <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            <p class="text-sm text-gray-600">{{ __('edu_pay.give.help') }}@if ($one) <a href="{{ route('panel.coaching_pay.give') }}" class="btn-link !px-0">{{ __('edu_pay.everybody') }}</a>@endif</p>
            @error('pay')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($teachers as $t) @php $id = (string) $t->getKey(); @endphp
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3">
                        <label class="flex min-w-0 flex-1 items-center gap-3"><input type="checkbox" name="pay[{{ $id }}][on]" value="1" class="h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @checked($again ? (bool) old("pay.$id.on") : true)>
                            <span class="min-w-0"><span class="block font-medium">{{ $t->name() }}</span><span class="text-sm text-gray-600">{{ __('edu_pay.owed') }} {{ Money::show($owed[$id]) }}</span></span></label>
                        <div class="w-36"><x-form.number :name="'pay['.$id.'][amount]'" :value="Money::toTaka($owed[$id])" :aria-label="__('edu_pay.fields.amount').': '.$t->name()" class="text-lg" /></div>
                        @error("pay.$id")<p class="error w-full" role="alert">{{ $message }}</p>@enderror
                    </li>
                @endforeach
            </ul>
            <div class="card grid gap-3 sm:grid-cols-2">
                <x-form.select name="account_id" :label="__('edu_pay.fields.account_id')" :options="$accounts" :value="$account" required />
                <x-form.date name="day" :label="__('edu_pay.fields.paid_on')" :value="$today" required />
                <x-form.text name="reference" :label="__('edu_pay.fields.reference')" maxlength="60" />
            </div>
            <button type="submit" class="btn-primary w-full justify-center py-3 sm:w-auto">{{ __('edu_pay.buttons.give_now') }}</button>
        </form>
    @endif
</x-layouts.panel>
