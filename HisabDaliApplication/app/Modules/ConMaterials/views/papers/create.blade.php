{{-- M45.04 Send goods to a site, bring them back, or move them to another site (/panel/con_materials/create?kind=&project=). Needs $kind, $project, $sites, $others, $stores, $items (item, there), $units, $today, $key, $usedAtOnce, $rows, $rowsMax. Added by hand (batch 28). --}}
@php
    use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Access\CurrentBusiness; $business = CurrentBusiness::get(); $send = $kind === 'send';
    $has = fn ($row) => count($stores) > 1 && $send ? collect($row['there'])->map(fn ($n, $s) => ($stores[$s] ?? '').': '.StockQty::text($row['item'], Num::format($n, 3), $business))->implode(', ') : __('con_materials.sites.there', ['qty' => StockQty::text($row['item'], Num::format((int) array_sum($row['there']), 3), $business)]);
@endphp
<x-layouts.panel :title="__('con_materials.form.'.$kind.'_title')">
    <p class="mb-2 text-sm"><a href="{{ $project ? route('panel.con_materials.site', $project) : route('panel.con_materials.index') }}" class="btn-link !px-0">← {{ $project ? $project->name : __('con_materials.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('con_materials.form.'.$kind.'_title') }}</h1>
    @if ($sites === [])<p class="card text-sm">{{ __($send ? 'con_materials.sites.none' : 'con_materials.form.no_site') }}</p>
    @elseif (! $send && $project === null)
        <form method="GET" action="{{ route('panel.con_materials.create') }}" class="card max-w-xl space-y-3"><input type="hidden" name="kind" value="{{ $kind }}">
            <p class="font-medium">{{ __('con_materials.form.pick_site') }}</p>
            <div class="grid gap-2">@foreach ($sites as $id => $name)<button type="submit" name="project" value="{{ $id }}" class="btn-secondary !justify-start text-left">{{ $name }}</button>@endforeach</div>
        </form>
    @elseif ($items === [])<p class="card text-sm">{{ __($send ? 'con_materials.form.no_stock' : 'con_materials.form.site_empty') }}</p>
    @elseif ($kind === 'move' && $others === [])<p class="card text-sm">{{ __('con_materials.form.no_other') }}</p>
    @else
        <form method="POST" action="{{ route('panel.con_materials.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="kind" value="{{ $kind }}">
            @foreach (['form', 'kind'] as $field)@error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
            @if ($send)<x-form.select name="project_id" :label="__('con_materials.fields.project_id')" :options="$sites" :value="$project?->getKey()" required />
            @else<input type="hidden" name="project_id" value="{{ $project->getKey() }}"><p>{{ __('con_materials.fields.project_id') }}: <span class="font-medium">{{ $project->label() }}</span></p>@error('project_id')<p class="error">{{ $message }}</p>@enderror @endif
            @if ($kind === 'move')<x-form.select name="to_project_id" :label="__('con_materials.fields.to_project_id')" :options="$others" :value="count($others) === 1 ? array_key_first($others) : null" required />
            @elseif (count($stores) > 1)<x-form.select name="store_id" :label="__($send ? 'con_materials.form.from' : 'con_materials.form.into')" :options="$stores" :value="array_key_first($stores)" required />
            @else<input type="hidden" name="store_id" value="{{ array_key_first($stores) }}">@endif
            <div><h2 class="font-semibold">{{ __('con_materials.form.what') }}</h2>@error('rows')<p class="error">{{ $message }}</p>@enderror
                @if (count($items) <= $rowsMax)<p class="text-sm text-gray-600">{{ __('con_materials.form.what_help') }}</p>
                    @include('con_materials::partials.item_rows', ['list' => array_map(fn ($r) => ['item' => $r['item'], 'text' => $has($r)], $items)])
                @else
                    @php $options = collect($items)->mapWithKeys(fn ($r) => [(string) $r['item']->getKey() => $r['item']->name.' ('.$has($r).')'])->all(); $all = collect($units)->reduce(fn ($c, $u) => $c + $u, []); @endphp
                    @foreach ([[0, $rows], [$rows, $rows * 3]] as [$from, $until])
                        @if ($from > 0)<details class="mt-2" @if (collect(range($from, $until - 1))->contains(fn ($i) => filled(old('rows.'.$i.'.qty')))) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">+ {{ __('con_materials.form.more_rows') }}</summary>@endif
                        @for ($i = $from; $i < $until; $i++)
                            <div class="grid grid-cols-2 gap-2 border-b border-gray-100 py-3 sm:grid-cols-4"><div class="col-span-2"><x-form.select :name="'rows['.$i.'][item_id]'" :options="$options" :aria-label="__('con_materials.fields.item')" /></div><x-form.number :name="'rows['.$i.'][qty]'" :decimals="3" :aria-label="__('con_materials.fields.qty')" :placeholder="__('con_materials.fields.qty')" /><x-form.select :name="'rows['.$i.'][unit_id]'" :options="$all" :aria-label="__('con_materials.fields.unit')" /></div>
                        @endfor
                        @if ($from > 0)</details>@endif
                    @endforeach
                @endif
            </div>
            <x-form.date name="day" :label="__('con_materials.fields.day')" :value="$today" :max="$today" required />
            @if ($send)<div><input type="hidden" name="used" value="0"><label class="flex items-start gap-3"><input type="checkbox" name="used" value="1" class="mt-1 h-5 w-5 rounded text-emerald-600" @checked(old('used', $usedAtOnce))><span>{{ __('con_materials.form.used') }}<span class="block text-sm text-gray-600">{{ __('con_materials.form.used_help') }}</span></span></label></div>@endif
            <details @if (filled(old('carried_by')) || filled(old('vehicle')) || filled(old('note')) || $errors->hasAny(['carried_by', 'vehicle', 'note'])) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('con_materials.form.details') }}</summary>
                <div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.text name="carried_by" :label="__('con_materials.fields.carried_by')" maxlength="80" /><x-form.text name="vehicle" :label="__('con_materials.fields.vehicle')" maxlength="80" /><div class="sm:col-span-2"><x-form.text name="note" :label="__('con_materials.fields.note')" maxlength="200" /></div></div></details>
            <button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto">{{ __('con_materials.form.save_'.$kind) }}</button>
        </form>
    @endif
</x-layouts.panel>
