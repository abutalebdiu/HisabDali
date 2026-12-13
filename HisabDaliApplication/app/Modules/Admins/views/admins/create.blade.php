{{-- M24.01 Admin users: give an existing HisabDali account admin access (FR-M24.01-07, -09). --}}
<x-layouts.admin :title="__('admins.grant')">
    <a href="{{ route('admin.admins.index') }}" class="btn-link !px-0 !text-indigo-700">← {{ __('ui.back_to_list') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-4">{{ __('admins.grant') }}</h1>

    <form method="POST" action="{{ route('admin.admins.store') }}" class="card max-w-3xl" novalidate>
        @csrf
        @include('admins::admins._form')
        <div class="mt-6 flex flex-wrap gap-2">
            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('admins.grant') }}</button>
            <a href="{{ route('admin.admins.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.admin>
