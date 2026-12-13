{{-- M02.03 Roles: one role, its permissions and who has it. --}}
@php
    use App\Support\Display;
    $isOwner = $role->isOwner();
@endphp

<x-layouts.panel :title="$role->optionLabel()">
    <a href="{{ route('panel.roles.index') }}" class="btn-link !px-0">← {{ __('ui.back_to_list') }}</a>

    <div class="mt-1 flex flex-wrap items-center justify-between gap-3 mb-4">
        <h1 class="text-xl sm:text-2xl font-semibold flex items-center gap-2">
            @if ($isOwner)@include('site.partials.icon', ['name' => 'lock', 'class' => 'h-5 w-5 text-indigo-600'])@endif
            {{ $role->optionLabel() }}
        </h1>
        @unless ($isOwner)
            <div class="flex gap-2">
                @allowed('core.business.role.update')
                <a href="{{ route('panel.roles.edit', $role) }}" class="btn-primary">{{ __('ui.edit') }}</a>
                @endallowed
                @allowed('core.business.role.create')
                <a href="{{ route('panel.roles.create', ['from' => $role->getKey()]) }}" class="btn-secondary">{{ __('roles.copy_from') }}</a>
                @endallowed
            </div>
        @endunless
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="lg:col-span-2" aria-labelledby="perm-title">
            <h2 id="perm-title" class="font-semibold mb-2">{{ __('roles.permissions') }}</h2>
            @if ($isOwner)
                <p class="card text-sm text-gray-700">{{ __('roles.owner_all') }}</p>
            @else
                @include('staff::roles.partials.checklist', ['readonly' => true])
            @endif
        </section>

        <aside class="space-y-4">
            <section class="card p-0" aria-labelledby="who-title">
                <h2 id="who-title" class="font-semibold px-4 pt-4">{{ __('roles.who') }}</h2>
                @if ($members->isEmpty())
                    <p class="px-4 py-3 text-sm text-gray-500">{{ __('roles.nobody') }}</p>
                @else
                    <ul class="mt-2 divide-y divide-gray-100">
                        @foreach ($members as $member)
                            <li class="px-4 py-2.5 flex items-center justify-between gap-2 text-sm">
                                <a href="{{ route('panel.staff.show', $member) }}" class="hover:underline truncate">{{ $member->name }}</a>
                                @include('staff::staff.partials.badge', ['membership' => $member])
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @unless ($isOwner)
                @allowed('core.business.role.delete')
                <form method="POST" action="{{ route('panel.roles.destroy', $role) }}" class="card">
                    @csrf
                    @method('DELETE')
                    <p class="text-sm text-gray-600">{{ $members->isEmpty() ? __('ui.confirm_delete', ['item' => __('roles.singular')]) : __('roles.in_use', ['count' => Display::number($members->count())]) }}</p>
                    <button type="submit" class="btn-danger mt-3" @disabled($members->isNotEmpty())>{{ __('ui.delete') }}</button>
                </form>
                @endallowed
            @endunless
        </aside>
    </div>
</x-layouts.panel>
