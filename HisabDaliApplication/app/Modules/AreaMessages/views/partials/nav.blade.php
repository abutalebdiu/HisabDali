{{-- M22.05 The admin's pages of messages to a place in one row of tabs. @include('area_messages::partials.nav', ['active' => 'list']) Added by hand (batch 18). --}}
<nav class="mb-4 -mx-1 flex gap-1 overflow-x-auto px-1" aria-label="{{ __('area_messages.title') }}">
    @foreach (['list' => 'admin.area_messages.index', 'create' => 'admin.area_messages.place', 'settings' => 'admin.area_messages.settings'] as $key => $name)
        @continue($key === 'create' && ! App\Support\Access\Access::allows('admin.area_message.write'))
        <a href="{{ route($name) }}" @class(['whitespace-nowrap rounded-lg px-3 py-1.5 text-sm', 'bg-indigo-50 text-indigo-700 font-medium' => $active === $key, 'text-gray-600 hover:bg-gray-100' => $active !== $key]) @if ($active === $key) aria-current="page" @endif>{{ __('area_messages.nav.'.$key) }}</a>
    @endforeach
</nav>
