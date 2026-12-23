{{-- M33.05 Print and Excel of the page as it stands. Needs $formats. Added by hand (batch 25). --}}
@if ($formats !== [])
    <div class="mt-3 flex flex-wrap gap-2 print:hidden" role="group" aria-label="{{ __('reports.export.title') }}">
        @foreach ($formats as $f)<a href="{{ request()->fullUrlWithQuery(['export' => $f]) }}" class="btn-secondary !px-3 !py-1.5" @if ($f === 'pdf') target="_blank" rel="noopener" @endif>@include('site.partials.icon', ['name' => $f === 'pdf' ? 'doc' : 'download', 'class' => 'h-4 w-4']) {{ __('reports.export.formats.'.$f) }}</a>@endforeach
    </div>
@endif
