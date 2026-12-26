{{-- M62.02 Figures of one measuring as a small list. Needs $set (as Figures::of()). Only on pages behind measure.view. Added by hand (batch 37). --}}
@php use App\Modules\TailorMeasures\Support\Figures; @endphp
<dl class="mt-2 grid grid-cols-3 gap-2 text-sm sm:grid-cols-4">
    @foreach (Figures::rows($set) as [$word, $figure])<div class="rounded-lg bg-gray-50 px-2 py-1.5"><dt class="text-xs text-gray-600">{{ $word }}</dt><dd class="text-lg font-semibold tabular-nums">{{ $figure }}</dd></div>@endforeach
</dl>
@if (filled($set['sit'] ?? null))<p class="mt-2 text-sm">{{ __('tailor_measures.fields.sit') }}: <span class="font-medium">{{ $set['sit'] }}</span></p>@endif
