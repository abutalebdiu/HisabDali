{{-- The switches of one kind. Needs $kind, $shows, $mayPrivate, $consent, $prefix (for the ids), $locked. Added by hand (batch 18). --}}
@php use App\Modules\QrCodes\Support\QrFields; $picked = \App\Support\TickBox::picked('shows', array_keys(array_filter($shows))); @endphp
@unless ($locked){{ \App\Support\TickBox::mark('shows') }}@endunless
<div class="space-y-2">
    @foreach (array_keys(QrFields::FIELDS[$kind]) as $field)
        @continue($field === QrFields::SALON_PRICES && ! \App\Modules\SalonServices\Support\Services::hasPublicList(\App\Support\Access\CurrentBusiness::get()))
        @continue($field === QrFields::MOSQUE_ACCOUNTS && ! \App\Modules\MosquePublic\Support\PublicPage::offered(\App\Support\Access\CurrentBusiness::get()))
        @php $private = in_array($field, QrFields::PRIVATE, true); $off = $locked || ($private && ! $mayPrivate); @endphp
        <label for="{{ $prefix }}_{{ $field }}" @class(['flex items-start gap-3 text-sm', 'cursor-pointer' => ! $off, 'text-gray-500' => $off])>
            <input type="checkbox" id="{{ $prefix }}_{{ $field }}" name="shows[]" value="{{ $field }}" class="mt-0.5 h-4 w-4 accent-emerald-600" data-qr-switch="{{ $field }}" @checked(in_array($field, $picked, true)) @disabled($off)>
            <span><span class="font-medium">{{ __('qr_codes.shows.'.$kind.'.'.$field) }}</span>
                @if ($private)<span class="block text-xs text-gray-500">{{ __($mayPrivate ? 'qr_codes.shows.private' : 'qr_codes.shows.only_owner') }}</span>@endif
                @if ($field === 'papers')<span class="block text-xs text-gray-500">{{ __('qr_codes.shows.papers_help') }}</span>@endif
                @if ($field === 'pesticide')<span class="block text-xs text-gray-500">{{ __('qr_codes.shows.pesticide_help') }}</span>@endif
                @if ($field === 'farm_name' && $consent === null)<span class="block text-xs text-amber-800">{{ __('qr_codes.shows.farm_name_help') }} <a href="{{ route('panel.qr_codes.usual') }}#consent" class="underline">{{ __('qr_codes.consent.title') }}</a></span>@endif</span>
        </label>
    @endforeach
</div>
@error('shows.*')<p class="error">{{ $message }}</p>@enderror
