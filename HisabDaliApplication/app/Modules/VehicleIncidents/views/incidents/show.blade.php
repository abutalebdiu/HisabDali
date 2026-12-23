{{--
    M37.06 One incident (/panel/vehicle_incidents/{id}): what happened, its
    pictures, the money and who bears it, the papers of the vehicle on that
    day, and its state. The number of the case and pictures of papers only
    with incident.manage. Needs $incident, $manage, $charge, $sums, $shares,
    $today, $photos, $most, $papers, $accounts, $cash, $parties, $blocked.
    Added by hand (batch 24).
--}}
@php
    use App\Models\Document; use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Access\Access; use App\Support\Display;
    $title = __('vehicle_incidents.kinds.'.$incident->kind).': '.Vehicles::label($incident->vehicle);
    $f = fn (string $key) => __('vehicle_incidents.fields.'.$key);
    $hurt = $incident->detail('hurt') ?? 'none';
    $open = $incident->isOpen();
    $facts = array_filter([
        'place' => $incident->detail('place'), 'other_side' => $incident->detail('other_side'), 'hurt' => $incident->isFine() ? null : __('vehicle_incidents.hurt.'.$hurt), 'police_no' => $manage ? $incident->police_no : null,
        'insurance' => $incident->isFine() || $incident->insurance === 'none' ? null : __('vehicle_incidents.insurance.'.$incident->insurance), 'expected' => $incident->expected_paisa ? Money::show($incident->expected_paisa) : null,
    ]);
    $shownPapers = array_filter($papers, fn (array $p) => $p['state'] !== 'none');
@endphp
<x-layouts.panel :title="$title">
    <a href="{{ route('panel.vehicle_incidents.index') }}" class="btn-link !px-0">← {{ __('vehicle_incidents.back') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
            <p class="flex flex-wrap items-center gap-2 text-sm text-gray-600"><span>{{ Display::date($incident->day) }}@if ($incident->clock()), {{ Display::digits($incident->clock()) }}@endif</span>@include('vehicle_incidents::partials.state')</p>
        </div>
        @if ($manage && $open)<a href="{{ route('panel.vehicle_incidents.edit', $incident) }}" class="btn-secondary">{{ __('vehicle_incidents.edit') }}</a>@endif
    </div>
    @if ($incident->state === 'cancelled')<p class="mb-4 rounded-lg bg-gray-100 px-3 py-2 text-sm">{{ __('vehicle_incidents.cancelled_note', ['reason' => $incident->activity->cancel_reason]) }}</p>@endif
    @if ($hurt !== 'none' && $open)<p class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('vehicle_incidents.law') }}</p>@endif
    @error('incident')<p class="alert-error" role="alert">{{ $message }}</p>@enderror

    @include('vehicle_incidents::incidents._totals', ['totals' => $sums])

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card" aria-labelledby="what-title">
                <h2 id="what-title" class="mb-2 font-semibold">{{ __('vehicle_incidents.parts.what') }}</h2>
                @if ($incident->story())<p class="whitespace-pre-line text-sm">{{ $incident->story() }}</p>@endif
                <dl class="mt-2 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[14rem_1fr]">
                    <dt class="text-gray-600">{{ $f('driver') }}</dt>
                    <dd>@if ($incident->driver)@if (Access::allows('transport.vehicle.driver.view'))<a href="{{ route('panel.drivers.show', $incident->driver) }}" class="btn-link !px-0 font-medium">{{ $incident->driver->displayName() }}</a>@else{{ $incident->driver->displayName() }}@endif @if ($incident->driver_from === 'duty')<span class="block text-xs text-gray-600">{{ __('vehicle_incidents.driver_from_duty') }}</span>@endif @else{{ __('vehicle_incidents.driver_unknown') }}@if ($open && $manage)<span class="block text-xs text-gray-600">{{ __('vehicle_incidents.driver_not_found') }}</span>@endif @endif</dd>
                    @foreach ($facts as $key => $value)<dt class="text-gray-600">{{ $f($key) }}</dt><dd>{{ $value }}</dd>@endforeach
                </dl>
                <p class="mt-3 text-xs text-gray-500">{{ __('vehicle_incidents.written_by', ['name' => $incident->creator?->name ?? '…', 'day' => Display::date($incident->created_at->timezone('Asia/Dhaka'))]) }}</p>
            </section>

            <section class="card scroll-mt-4" id="photos" aria-labelledby="photos-title">
                <h2 id="photos-title" class="mb-2 font-semibold">{{ __('vehicle_incidents.parts.pictures') }}</h2>
                @if (session('photo_problems'))<div class="alert-error" role="alert"><p>{{ __('vehicle_incidents.photo.left_out') }}</p>@foreach ((array) session('photo_problems') as $line)<p>{{ $line }}</p>@endforeach</div>@endif
                @if ($photos->isEmpty())<p class="text-sm text-gray-600">{{ __('vehicle_incidents.photo.empty') }}</p>
                @else
                    <ul class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach ($photos as $photo)
                            <li class="text-xs"><a href="{{ route('panel.vehicle_incidents.photo', [$incident, $photo]) }}"><img src="{{ route('panel.vehicle_incidents.photo', [$incident, $photo]) }}" alt="{{ __('vehicle_incidents.photo_kinds.'.$photo->kind) }}" class="h-28 w-full rounded-lg object-cover" loading="lazy"></a>
                                @if ($photo->kind === 'paper')<span class="text-gray-600">{{ __('vehicle_incidents.photo_kinds.paper') }}</span>@endif
                                @if ($manage && $open)<form method="POST" action="{{ route('panel.vehicle_incidents.photo.remove', [$incident, $photo]) }}" onsubmit="return confirm(@js(__('vehicle_incidents.photo.remove')))">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-xs text-red-700">{{ __('vehicle_incidents.photo.remove') }}</button></form>@endif</li>
                        @endforeach
                    </ul>
                @endif
                @if ($manage && $open)
                    @if ($incident->photos->count() >= $most)<p class="help">{{ __('vehicle_incidents.photo.full', ['max' => Display::number($most)]) }}</p>
                    @else
                        <form method="POST" action="{{ route('panel.vehicle_incidents.photos', $incident) }}" enctype="multipart/form-data" class="mt-3 space-y-2" novalidate>
                            @csrf
                            <div class="flex flex-wrap gap-4 text-sm">@foreach (['scene', 'paper'] as $key)<label class="flex min-h-11 items-center gap-2"><input type="radio" name="photo_kind" value="{{ $key }}" class="h-5 w-5" @checked(old('photo_kind', 'scene') === $key)> {{ __('vehicle_incidents.photo_kinds.'.$key) }}</label>@endforeach</div>
                            <input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="input" aria-label="{{ $f('photos') }}">
                            @foreach (['photo_kind', 'photos', 'photos.0'] as $box)@error($box)<p class="error">{{ $message }}</p>@enderror @endforeach
                            <p class="help">{{ __('vehicle_incidents.photo.help', ['max' => Display::number($most)]) }} {{ __('vehicle_incidents.photo.paper_help') }}</p>
                            <button type="submit" class="btn-secondary">{{ __('vehicle_incidents.photo.add') }}</button>
                        </form>
                    @endif
                @endif
            </section>

            @include('vehicle_incidents::incidents._money')
        </div>

        <aside class="space-y-4">
            <section class="card" aria-labelledby="papers-title">
                <h2 id="papers-title" class="mb-1 font-semibold">{{ __('vehicle_incidents.parts.papers') }}</h2>
                @if ($shownPapers === [])<p class="text-sm text-gray-600">{{ __('vehicles.papers.states.none') }}</p>
                @else<ul class="divide-y divide-gray-100 text-sm">@foreach ($shownPapers as $type => $paper)<li class="flex items-center justify-between gap-3 py-2"><span>{{ Document::kindLabel($type) }}@if ($paper['document']?->expires_on)<span class="block text-xs text-gray-600">{{ __('vehicles.papers.until', ['day' => Display::date($paper['document']->expires_on)]) }}</span>@endif</span>@include('vehicles::partials.paper_state', ['state' => $paper['state']])</li>@endforeach</ul>@endif
                <a href="{{ route('panel.vehicles.show', $incident->vehicle) }}" class="btn-link !px-0 text-sm">{{ __('vehicles.vehicle_page') }}</a>
            </section>

            @if ($incident->state === 'settled')
                <section class="card" aria-labelledby="state-title"><h2 id="state-title" class="font-semibold">{{ __('vehicle_incidents.settled_on', ['day' => Display::date($incident->settled_on)]) }}</h2>
                    @if ($manage)<form method="POST" action="{{ route('panel.vehicle_incidents.reopen', $incident) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ __('vehicle_incidents.actions.reopen') }}</button></form>@endif</section>
            @elseif ($open && $manage)
                <section class="card" aria-labelledby="state-title"><h2 id="state-title" class="font-semibold">{{ __('vehicle_incidents.parts.state') }}</h2>
                    <p class="help">{{ __('vehicle_incidents.settle_help') }}</p>
                    <form method="POST" action="{{ route('panel.vehicle_incidents.settle', $incident) }}" class="mt-2">@csrf<button type="submit" class="btn-primary w-full justify-center">{{ __('vehicle_incidents.actions.settle') }}</button></form></section>
                <details class="card" @if ($errors->has('cancel_reason')) open @endif>
                    <summary class="cursor-pointer text-sm font-medium">{{ __('vehicle_incidents.actions.cancel') }}</summary>
                    <p class="help">{{ __('vehicle_incidents.cancel_help') }}</p>
                    <form method="POST" action="{{ route('panel.vehicle_incidents.cancel', $incident) }}" class="mt-2 space-y-2" novalidate>@csrf<x-form.text name="cancel_reason" :label="$f('cancel_reason')" maxlength="250" required /><button type="submit" class="btn-secondary">{{ __('vehicle_incidents.actions.cancel') }}</button></form>
                </details>
            @endif
        </aside>
    </div>
</x-layouts.panel>
