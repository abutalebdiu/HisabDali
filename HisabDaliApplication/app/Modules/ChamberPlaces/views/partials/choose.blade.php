{{-- M76.04 Which chamber the page is about: nothing at all for a doctor with one chamber. Needs $place (ChamberPlace or null = all); $all: may all be chosen; $closed: closed ones too; $sits: the chamber where the doctor sits now. Added by hand (batch 45). --}}
@php $mine = \App\Support\Access\CurrentBusiness::get(); $chambers = $mine === null ? collect() : \App\Modules\ChamberPlaces\Support\Places::all($mine)->filter(fn ($p) => $p->isActive() || ($closed ?? false) || $p->is($place)); $to = fn (string $id) => request()->fullUrlWithQuery(['place' => $id, 'page' => null, 'sitting' => null]); $pill = fn (bool $on) => 'shrink-0 rounded-full border px-3 py-2 text-sm '.($on ? 'border-emerald-600 bg-emerald-50 font-semibold text-emerald-800' : 'border-gray-300 text-gray-700'); @endphp
@if ($chambers->isNotEmpty())
    <nav class="mb-3 flex max-w-3xl gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('chamber_places.which') }}">
        @if ($all ?? false)<a href="{{ $to('all') }}" class="{{ $pill($place === null) }}" @if ($place === null) aria-current="true" @endif>{{ __('chamber_places.all') }}</a>@endif
        @foreach ($chambers as $p)<a href="{{ $to((string) $p->getKey()) }}" class="{{ $pill($p->is($place)) }}" @if ($p->is($place)) aria-current="true" @endif>{{ $p->label() }}</a>@endforeach
    </nav>
    @if (($sits ?? null) !== null && $place !== null && ! $sits->is($place))<p class="mb-3 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('chamber_places.sits', ['name' => $sits->name]) }} <a href="{{ $to((string) $sits->getKey()) }}" class="underline">{{ __('chamber_places.go') }}</a></p>@endif
@endif
