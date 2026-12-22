{{-- Status filter with counts for the two admin queues. Needs $route, $statuses (key => label), $status, $counts and $keep (other filters). Added by hand (batch 10). --}}
<nav class="mb-4 flex flex-wrap gap-2" aria-label="{{ __('sellers.fields.status') }}">
    @foreach ($statuses as $key => $label)
        <a href="{{ route($route, array_filter($keep) + ['status' => $key]) }}" @if ($status === $key) aria-current="page" @endif
           @class(['rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $status === $key, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $status !== $key])>
            {{ $label }} ({{ \App\Support\Display::number($counts[$key] ?? 0) }})
        </a>
    @endforeach
</nav>
