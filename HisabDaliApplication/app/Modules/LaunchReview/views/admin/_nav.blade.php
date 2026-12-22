{{-- M26.05 The pages of the review in one row of tabs. Needs $active. Added by hand (batch 18). --}}
<nav class="mb-4 -mx-1 flex gap-1 overflow-x-auto px-1" aria-label="{{ __('launch_review.title') }}">
    @foreach (['review' => 'admin.launch_review.index', 'findings' => 'admin.launch_review.findings.index', 'settings' => 'admin.launch_review.settings'] as $key => $name)
        <a href="{{ route($name) }}" @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 text-indigo-700 font-medium' => $active === $key, 'text-gray-600 hover:bg-gray-100' => $active !== $key]) @if ($active === $key) aria-current="page" @endif>{{ __('launch_review.nav.'.$key) }}</a>
    @endforeach
</nav>
@foreach (['review', 'finding'] as $bag)
    @error($bag)<p class="alert-error mb-4" role="alert">{{ $message }}</p>@enderror
@endforeach
