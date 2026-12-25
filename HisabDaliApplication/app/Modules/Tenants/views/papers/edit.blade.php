{{-- M55.01 NID, pictures and who to call of a tenant: only what is needed. A number stands with its last four; the whole after a press that is written down. Needs $tenancy, $paper (or null), $whole, $may. Added by hand (batch 33). --}}
@php
    use App\Modules\CommunityPeople\Support\PeopleList; use App\Modules\Tenants\Models\TenantPaper; use App\Support\Display;
    $contact = $paper?->contact() ?? ['name' => null, 'relation' => null]; $f = fn (string $k) => __('rent_papers.fields.'.$k);
@endphp
<x-layouts.panel :title="__('rent_papers.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.rent_tenants.show', $tenancy) }}" class="btn-link !px-0">← {{ $tenancy->party?->name }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('rent_papers.of', ['name' => $tenancy->party?->name]) }}</h1><p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('rent_papers.help') }}</p>
    @foreach (['form', 'yes'] as $key)@error($key)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($paper?->nid_last4 || $paper?->emergency_mobile_last4)
        <section class="card mb-4 max-w-2xl text-sm"><dl class="grid gap-2 sm:grid-cols-2">
            @foreach (['nid', 'emergency_mobile'] as $field)@if ($paper->getAttribute($field.'_last4'))<div><dt class="text-gray-600">{{ $f($field) }}</dt><dd class="text-base font-medium">{{ $whole ? ($field === 'nid' ? Display::digits((string) $paper->nid) : PeopleList::mobile($paper->emergency_mobile)) : Display::digits((string) $paper->maskedSensitive($field)) }}</dd></div>@endif @endforeach</dl>
            @if (! $whole)<form method="POST" action="{{ route('panel.rent_tenants.papers.number', $tenancy) }}" class="mt-3">@csrf<button type="submit" class="btn-secondary">{{ __('rent_papers.whole') }}</button><p class="help mt-1">{{ __('rent_papers.whole_help') }}</p></form>@endif</section>
    @endif
    <form method="POST" action="{{ route('panel.rent_tenants.papers.update', $tenancy) }}" enctype="multipart/form-data" class="card max-w-2xl space-y-5" novalidate autocomplete="off">@csrf @method('PUT')
        <div><label for="nid" class="label">{{ $f('nid') }}</label><input type="text" id="nid" name="nid" value="" inputmode="numeric" autocomplete="off" maxlength="25" @class(['input', 'input-error' => $errors->has('nid')])>
            <p class="help">{{ __('rent_papers.'.($paper?->nid_last4 ? 'keep' : 'nid_help')) }}</p>@if ($paper?->nid_last4)<label class="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_nid" value="1" class="h-5 w-5 rounded border-gray-300"> {{ __('rent_papers.remove_number') }}</label>@endif @error('nid')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
        <fieldset><legend class="font-medium">{{ __('rent_papers.pictures') }}</legend><p class="help">{{ __('rent_papers.pictures_help') }}</p>
            <div class="mt-2 space-y-3">@foreach (array_keys(TenantPaper::PICTURES) as $kind)
                <div><label for="{{ $kind }}" class="label">{{ $f($kind) }}</label>@if ($paper?->has($kind))<p class="mb-1 flex flex-wrap items-center gap-3 text-sm"><a href="{{ route('panel.rent_tenants.papers.picture', [$tenancy, $kind]) }}" target="_blank" rel="noopener nofollow" class="btn-secondary">{{ __('rent_papers.look') }}</a><label class="flex items-center gap-2"><input type="checkbox" name="drop[]" value="{{ $kind }}" class="h-5 w-5 rounded border-gray-300"> {{ __('rent_papers.drop') }}</label></p>@endif
                    <input type="file" id="{{ $kind }}" name="{{ $kind }}" accept="image/jpeg,image/png,image/webp" class="block w-full text-sm">@error($kind)<p class="error" role="alert">{{ $message }}</p>@enderror</div>
            @endforeach</div></fieldset>
        <fieldset><legend class="font-medium">{{ __('rent_papers.emergency') }}</legend>
            <div class="mt-2 grid gap-4 sm:grid-cols-2"><x-form.text name="emergency_name" :label="$f('emergency_name')" :value="$contact['name']" maxlength="100" /><x-form.text name="emergency_relation" :label="$f('emergency_relation')" :value="$contact['relation']" maxlength="40" />
                <div><label for="emergency_mobile" class="label">{{ $f('emergency_mobile') }}</label><input type="tel" id="emergency_mobile" name="emergency_mobile" value="" autocomplete="off" maxlength="20" @class(['input', 'input-error' => $errors->has('emergency_mobile')])>@if ($paper?->emergency_mobile_last4)<p class="help">{{ __('rent_papers.keep') }}</p><label class="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_emergency_mobile" value="1" class="h-5 w-5 rounded border-gray-300"> {{ __('rent_papers.remove_number') }}</label>@endif @error('emergency_mobile')<p class="error" role="alert">{{ $message }}</p>@enderror</div></div></fieldset>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
    @if ($paper !== null)<details class="card mt-4 max-w-2xl"><summary class="cursor-pointer text-sm text-red-700">{{ __('rent_papers.clear') }}</summary><p class="help mt-2">{{ __('rent_papers.clear_help') }}</p>
        <form method="POST" action="{{ route('panel.rent_tenants.papers.clear', $tenancy) }}" class="mt-2 space-y-2">@csrf @method('DELETE')<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="yes" value="1" class="h-5 w-5 rounded border-gray-300"> {{ __('rent_papers.yes') }}</label><button type="submit" class="btn-danger">{{ __('rent_papers.clear') }}</button></form></details>@endif
</x-layouts.panel>
