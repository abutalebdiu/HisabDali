{{-- M42.02 What is done and with whom: one row, more when wanted. Needs $lines (what is picked), $services, $staff. Added by hand (batch 26). --}}
@php
    use App\Modules\Appointments\Support\VisitWords;
    $picked = is_array(old('lines')) ? array_values(old('lines')) : $lines;
    $kinds = $services->groupBy(fn ($s) => $s->kindLabel());
    $max = VisitWords::limit('lines_max');
    $row = function (int $i) use ($picked) { return ['service' => (string) ($picked[$i]['service_id'] ?? ''), 'staff' => (string) ($picked[$i]['staff_id'] ?? '')]; };
@endphp
@foreach ([[0, 1], [1, $max]] as [$from, $to])
    @if ($from === 1)
        <details class="mt-2" @if (count($picked) > 1) open @endif><summary class="btn-link cursor-pointer !px-0">{{ __('appointments.form.more_lines') }}</summary>
    @endif
    @for ($i = $from; $i < $to; $i++)
        @php $now = $row($i); @endphp
        <div class="mt-2 grid gap-2 sm:grid-cols-2">
            <div>
                <label for="l_{{ $i }}_service" class="{{ $i === 0 ? 'label' : 'sr-only' }}">{{ __('appointments.fields.service') }}</label>
                <select id="l_{{ $i }}_service" name="lines[{{ $i }}][service_id]" class="input" @if ($i === 0) required @endif>
                    <option value="">{{ __('ui.select_one') }}</option>
                    @foreach ($kinds as $kind => $of)
                        <optgroup label="{{ $kind }}">@foreach ($of as $service)<option value="{{ $service->getKey() }}" @selected($now['service'] === (string) $service->getKey())>{{ $service->label() }} · {{ $service->minutesText() }} · {{ $service->priceText() }}</option>@endforeach</optgroup>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="l_{{ $i }}_staff" class="{{ $i === 0 ? 'label' : 'sr-only' }}">{{ __('appointments.fields.staff') }}</label>
                <select id="l_{{ $i }}_staff" name="lines[{{ $i }}][staff_id]" class="input">
                    <option value="">{{ __('appointments.anybody') }}</option>
                    @foreach ($staff as $person)<option value="{{ $person->getKey() }}" @selected($now['staff'] === (string) $person->getKey())>{{ $person->name }}</option>@endforeach
                </select>
            </div>
        </div>
    @endfor
    @if ($from === 1)</details>@endif
@endforeach
@error('lines')<p class="error">{{ $message }}</p>@enderror
@foreach ($errors->get('lines.*') as $words)<p class="error">{{ $words[0] }}</p>@endforeach
