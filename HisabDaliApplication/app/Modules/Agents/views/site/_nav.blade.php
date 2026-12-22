{{-- M19.05 The agent's own pages, and what went wrong. Needs $here. Added by hand (batch 17). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('agent_jobs.title') }}">
    @foreach (['home' => __('agent_jobs.home.jobs'), 'money' => __('agent_jobs.home.money'), 'income' => __('agent_jobs.home.income'), 'me' => __('agent_jobs.home.me')] as $key => $label)
        <a href="{{ route('agent.'.$key) }}" @class(['rounded-full px-4 py-2', 'bg-emerald-600 text-white' => $here === $key, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $here !== $key]) @if ($here === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@foreach (['agent', 'order'] as $key)@error($key)<p class="mb-4 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert">{{ $message }}</p>@enderror @endforeach
