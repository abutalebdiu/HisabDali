{{-- M30.02 Print and Excel. Needs $formats, $url (fn(string format): string). Added by hand (batch 25). --}}
@if ($formats !== [])
    <div class="my-3 flex flex-wrap gap-2 print:hidden" role="group" aria-label="{{ __('reports.export.title') }}">
        @foreach ($formats as $f)<a href="{{ $url($f) }}" class="btn-secondary !px-3 !py-1.5" @if ($f === 'pdf') target="_blank" rel="noopener" @endif>@include('site.partials.icon', ['name' => $f === 'pdf' ? 'doc' : 'download', 'class' => 'h-4 w-4']) {{ __('reports.export.formats.'.$f) }}</a>@endforeach
    </div>
@endif
