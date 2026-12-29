{{-- M78.01 The owner of an animal: picked by ?party=, looked for by ?q= (a page load), or typed below in the form. Needs $party, $found, $words, $here (route name), $args. Added by hand (batch 45). --}}
<section class="card mb-4 max-w-2xl"><h2 class="mb-2 font-semibold">{{ __('vet_animals.fields.party_id') }}</h2>
    @if ($party)
        <p class="font-medium">{{ $party->name }} <a href="{{ route($here, $args + ['other' => 1]) }}" class="ml-2 text-sm font-normal underline">{{ __('vet_animals.owner.other') }}</a></p>
    @else
        <form method="GET" action="{{ route($here, $args) }}" class="flex items-end gap-2" role="search">@foreach ($args as $k => $v)@if ($k === 'then')<input type="hidden" name="then" value="{{ $v }}">@endif @endforeach<div class="min-w-0 flex-1"><label for="find_q" class="label">{{ __('vet_animals.owner.find') }}</label><input type="search" id="find_q" name="q" value="{{ $words }}" maxlength="60" class="input"></div><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
        @if ($found === [])<p class="mt-2 text-sm text-gray-600">{{ __('vet_animals.owner.nobody') }}</p>
        @elseif ($found)<ul class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-200">@foreach ($found as $id => $label)<li><a href="{{ route($here, $args + ['party' => $id]) }}" class="block px-3 py-3 hover:bg-gray-50">{{ $label }}</a></li>@endforeach</ul>@endif
    @endif
</section>
