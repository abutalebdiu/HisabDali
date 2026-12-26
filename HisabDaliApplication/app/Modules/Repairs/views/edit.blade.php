{{-- M63.03 The facts of a ticket changed. Needs $ticket, $faults, $set. Added by hand (batch 38). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('repairs.change', ['n' => $ticket->number()])">
    <a href="{{ route('panel.repairs.show', $ticket) }}" class="btn-link !px-0">← {{ __('repairs.one', ['n' => $ticket->number()]) }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('repairs.change', ['n' => $ticket->number()]) }} · {{ $ticket->name() }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('repairs.form.change_help') }}</p>
    <form method="POST" action="{{ route('panel.repairs.update', $ticket) }}" class="max-w-3xl" novalidate>@csrf @method('PUT')
        @include('repairs::partials.facts')
        <section class="card mb-4"><div class="grid gap-3 sm:grid-cols-2"><x-form.date name="due_on" :label="__('repairs.fields.due_on')" :value="$ticket->due_on?->toDateString()" /><x-form.number name="warranty_days" :label="__('repairs.fields.warranty_days')" :value="$ticket->warranty_days" :decimals="0" :help="$set['warranty_days'] > 0 ? __('repairs.form.warranty_help', ['n' => Display::number($set['warranty_days'])]) : __('repairs.form.warranty_none')" /></div>
            <div class="mt-2"><x-form.textarea name="notes" :label="__('repairs.fields.notes')" :value="$ticket->notes" maxlength="500" rows="2" /></div></section>
        <button type="submit" class="btn-primary !py-3">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
