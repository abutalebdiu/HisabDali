{{-- M62.03 One piece with the button for its next step, inside the form of its order (tailor_work.step). Needs $order (with lines), $piece, $short. Added by hand (batch 37). --}}
@php $line = $order->lines->firstWhere('id', $piece->line_id); $next = \App\Modules\TailorWork\Support\Work::next($piece, $order); @endphp
<li class="flex items-center justify-between gap-3 py-2">
    <span class="flex min-w-0 items-start gap-2">@unless ($short)<input type="checkbox" name="pieces[]" value="{{ $piece->getKey() }}" class="mt-1 h-5 w-5 rounded border-gray-300 text-emerald-600" aria-label="{{ $piece->tagText() }}">@endunless
        <span class="min-w-0 text-sm"><span class="font-semibold tabular-nums">{{ $piece->tagText() }}</span> {{ $line?->label() }} · <span class="font-medium">{{ __('tailor_work.at.'.$piece->step) }}</span>@if ($piece->worker_name) · {{ $piece->worker_name }}@endif
            @if ($short && $line?->model)<span class="block text-gray-600">{{ $line->model }}</span>@endif @if ($piece->fix_note && $piece->step === 'fix')<span class="block text-amber-900">{{ $piece->fix_note }}</span>@endif</span></span>
    <input type="hidden" name="steps[{{ $piece->getKey() }}]" value="{{ $piece->step }}">
    @if ($next !== null && ! ($short && $piece->step === 'trial'))<button type="submit" name="one" value="{{ $piece->getKey() }}" class="btn-primary shrink-0">{{ __('tailor_work.next.'.($piece->step === 'trial' ? 'fits' : $next)) }}</button>
    @elseif ($next !== null)<a href="{{ route('panel.tailor_work.show', $order) }}" class="btn-primary shrink-0">{{ __('tailor_work.next.write_trial') }}</a>@endif
</li>
