{{-- M84.05 On a job card: warranties of the vehicle that still run, and which lines of this job a person takes under warranty. Needs $job (with vehicle). Shows nothing when there is nothing to say. Added by hand (batch 47). --}}
@php
    use App\Modules\GarageWarranties\Controllers\GarageWarrantyController; use App\Modules\GarageWarranties\Support\Comebacks; use App\Modules\GarageWarranties\Support\Cover; use App\Support\Access\Access;
    $running = Cover::running($job->vehicle, null, $job->km, (string) $job->getKey()); $free = Comebacks::rows($job); $may = Access::allows(GarageWarrantyController::FREE) && Comebacks::canChange($job);
    $ticked = Comebacks::freeIds($job); $asked = $running->isNotEmpty() || $free->isNotEmpty() || $job->parent_id !== null; $lines = $asked ? Comebacks::lines($job) : collect();
    // Shown even when it is over by now, if it was chosen before.
    $choices = $running->concat($free->pluck('warranty')->filter())->unique('id')->mapWithKeys(fn ($w) => [(string) $w->getKey() => __('garage_warranties.job', ['n' => $w->job->number()]).': '.$w->workText()])->all(); $chosen = (string) $free->first()?->warranty_id;
@endphp
@if ($asked)
    @include('garage_warranties::partials.vehicle', ['vehicle' => $job->vehicle, 'km' => $job->km, 'but' => (string) $job->getKey()])
    @if ($may)
        <section class="card mt-4 text-sm"><h2 class="font-semibold">{{ __('garage_warranties.free.title') }}</h2>
            @if ($lines->isEmpty())<p class="mt-1 text-gray-600">{{ __('garage_warranties.free.no_lines') }}</p>
            @else
                <p class="mt-1 text-gray-600">{{ __('garage_warranties.free.help') }}</p>
                <form method="POST" action="{{ route('panel.garage_warranties.free', $job) }}" class="mt-2 space-y-2">@csrf
                    @foreach ($lines as $line)<label class="flex items-center gap-3 py-1"><input type="checkbox" name="lines[]" value="{{ $line->getKey() }}" class="size-5" @checked(in_array((string) $line->getKey(), $ticked, true))> {{ $line->name }}</label>@endforeach
                    @if ($choices !== [])<label class="block"><span class="label">{{ __('garage_warranties.fields.warranty_id') }}</span><select name="warranty_id" class="input"><option value="">{{ __('garage_warranties.free.no_warranty') }}</option>@foreach ($choices as $id => $words)<option value="{{ $id }}" @selected($chosen !== '' ? $chosen === $id : $loop->first)>{{ $words }}</option>@endforeach</select></label>@endif
                    <button type="submit" class="btn-secondary">{{ __('garage_warranties.free.save') }}</button>
                </form>
            @endif
        </section>
    @elseif ($ticked !== [])<p class="card mt-4 text-sm">{{ __('garage_warranties.free.is', ['works' => $lines->whereIn('id', $ticked)->pluck('name')->implode(', ')]) }}</p>@endif
@endif
