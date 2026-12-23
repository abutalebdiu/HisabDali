{{-- M30.02 For which one something is written. Needs $holders, $kind. Added by hand (batch 25). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('livestock.choose')">
    <a href="{{ route('panel.livestock.index') }}" class="btn-link !px-0">← {{ __('livestock.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('livestock.choose') }}</h1>
    @error('of')<p class="error mb-2" role="alert">{{ $message }}</p>@enderror
    @if ($holders->isEmpty())<p class="card text-gray-600">{{ __('livestock.choose_none') }}</p>
    @else
        <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($holders as $h)<li><a href="{{ route('panel.livestock.records.create', array_filter(['of' => $h->key, 'kind' => $kind])) }}" class="card flex items-center justify-between gap-2 !p-3 text-sm hover:border-emerald-600"><span class="font-medium">{{ $h->label }}</span>@if ($h->batch)<span class="shrink-0 text-gray-600">{{ __($h->heads->estimated ? 'livestock.now.about' : 'livestock.now.heads', ['n' => Display::number($h->alive)]) }}</span>@endif</a></li>@endforeach
        </ul>
    @endif
</x-layouts.panel>
