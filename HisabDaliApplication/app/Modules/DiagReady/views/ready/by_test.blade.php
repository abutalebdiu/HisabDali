{{-- M77.05 Papers that are not ready, by test: one round of a machine is ticked at once. Needs $tests (name => lines with their bill), $record, and what partials.nav needs. No name of a patient stands here. Added by hand (batch 45). --}}
@php use App\Modules\DiagReady\Support\Ready; use App\Support\Display; $w = fn (string $k, array $v = []) => __('diag_ready.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    @include('diag_ready::partials.nav')
    @error('papers')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    @if ($tests->isEmpty())<p class="card max-w-3xl text-gray-600">{{ $w('empty.waiting') }}</p>
    @else<form method="POST" action="{{ route('panel.diag_ready.many') }}" class="max-w-3xl space-y-3">@csrf
        @foreach ($tests as $name => $lines)<section class="card"><h2 class="font-semibold">{{ $name }} <span class="text-sm font-normal text-gray-600">({{ Display::number($lines->count()) }})</span></h2>
            <div class="mt-2 flex flex-wrap gap-2 text-sm">@foreach ($lines as $l)@php $late = $l->bill->ready_by?->isPast(); @endphp<label @class(['flex items-center gap-2 rounded-lg border px-3 py-2 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50', 'border-amber-400' => $late, 'border-gray-300' => ! $late])>@if ($record)<input type="checkbox" name="lines[]" value="{{ $l->getKey() }}" class="size-5 rounded border-gray-300 text-emerald-600">@endif<span>{{ $l->bill->label() }}@if ($late)<span class="block text-xs text-amber-800">{{ $w('late') }}</span>@endif</span></label>@endforeach</div></section>@endforeach
        @if ($record)<div class="sticky bottom-0 bg-white py-2"><button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ $w('do.many') }}</button></div>@endif
    </form>@endif
</x-layouts.panel>
