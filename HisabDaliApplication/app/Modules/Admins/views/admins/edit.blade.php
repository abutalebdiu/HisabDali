{{-- M24.01 Admin users: change an admin's roles, with a reason. --}}
<x-layouts.admin :title="__('ui.edit_item', ['item' => $platformAdmin->name])">
    <a href="{{ route('admin.admins.show', $platformAdmin) }}" class="btn-link !px-0 !text-indigo-700">← {{ $platformAdmin->name }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-4">{{ __('ui.edit_item', ['item' => $platformAdmin->name]) }}</h1>

    <form method="POST" action="{{ route('admin.admins.update', $platformAdmin) }}" class="card max-w-3xl" novalidate>
        @csrf
        @method('PUT')
        @include('admins::admins._form')
        <div class="mt-6 flex flex-wrap gap-2">
            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>
            <a href="{{ route('admin.admins.show', $platformAdmin) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.admin>
