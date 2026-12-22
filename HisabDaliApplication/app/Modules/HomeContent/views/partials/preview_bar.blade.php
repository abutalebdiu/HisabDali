{{-- M24.06 Over a preview: it is not live yet. Needs $page. Added by hand (batch 15). --}}
<div class="flex flex-wrap items-center justify-center gap-4 bg-indigo-700 px-4 py-3 text-sm text-white">
    <span>{{ __('home_content.preview.'.$page) }}</span>
    <a href="{{ route('admin.home_content.index', ['draft' => 1]) }}" class="rounded-lg bg-white px-4 py-1.5 font-medium text-indigo-800">{{ __('home_content.preview.back') }}</a>
</div>
