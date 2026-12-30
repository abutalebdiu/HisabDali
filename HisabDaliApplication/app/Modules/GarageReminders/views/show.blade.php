{{-- M84.05 One next service: when, telling the customer, done or left out, another day. Needs $row, $last, $today, $works, $item, $text, $key. Added by hand (batch 47). --}}
@php use App\Support\Access\Access; use Illuminate\Support\Facades\Route; @endphp
<x-layouts.panel :title="$row->work">
    <a href="{{ route('panel.garage_reminders.index') }}" class="btn-link !px-0 text-sm">← {{ __('garage_reminders.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $row->work }}</h1>
    <section class="card max-w-xl text-sm">
        <p class="text-base">@if (Access::allows('service.garage.vehicle.view') && Route::has('panel.garage_vehicles.show'))<a href="{{ route('panel.garage_vehicles.show', $row->vehicle) }}" class="font-semibold underline decoration-gray-300">{{ $row->vehicle->label() }}</a>@else<span class="font-semibold">{{ $row->vehicle->label() }}</span>@endif <span class="text-gray-600">{{ $row->vehicle->party?->name }}</span></p>
        <p class="mt-1"><span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ __('garage_reminders.states.'.$row->state) }}</span></p>
        <div class="mt-2">@include('garage_reminders::partials.when')</div>
        @if ($row->isGuess())<p class="help">{{ __('garage_reminders.guess_help') }}</p>@endif
        @if ($row->isOpen() && $row->vehicle->state === 'away')<p class="mt-2 text-amber-900">{{ __('garage_reminders.away') }}</p>@endif
        @if ($item !== null)@include('garage_reminders::partials.tell')@endif
        @if ($works && $row->isOpen())<form method="POST" action="{{ route('panel.garage_reminders.close', $row) }}" class="mt-3 flex flex-wrap gap-2">@csrf<button type="submit" name="state" value="done" class="btn-primary">{{ __('garage_reminders.list.done') }}</button><button type="submit" name="state" value="dropped" class="btn-secondary">{{ __('garage_reminders.list.drop') }}</button></form>
        @elseif ($works && $row->done_bill_id === null)<form method="POST" action="{{ route('panel.garage_reminders.reopen', $row) }}" class="mt-3">@csrf<button type="submit" class="btn-secondary">{{ __('garage_reminders.list.reopen') }}</button></form>@endif
    </section>
    @if ($works && $row->isOpen())
        <details class="card mt-4 max-w-xl" @if ($errors->any()) open @endif><summary class="cursor-pointer font-medium">{{ __('garage_reminders.list.edit') }}</summary>
            <form method="POST" action="{{ route('panel.garage_reminders.update', $row) }}" class="mt-3 space-y-3" novalidate>@csrf @method('PUT')<input type="hidden" name="form_key" value="{{ $key }}">
                <x-form.text name="work" :label="__('garage_reminders.fields.work')" :value="$row->work" required maxlength="120" />
                <div class="grid grid-cols-2 gap-3"><x-form.date name="on" :label="__('garage_reminders.fields.on')" :value="$row->due_on?->toDateString()" /><x-form.number name="at_km" :label="__('garage_reminders.fields.at_km')" :value="$row->due_km" :decimals="0" /></div>
                <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            </form></details>
    @endif
</x-layouts.panel>
