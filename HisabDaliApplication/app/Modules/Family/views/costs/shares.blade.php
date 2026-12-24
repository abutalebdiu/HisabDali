{{-- M53.02 Whether the common costs are divided on the page of a month, and by how many parts. Needs $members, $on, $none. Added by hand (batch 32). --}}
@php $w = fn (string $k) => __('family.share.'.$k); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-1 text-xl font-semibold">{{ $w('title') }}</h1><p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    <form method="POST" action="{{ route('panel.family_costs.shares.update') }}" class="card max-w-2xl" novalidate>@csrf @method('PUT')
        <label class="flex items-center gap-2"><input type="checkbox" name="on" value="1" @checked(old('on', $on))> {{ $w('on') }}</label>@error('on')<p class="error">{{ $message }}</p>@enderror
        <h2 class="mt-4 font-semibold">{{ $w('parts') }}</h2><p class="help">{{ $w('parts_help') }}</p>
        <div class="mt-3 grid gap-3 sm:grid-cols-2">@foreach ($members as $m)<x-form.number :name="'parts['.$m->id.']'" :label="$m->name" :value="$none && ($m->is_head || in_array($m->relation, ['husband', 'wife'], true)) ? 1 : $m->parts" :decimals="0" />@endforeach</div>
        <div class="mt-4 flex gap-2"><button type="submit" class="btn-primary">{{ $w('save') }}</button><a href="{{ route('panel.family_costs.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
