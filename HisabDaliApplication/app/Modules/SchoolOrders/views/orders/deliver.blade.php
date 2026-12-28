{{-- M66.03 Goods of an order go out, all or one class, with or without their bill. Needs $order, $classes, $tabs, $at, $have, $today, $formKey, $mayBill. Written by hand (batch 39). --}}
<x-layouts.panel :title="__('school_orders.deliver.title')">
    <a href="{{ route('panel.school_orders.show', $order->id) }}" class="btn-link !px-0">← {{ $order->number() }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('school_orders.deliver.title') }}: {{ $order->school->label() }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('school_orders.deliver.intro') }}</p>
    @if ($tabs !== [])<div class="mb-3 flex flex-wrap gap-2 text-sm">@foreach ([null => __('school_orders.deliver.all')] + $tabs as $k => $name) @php $k = $k === '' ? null : $k; @endphp<a href="{{ route('panel.school_orders.deliver', array_filter(['order' => $order->id, 'class' => $k], fn ($v) => $v !== null)) }}" @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $k === $at, 'border-gray-200 bg-white text-gray-600' => $k !== $at])>{{ $name }}</a>@endforeach</div>@endif
    <form method="POST" action="{{ route('panel.school_orders.deliver.store', $order->id) }}" class="max-w-2xl space-y-4" novalidate>
        @csrf<input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $formKey }}">
        @include('school_orders::partials.quantities', ['words' => 'deliver'])
        <section class="card grid gap-3 sm:grid-cols-2">
            <x-form.date name="day" :label="__('school_orders.fields.day')" :value="$today" :max="$today" required />
            <x-form.text name="to_name" :label="__('school_orders.fields.to_name')" :value="$order->school->contact_post ?: $order->school->label()" maxlength="100" required />
            <x-form.text name="vehicle" :label="__('school_orders.fields.vehicle')" maxlength="100" />
            <x-form.text name="note" :label="__('school_orders.fields.note')" maxlength="300" :help="__('school_orders.help.note_printed')" />
            @if ($errors->has('override_reason') || old('override_reason'))<x-form.text name="override_reason" :label="__('school_orders.fields.override_reason')" maxlength="200" />@endif
        </section>
        <p class="text-xs text-gray-600">{{ __('school_orders.deliver.stock') }}</p>
        <div class="flex flex-wrap gap-2">@if ($mayBill)<button type="submit" name="bill" value="1" class="btn-primary !py-3">{{ __('school_orders.deliver.with_bill') }}</button>@endif<button type="submit" class="{{ $mayBill ? 'btn-secondary' : 'btn-primary' }} !py-3">{{ __('school_orders.deliver.only') }}</button></div>
    </form>
</x-layouts.panel>
