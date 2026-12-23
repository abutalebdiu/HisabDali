{{--
    M39.02 A vehicle is given to the customer (/panel/rentals/{rental}/out) or
    taken back (/back). Few taps: the things stand on "ok" (coming back: as
    they were given), only what is different is changed. When a side was
    undone the form starts from what was written then. Needs $rental, $side,
    $out, $before, $things, $tank, $meter, $now, $papers, $first, $giver,
    $taker, $key, $max. Added by hand (batch 24).
--}}
@php
    use App\Models\Document; use App\Modules\RentalHandovers\Models\RentalHandover; use App\Modules\RentalHandovers\Support\HandoverWords; use App\Modules\Rentals\Support\RentalWords;
    use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display;
    $isOut = $side === RentalHandover::OUT;
    $was = collect((array) $out?->things)->keyBy('key');
    $typed = collect((array) $before?->things)->keyBy('key');
    $level = old('fuel', $before?->fuel);
    $level = is_string($level) ? \App\Support\BanglaInput::digits($level) : $level;
@endphp
<x-layouts.panel :title="__('rental_handovers.'.$side.'.title')">
    <a href="{{ route('panel.rentals.show', $rental) }}" class="btn-link !px-0">← {{ Display::digits((string) $rental->operation->code) }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('rental_handovers.'.$side.'.title') }}: {{ Vehicles::label($rental->asset) }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $rental->party->name }} · {{ RentalWords::time($rental->from_at) }} → {{ RentalWords::time($rental->to_at) }}</p>

    @if ($errors->any())<div class="alert-error" role="alert">{{ $errors->first('handover') ?: __('rental_handovers.look_again') }}</div>@endif
    @if ($before && ! $errors->any())<p class="mb-4 rounded-lg bg-sky-50 px-4 py-3 text-sm text-sky-900">{{ __('rental_handovers.from_undone') }}</p>@endif
    @if ($first)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('rental_handovers.other_first', ['code' => Display::digits((string) $first->operation->code), 'time' => RentalWords::time($first->from_at)]) }}</p>@endif

    <form method="POST" action="{{ route('panel.rental_handovers.'.$side.'.store', $rental) }}" enctype="multipart/form-data" class="max-w-3xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="key" value="{{ old('key', $key) }}">

        @if ($papers['over'] !== [] || $errors->has('papers_ok'))
            <section class="rounded-xl border border-rose-300 bg-rose-50 p-4" aria-labelledby="papers-title">
                <h2 id="papers-title" class="font-semibold text-rose-900">{{ __('rental_handovers.papers.over') }}</h2>
                @if ($papers['over'] !== [])<ul class="mt-1 list-disc pl-5 text-sm text-rose-900">@foreach ($papers['over'] as $kind)<li>{{ Document::kindLabel($kind) }}</li>@endforeach</ul>@endif
                <p class="mt-1 text-sm text-rose-900">{{ __('rental_handovers.papers.risk') }}</p>
                <x-form.checkbox name="papers_ok" :label="__('rental_handovers.fields.papers_ok')" />
            </section>
        @endif
        @if ($papers['ends'] !== [])<p class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('rental_handovers.papers.ends', ['papers' => collect($papers['ends'])->map(fn ($k) => Document::kindLabel($k))->implode(', ')]) }}</p>@endif

        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.text type="datetime-local" name="at" :label="__('rental_handovers.'.$side.'.at')" :value="$before ? RentalWords::box($before->at) : $now" :help="__('rental_handovers.help.at')" required />
            <div>
                <x-form.number name="km" :label="__('rental_handovers.fields.km')" :value="$before?->km" :decimals="1" required
                    :help="$out?->km !== null ? __('rental_handovers.help.km_out', ['km' => Display::quantity($out->km)]) : ($meter ? __('rental_handovers.help.km', ['km' => Display::quantity($meter['value']), 'day' => Display::date(\Illuminate\Support\Carbon::parse($meter['on']))]) : null)" />
                <label class="mt-2 inline-flex items-center gap-2 text-sm">{{ \App\Support\TickBox::mark('no_meter') }}<input type="checkbox" name="no_meter" value="1" @checked(\App\Support\TickBox::on('no_meter', $before !== null && $before->km === null)) class="h-4 w-4 rounded border-gray-300 text-emerald-600">{{ __('rental_handovers.fields.no_meter') }}</label>
            </div>
        </section>

        @if ($tank)
            <fieldset class="card">
                <legend class="sr-only">{{ __('rental_handovers.tank.'.$tank) }}</legend>
                <p class="font-semibold" aria-hidden="true">{{ __('rental_handovers.tank.'.$tank) }}</p>
                @if ($out?->fuel !== null)<p class="text-sm text-gray-600">{{ __('rental_handovers.help.fuel_out', ['level' => HandoverWords::level($out->fuel)]) }}</p>@endif
                <div class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-5">
                    @foreach (range(0, 8) as $eighth)
                        <label class="flex min-h-20 cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-gray-200 p-2 text-sm font-medium has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-emerald-600">
                            <input type="radio" name="fuel" value="{{ $eighth }}" class="sr-only" @checked($level !== null && $level !== '' && (int) $level === $eighth)>
                            @include('rental_handovers::partials.gauge', ['level' => $eighth])
                            <span>{{ HandoverWords::level($eighth) }}</span>
                        </label>
                    @endforeach
                    <label class="flex min-h-20 cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-gray-200 p-2 text-center text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-emerald-600">
                        <input type="radio" name="fuel" value="" class="sr-only" @checked($level === null || $level === '')>
                        <span>{{ __('rental_handovers.levels.none') }}</span>
                    </label>
                </div>
                @error('fuel')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
        @endif

        @if ($things !== [])
            <section class="card" aria-labelledby="things-title">
                <h2 id="things-title" class="font-semibold">{{ __('rental_handovers.fields.things') }}</h2>
                <p class="mb-2 text-sm text-gray-600">{{ __('rental_handovers.help.things_'.$side) }}</p>
                <div class="divide-y divide-gray-100">
                    @foreach ($things as $thing)
                        @php $box = 'things.'.$thing['key']; $state = old($box.'.state', $typed[$thing['key']]['state'] ?? $was[$thing['key']]['state'] ?? RentalHandover::OK); @endphp
                        <fieldset class="py-3">
                            <legend class="float-left mb-2 w-full text-sm font-medium">{{ HandoverWords::thing($thing) }}@if ($was->has($thing['key'])) <span class="block text-xs font-normal text-gray-600">{{ __('rental_handovers.help.thing_out') }} {{ __('rental_handovers.states.'.$was[$thing['key']]['state']) }}@if ($was[$thing['key']]['note']) ({{ $was[$thing['key']]['note'] }})@endif</span>@endif</legend>
                            <div class="clear-both flex flex-wrap items-center gap-2">
                                @foreach (RentalHandover::STATES as $option)
                                    <label class="cursor-pointer rounded-lg border-2 border-gray-200 px-4 py-2 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50 has-[:checked]:font-medium has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-emerald-600">
                                        <input type="radio" name="things[{{ $thing['key'] }}][state]" value="{{ $option }}" class="sr-only" @checked($state === $option)>{{ __('rental_handovers.states.'.$option) }}
                                    </label>
                                @endforeach
                                <input type="text" name="things[{{ $thing['key'] }}][note]" value="{{ old($box.'.note', $typed[$thing['key']]['note'] ?? '') }}" maxlength="120" placeholder="{{ __('rental_handovers.fields.thing_note') }}" aria-label="{{ HandoverWords::thing($thing) }}: {{ __('rental_handovers.fields.thing_note') }}" class="input sm:!w-56">
                            </div>
                            @error($box)<p class="error">{{ $message }}</p>@enderror
                            @error($box.'.note')<p class="error">{{ $message }}</p>@enderror
                        </fieldset>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="card grid gap-4 sm:grid-cols-2">
            @if ($out?->marks)<p class="text-sm sm:col-span-2"><span class="text-gray-600">{{ __('rental_handovers.help.marks_out') }}</span> {{ $out->marks }}</p>@endif
            <x-form.textarea name="marks" :label="__('rental_handovers.fields.marks_'.$side)" :value="$before?->marks" :help="__('rental_handovers.help.marks')" maxlength="500" />
            <x-form.textarea name="note" :label="__('rental_handovers.fields.note')" :value="$before?->note" maxlength="500" />
        </section>

        <section class="card" aria-labelledby="photos-title">
            <h2 id="photos-title" class="font-semibold">{{ __('rental_handovers.fields.photos') }}</h2>
            <p class="mb-3 text-sm text-gray-600">{{ __('rental_handovers.photo.why') }}</p>
            @if ($errors->any())<p class="mb-3 text-sm font-medium text-amber-900">{{ __('rental_handovers.photo.again') }}</p>@endif
            @if ($out && $out->photos->isNotEmpty())
                <p class="text-sm font-medium">{{ __('rental_handovers.photo.out') }}</p>
                <div class="mb-3 mt-1 flex gap-2 overflow-x-auto pb-2">@foreach ($out->photos as $photo)<a href="{{ route('panel.rental_handovers.photo', [$photo, 'big']) }}" target="_blank" rel="noopener" class="shrink-0 text-center text-xs text-gray-600"><img src="{{ route('panel.rental_handovers.photo', [$photo, 'small']) }}" alt="{{ __('rental_handovers.places.'.$photo->place) }}" loading="lazy" class="h-24 w-32 rounded-lg object-cover">{{ __('rental_handovers.places.'.$photo->place) }}</a>@endforeach</div>
            @endif
            @if ($before && $before->photos->isNotEmpty())<x-form.checkbox name="keep_photos" :label="__('rental_handovers.fields.keep_photos', ['count' => Display::number($before->photos->count())])" :checked="true" />@endif
            @include('rental_handovers::partials.photo_inputs')
        </section>

        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.text name="giver" :label="__('rental_handovers.fields.giver')" :value="$before?->giver ?? $giver" maxlength="100" required />
            <x-form.text name="taker" :label="__('rental_handovers.fields.taker')" :value="$before?->taker ?? $taker" maxlength="100" required />
            <div class="sm:col-span-2">
                <x-form.checkbox name="confirmed" :label="__('rental_handovers.fields.confirmed')" :help="__('rental_handovers.help.confirmed')" />
                <div class="mt-2 max-w-sm"><x-form.text name="confirmed_name" :label="__('rental_handovers.fields.confirmed_name')" maxlength="100" /></div>
            </div>
        </section>

        <button type="submit" class="btn-primary w-full justify-center !py-3 !text-base sm:w-auto">{{ __('rental_handovers.'.$side.'.do') }}</button>
    </form>
</x-layouts.panel>
