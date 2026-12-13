{{--
    Page shell for the HisabDali admin panel (/admin). For now it reuses the
    panel shell with the admin menu; MS1a part 2 gives it its own look.

    <x-layouts.admin :title="__('units.title')"> ... </x-layouts.admin>
--}}
@props(['title' => null])

<x-layouts.panel area="admin" :title="$title">
    {{ $slot }}
</x-layouts.panel>
