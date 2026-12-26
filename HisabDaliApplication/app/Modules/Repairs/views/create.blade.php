{{-- M63.03 A thing is taken in (/panel/repairs/create?party=…&q=…&again=…): the customer first (a page load), then the thing, the fault, the day and the money. Needs what RepairController::create gives. Added by hand (batch 38). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('repairs.new')">
    <a href="{{ route('panel.repairs.index') }}" class="btn-link !px-0">← {{ __('repairs.title') }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('repairs.new') }}</h1>
    <section class="card mb-4 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('repairs.form.customer') }}</h2>
        @if ($parent)
            <p class="font-medium">{{ $party?->name }}</p><p class="mt-1 text-sm text-gray-700">{{ __('repairs.form.again', ['n' => $parent->number()]) }} {{ $covered ? __('repairs.form.covered', ['day' => Display::date($parent->warranty_until)]) : __('repairs.form.over') }}</p>
        @elseif ($party)
            <p class="font-medium">{{ $party->name }} <a href="{{ route('panel.repairs.create') }}" class="ml-2 text-sm font-normal underline">{{ __('repairs.form.other') }}</a></p>
        @else
            <form method="GET" action="{{ route('panel.repairs.create') }}" class="flex items-end gap-2" role="search"><div class="min-w-0 flex-1"><label for="find_q" class="label">{{ __('repairs.form.find') }}</label><input type="search" id="find_q" name="q" value="{{ $words }}" maxlength="60" class="input"></div><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
            @if ($found === [])<p class="mt-2 text-sm text-gray-600">{{ __('repairs.form.nobody') }}</p>
            @elseif ($found)<ul class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-200">@foreach ($found as $id => $label)<li><a href="{{ route('panel.repairs.create', ['party' => $id]) }}" class="block px-3 py-3 hover:bg-gray-50">{{ $label }}</a></li>@endforeach</ul>@endif
        @endif
    </section>
    <form method="POST" action="{{ route('panel.repairs.store') }}" class="max-w-3xl" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}">
        @if ($parent)<input type="hidden" name="parent_id" value="{{ $parent->getKey() }}">
        @elseif ($party)<input type="hidden" name="party_id" value="{{ $party->getKey() }}">
        @else
            <section class="card mb-4"><div class="grid gap-3 sm:grid-cols-2"><x-form.text name="name" :label="__('repairs.fields.name')" :value="$name" maxlength="100" required /><x-form.mobile name="mobile" :label="__('repairs.fields.mobile')" :value="$mobile" /></div>
                @if ($errors->has('same_person'))<div class="mt-2"><p class="error">{{ $errors->first('same_person') }}</p><x-form.checkbox name="same_person" :label="__('repairs.form.same')" /></div>@endif</section>
        @endif
        @include('repairs::partials.facts', ['ticket' => $parent, 'again' => $parent !== null])
        <section class="card mb-4"><h2 class="mb-2 font-semibold">{{ __('repairs.form.day_money') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="due_on" :label="__('repairs.fields.due_on')" /><x-form.number name="price" :label="__('repairs.fields.price')" :help="$covered ? null : __('repairs.form.price_help')" /></div>
            <div class="mt-3 grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('repairs.fields.paid')" /><x-form.select name="account_id" :label="__('repairs.fields.account_id')" :options="$accounts" :value="$cash" /></div>
            <p class="help">{{ __('repairs.form.paid_help') }}</p>
            <details class="mt-3" @if ($errors->hasAny(['worker', 'warranty_days', 'notes']) || filled(old('worker')) || filled(old('warranty_days')) || filled(old('notes'))) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ __('repairs.form.more') }}</summary>
                <div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.text name="worker" :label="__('repairs.fields.worker')" maxlength="60" list="workers" /><x-form.number name="warranty_days" :label="__('repairs.fields.warranty_days')" :decimals="0" :help="$set['warranty_days'] > 0 ? __('repairs.form.warranty_help', ['n' => Display::number($set['warranty_days'])]) : __('repairs.form.warranty_none')" /></div><datalist id="workers">@foreach ($names as $one)<option value="{{ $one }}"></option>@endforeach</datalist>
                <div class="mt-2"><x-form.textarea name="notes" :label="__('repairs.fields.notes')" maxlength="500" rows="2" /></div></details></section>
        @include('repair_sms::partials.tick', ['party' => $party])
        <button type="submit" class="btn-primary mt-3 w-full !py-3 sm:w-auto">{{ __('repairs.form.save') }}</button>
    </form>
</x-layouts.panel>
