{{-- M66.03 The bill of an order on credit: what was delivered, or all that is not billed. Needs $order, $classes, $all, $have, $today, $formKey. Written by hand (batch 39). --}}
<x-layouts.panel :title="__('school_orders.bill.title')">
    <a href="{{ route('panel.school_orders.show', $order->id) }}" class="btn-link !px-0">← {{ $order->number() }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('school_orders.bill.title') }}: {{ $order->school->label() }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('school_orders.bill.intro') }}</p>
    @if ($order->ended_on === null)<div class="mb-3 flex flex-wrap gap-2 text-sm">@foreach ([[false, 'only_out'], [true, 'all']] as [$on, $word])<a href="{{ route('panel.school_orders.bill', array_filter(['order' => $order->id, 'all' => $on ? 1 : null])) }}" @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $on === $all, 'border-gray-200 bg-white text-gray-600' => $on !== $all])>{{ __('school_orders.bill.'.$word) }}</a>@endforeach</div>@endif
    <form method="POST" action="{{ route('panel.school_orders.bill.store', $order->id) }}" class="max-w-2xl space-y-4" novalidate>
        @csrf<input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $formKey }}">
        @include('school_orders::partials.quantities', ['words' => 'bill'])
        <section class="card grid gap-3 sm:grid-cols-2"><x-form.date name="day" :label="__('school_orders.fields.day')" :value="$today" :max="$today" required /><x-form.text name="note" :label="__('school_orders.fields.note')" maxlength="300" :help="__('school_orders.help.note_printed')" />@if ($errors->has('override_reason') || old('override_reason'))<x-form.text name="override_reason" :label="__('school_orders.fields.override_reason')" maxlength="200" />@endif</section>
        <button type="submit" class="btn-primary !py-3">{{ __('school_orders.bill.save') }}</button>
    </form>
</x-layouts.panel>
