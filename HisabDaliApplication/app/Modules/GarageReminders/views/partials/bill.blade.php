{{-- M84.05 On the bill of a job (GarageBills): what was done of the next services that waited, and new ones. Only fields, inside the form of the bill. Needs $job. Added by hand (batch 47). --}}
@php
    use App\Modules\GarageReminders\Support\Meters; use App\Modules\GarageReminders\Support\Reminders;
    $open = Reminders::ofVehicle($job->vehicle); $read = (Meters::last([(string) $job->vehicle_id])[(string) $job->vehicle_id] ?? null) !== null; $ticked = array_filter((array) old('reminder.done'), is_string(...));
    $typed = fn (int $n) => collect((array) old('reminder.rows.'.$n))->filter()->isNotEmpty() || collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'reminder.rows.'.$n.'.'));
@endphp
<section class="card" aria-labelledby="service-title">
    <h2 id="service-title" class="font-semibold">{{ __('garage_reminders.bill.title') }}</h2>
    @if ($open->isNotEmpty())
        <p class="mt-1 text-sm font-medium">{{ __('garage_reminders.bill.done_title') }}</p><p class="help">{{ __('garage_reminders.bill.done_help') }}</p>
        @foreach ($open as $row)<label class="flex items-center gap-3 py-1 text-sm"><input type="checkbox" name="reminder[done][]" value="{{ $row->getKey() }}" class="size-5" @checked(in_array((string) $row->getKey(), $ticked, true))> <span>{{ $row->work }} <span class="text-gray-600">({{ $row->dueText() }})</span></span></label>@endforeach
    @endif
    <p class="help mt-1">{{ __('garage_reminders.bill.help') }} {{ $read ? '' : __('garage_reminders.hints.no_meter') }}</p>
    @for ($n = 0; $n < Reminders::ROWS; $n++)
        @if ($n > 0)<details class="mt-2" @if ($typed($n)) open @endif><summary class="cursor-pointer py-1 text-sm text-emerald-800">{{ __('garage_reminders.bill.more') }}</summary>@endif
        <div class="mt-2 grid grid-cols-2 gap-3">
            <div class="col-span-2"><x-form.text :name="'reminder[rows]['.$n.'][work]'" :label="__('garage_reminders.fields.work')" maxlength="120" :placeholder="__('garage_reminders.hints.work')" /></div>
            <x-form.number :name="'reminder[rows]['.$n.'][days]'" :label="__('garage_reminders.fields.days')" :decimals="0" /><x-form.date :name="'reminder[rows]['.$n.'][on]'" :label="__('garage_reminders.fields.on')" />
            @if ($read)<x-form.number :name="'reminder[rows]['.$n.'][km]'" :label="__('garage_reminders.fields.km')" :decimals="0" />@endif
        </div>
        @if ($n > 0)</details>@endif
    @endfor
</section>
