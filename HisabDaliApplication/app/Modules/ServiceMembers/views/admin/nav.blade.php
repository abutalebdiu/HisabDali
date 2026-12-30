{{-- M81.16 The two admin pages of memberships. @include('service_members::admin.nav', ['at' => 'members']) Added by hand (batch 48). --}}
<nav class="mb-4 flex flex-wrap gap-1" aria-label="{{ __('service_members.admin.title') }}">
    @foreach (['members' => 'index', 'settings' => 'settings'] as $key => $name)
        <a href="{{ route('admin.service_members.'.$name) }}" @if ($at === $key) aria-current="page" @endif
           @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 font-medium text-indigo-700' => $at === $key, 'text-gray-600 hover:bg-gray-100' => $at !== $key])>{{ __('service_members.admin.nav.'.$key) }}</a>
    @endforeach
</nav>
