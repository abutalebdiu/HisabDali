{{-- M66.01 Words written before in a field, one press fills it; with javascript only (the field works without). Needs $for (name of the field), $words. Added by hand (batch 39). --}}
@if ($words !== [])
    <div class="mt-1 flex-wrap items-center gap-1.5 text-xs text-gray-600" data-chips="{{ $for }}" hidden style="display: none"><span>{{ __('book_goods.used_before') }}</span>@foreach (array_slice($words, 0, 8) as $word)<button type="button" class="rounded-full border border-gray-200 bg-white px-2.5 py-1" data-chip="{{ $word }}">{{ $word }}</button>@endforeach</div>
@endif
