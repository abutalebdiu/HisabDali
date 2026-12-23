{{-- M81.11 From the money page to the list of jobs. Needs $at (money, jobs). Added by hand (batch 23). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('service_books.title') }}">
    @foreach (['money' => 'panel.service_money.index', 'jobs' => 'panel.service_jobs.index'] as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('service_books.nav.'.$key) }}</a>
    @endforeach
</nav>
