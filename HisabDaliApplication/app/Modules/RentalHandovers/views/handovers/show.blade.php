{{-- M39.02 Both sides of the handover with their pictures, adding pictures later, and undoing one (/panel/rentals/{rental}/handover). Needs $rental, $sides, $may, $tank, $ran, $late, $undone. Added by hand (batch 24). --}}
@php
    use App\Models\Document; use App\Modules\RentalHandovers\Support\HandoverPhotos; use App\Modules\RentalHandovers\Support\HandoverSettings; use App\Modules\Rentals\Support\RentalWords; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display;
@endphp
<x-layouts.panel :title="__('rental_handovers.title')">
    <a href="{{ route('panel.rentals.show', $rental) }}" class="btn-link !px-0">← {{ Display::digits((string) $rental->operation->code) }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('rental_handovers.title') }}: {{ Vehicles::label($rental->asset) }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $rental->party->name }}</p>
    @include('rental_handovers::partials.problems')
    @error('handover')<div class="alert-error" role="alert">{{ $message }}</div>@enderror

    <div class="max-w-4xl space-y-4">
        @if (! $sides['out'] && ! $sides['back'])<p class="card text-sm text-gray-600">{{ __('rental_handovers.none') }}</p>
        @else @include('rental_handovers::partials.compare') @endif
        <p><a href="{{ route('panel.rental_handovers.paper', $rental) }}" target="_blank" rel="noopener" class="btn-secondary">{{ __('rental_handovers.paper.print') }}</a></p>

        @foreach ($sides as $name => $side)
            @continue($side === null)
            @php $open = $may && HandoverPhotos::open($side->setRelation('rental', $rental)); $last = $name === 'back' || $sides['back'] === null; @endphp
            <section class="card" aria-labelledby="{{ $name }}-title">
                <h2 id="{{ $name }}-title" class="font-semibold">{{ __('rental_handovers.'.$name.'.column') }}</h2>
                <p class="text-xs text-gray-600">{{ __('rental_handovers.written', ['name' => $side->creator?->name ?? '—', 'time' => RentalWords::time($side->created_at)]) }}</p>
                @if ($side->papers_over !== [])<p class="mt-2 text-sm text-rose-800">{{ __('rental_handovers.papers.gone_out', ['papers' => collect($side->papers_over)->map(fn ($k) => Document::kindLabel($k))->implode(', ')]) }}</p>@endif
                @if ($side->photos->isEmpty())<p class="mt-2 text-sm text-gray-500">{{ __('rental_handovers.photo.none') }}</p>
                @else
                    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach ($side->photos as $photo)
                            <figure class="text-xs text-gray-600">
                                <a href="{{ route('panel.rental_handovers.photo', [$photo, 'big']) }}" target="_blank" rel="noopener"><img src="{{ route('panel.rental_handovers.photo', [$photo, 'small']) }}" alt="{{ __('rental_handovers.places.'.$photo->place) }}" loading="lazy" class="h-28 w-full rounded-lg object-cover"></a>
                                <figcaption class="mt-1 flex items-center justify-between gap-1"><span>{{ __('rental_handovers.places.'.$photo->place) }}</span>
                                    @if ($open)<form method="POST" action="{{ route('panel.rental_handovers.photos.remove', $photo) }}" onsubmit="return confirm(this.dataset.ask)" data-ask="{{ __('rental_handovers.photo.remove_ask') }}">@csrf<button type="submit" class="text-rose-700 hover:underline">{{ __('rental_handovers.photo.remove') }}</button></form>@endif
                                </figcaption>
                            </figure>
                        @endforeach
                    </div>
                @endif
                @if ($open && $side->photos->count() < (int) HandoverSettings::get('photos_max'))
                    <details class="mt-3">
                        <summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('rental_handovers.photo.add') }}</summary>
                        <form method="POST" action="{{ route('panel.rental_handovers.photos.store', $side) }}" enctype="multipart/form-data" class="mt-3 space-y-3" novalidate>
                            @csrf
                            @foreach (\App\Modules\RentalHandovers\Models\RentalHandoverPhoto::PLACES as $place)
                                <label class="block text-sm"><span class="label">{{ __('rental_handovers.places.'.$place) }}</span><input type="file" name="photos[{{ $place }}]{{ $place === 'other' ? '[]' : '' }}" @if ($place === 'other') multiple @endif accept="image/jpeg,image/png,image/webp" class="input h-auto py-2"></label>
                            @endforeach
                            <button type="submit" class="btn-secondary">{{ __('rental_handovers.photo.save') }}</button>
                        </form>
                    </details>
                @endif
                @if ($may && $last && $rental->invoice_voucher_id === null && in_array($rental->state, ['active', 'returned'], true))
                    @php $bag = $errors->getBag('undo_'.$name); @endphp
                    <details class="mt-3" @if ($bag->any()) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-rose-700">{{ __('rental_handovers.undo.'.$name) }}</summary>
                        <form method="POST" action="{{ route('panel.rental_handovers.undo', $side) }}" class="mt-2 max-w-lg space-y-2" novalidate>
                            @csrf
                            <p class="text-sm text-gray-600">{{ __('rental_handovers.undo.help_'.$name) }}</p>
                            <label for="reason_{{ $name }}" class="label">{{ __('rental_handovers.fields.reason') }}</label>
                            <input type="text" id="reason_{{ $name }}" name="reason" value="{{ $bag->any() ? old('reason') : '' }}" maxlength="200" class="input" required>
                            @if ($bag->has('reason'))<p class="error">{{ $bag->first('reason') }}</p>@endif
                            <button type="submit" class="btn-danger">{{ __('rental_handovers.undo.'.$name) }}</button>
                        </form>
                    </details>
                @endif
            </section>
        @endforeach
        @error('photos')<p class="error">{{ $message }}</p>@enderror

        @if ($undone->isNotEmpty())
            <section class="card text-sm" aria-labelledby="undone-title">
                <h2 id="undone-title" class="font-semibold">{{ __('rental_handovers.undo.list') }}</h2>
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($undone as $row)
                        <li class="py-2">{{ __('rental_handovers.'.$row->side.'.column') }}, {{ RentalWords::time($row->at) }}@if ($row->km !== null), {{ Display::quantity($row->km) }} {{ __('rental_handovers.km') }}@endif @if ($row->fuel !== null), {{ \App\Modules\RentalHandovers\Support\HandoverWords::level($row->fuel) }}@endif<span class="block text-xs text-gray-600">{{ __('rental_handovers.undo.by', ['name' => $row->undoer?->name ?? '—', 'time' => RentalWords::time($row->undone_at), 'reason' => $row->undo_reason]) }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-layouts.panel>
