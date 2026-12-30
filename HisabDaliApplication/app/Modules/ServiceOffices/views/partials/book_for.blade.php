{{-- M81.16 On the booking form: for myself, or for a place of an office this person may ask for. Needs $user, $office (OfficePlace or null), $self and $choices of the form. Draws nothing for somebody without an office. Added by hand (batch 48). --}}
@php use App\Modules\ServiceOffices\Support\OfficeRequests; $ours = OfficeRequests::placesOf($user); $keep = array_diff_key($choices, ['for' => 1, 'district' => 1, 'upazila' => 1]); @endphp
@if ($ours->isNotEmpty())
    <p class="mt-4 text-sm font-medium text-gray-900">{{ __('service_offices.book.for') }}</p>
    <p class="mt-2 flex flex-wrap gap-2">
        <a href="{{ $self.($keep === [] ? '' : '?'.http_build_query($keep)) }}" @class(['inline-flex min-h-10 items-center rounded-full border px-4 py-1.5 text-sm', 'border-teal-600 bg-teal-50 font-semibold text-teal-900' => $office === null, 'border-gray-300 text-gray-700 hover:border-teal-400' => $office !== null])>{{ __('service_offices.book.me') }}</a>
        @foreach ($ours as $p)
            <a href="{{ $self.'?'.http_build_query(['for' => $p->getKey()] + $keep) }}" @class(['inline-flex min-h-10 items-center rounded-full border px-4 py-1.5 text-sm', 'border-teal-600 bg-teal-50 font-semibold text-teal-900' => $p->is($office), 'border-gray-300 text-gray-700 hover:border-teal-400' => ! $p->is($office)]) @if ($p->is($office)) aria-current="true" @endif>{{ $p->office->name }}: {{ $p->label }}</a>
        @endforeach
    </p>
@endif
@if ($office !== null)
    <input type="hidden" name="for" value="{{ $office->getKey() }}">
    <p class="mt-4 rounded-xl bg-teal-50 px-4 py-3 text-sm text-teal-900">{{ __('service_offices.book.at', ['office' => $office->office->name, 'place' => $office->label]) }}<span class="block text-gray-700">{{ \App\Support\Display::digits($office->address_line) }}, {{ $office->areaLabel() }}</span></p>
@endif
