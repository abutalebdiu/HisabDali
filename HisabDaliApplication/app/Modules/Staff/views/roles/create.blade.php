{{-- M02.03 Roles: add a role, starting empty or from a ready-made role (FR-M02.03-03). --}}
<x-layouts.panel :title="__('ui.add_new', ['item' => __('roles.singular')])">
    <a href="{{ route('panel.roles.index') }}" class="btn-link !px-0">← {{ __('ui.back_to_list') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-3">{{ __('ui.add_new', ['item' => __('roles.singular')]) }}</h1>

    <div class="flex flex-wrap items-center gap-2 mb-4 text-sm">
        <span class="text-gray-600">{{ __('roles.copy_from') }}:</span>
        <a href="{{ route('panel.roles.create') }}" @class(['rounded-full px-3 py-1 border', 'bg-emerald-600 text-white border-emerald-600' => ! request('from'), 'bg-white border-gray-300 hover:bg-gray-50' => request('from')])>{{ __('roles.start_empty') }}</a>
        @foreach ($templates as $template)
            <a href="{{ route('panel.roles.create', ['from' => $template->getKey()]) }}" @class(['rounded-full px-3 py-1 border', 'bg-emerald-600 text-white border-emerald-600' => request('from') === $template->getKey(), 'bg-white border-gray-300 hover:bg-gray-50' => request('from') !== $template->getKey()])>{{ $template->optionLabel() }}</a>
        @endforeach
    </div>

    <form method="POST" action="{{ route('panel.roles.store') }}" novalidate>
        @csrf
        @include('staff::roles._form')
        <div class="mt-6 flex flex-wrap gap-2 sticky bottom-0 bg-gray-50/95 py-3">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.roles.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
