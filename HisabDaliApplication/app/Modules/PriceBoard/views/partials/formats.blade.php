{{-- M29.02 Print, Excel and CSV. Needs $formats, $url (format => address). Added by hand (batch 25). --}}
@if ($formats !== [])
    <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('reports.export.title') }}">
        @foreach ($formats as $f)<a href="{{ $url($f) }}" class="btn-secondary !px-3 !py-1.5" @if ($f === 'pdf') target="_blank" rel="noopener" @endif>@include('site.partials.icon', ['name' => $f === 'pdf' ? 'doc' : 'download', 'class' => 'h-4 w-4']) {{ __('reports.export.formats.'.$f) }}</a>@endforeach
    </div>
@endif
