{{-- M02.03 Roles: name and permission checklist, shared by the add and edit forms. --}}
<div class="card">
    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.text name="name_bn" :label="__('roles.fields.name_bn')" :value="$role->name_bn" required maxlength="60" />
        <x-form.text name="name_en" :label="__('roles.fields.name_en')" :value="$role->name_en" maxlength="60" />
    </div>
</div>

<section class="mt-4" aria-labelledby="perm-title">
    <h2 id="perm-title" class="font-semibold">{{ __('roles.permissions') }}</h2>
    <p class="text-sm text-gray-600 mb-3">{{ __('roles.permissions_help') }}</p>
    @error('permissions')<p class="error mb-2">{{ $message }}</p>@enderror
    @error('permissions.*')<p class="error mb-2">{{ $message }}</p>@enderror
    {{ \App\Support\TickBox::mark('permissions') }}
    @include('staff::roles.partials.checklist', ['checked' => \App\Support\TickBox::picked('permissions', $checked)])
</section>
