{{-- M27.01 Looks at sick plants, the newest first (/panel/crop_photos). Needs $looks. Added by hand (batch 25). --}}
@php use App\Modules\FarmCases\Support\CaseSettings; use App\Support\Display; @endphp
<x-layouts.panel :title="__('crop_photos.title')">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('crop_photos.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('crop_photos.intro') }}</p></div>
        <a href="{{ route('panel.crop_photos.create') }}" class="btn-primary">+ {{ __('crop_photos.new') }}</a>
    </div>
    @if ($looks->isEmpty())
        <div class="card max-w-2xl space-y-3 text-gray-700"><p>{{ __('crop_photos.empty') }}</p>@include('crop_photos::partials.ways', ['crop' => null])</div>
    @else
        <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($looks as $look)
                <li class="card flex gap-3 !p-3 text-sm">
                    @if ($first = $look->files->first())<img src="{{ route('panel.crop_photos.picture', [$look, $first->page]) }}" alt="" loading="lazy" class="h-20 w-20 shrink-0 rounded-lg object-cover">@endif
                    <div class="min-w-0">
                        <a href="{{ route('panel.crop_photos.show', $look) }}" class="font-semibold text-emerald-800 hover:underline">{{ $look->crop?->label() }}, {{ __('crop_photos.parts.'.$look->plant_part) }}</a>
                        <p class="text-gray-600">{{ Display::date($look->created_at->copy()->timezone('Asia/Dhaka')) }}@if ($look->operation) · {{ $look->operation->title }}@endif</p>
                        <p>{{ $look->outcome ? __('crop_photos.outcomes.'.$look->outcome) : __('crop_photos.states.'.$look->stateNow()) }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $looks->links() }}</div>
        <p class="help mt-3">{{ __('crop_photos.kept', ['days' => Display::number((int) CaseSettings::get('photo_keep_days'))]) }}</p>
    @endif
</x-layouts.panel>
