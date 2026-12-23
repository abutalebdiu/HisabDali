{{-- M45.04 Counting on a site (/panel/con_materials/sites/{id}/count). Needs $project, $rows, $units, $today, $key, $manages. Added by hand (batch 28). --}}
@php use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Access\CurrentBusiness; $business = CurrentBusiness::get(); @endphp
<x-layouts.panel :title="__('con_materials.counting.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_materials.site', $project) }}" class="btn-link !px-0">← {{ $project->name }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('con_materials.counting.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('con_materials.counting.intro') }}</p>
    @if ($project->isOver())<p class="card text-sm">{{ __('con_materials.sites.over', ['state' => $project->stateLabel()]) }}</p>
    @elseif ($rows === [])<p class="card text-sm">{{ __('con_materials.sites.empty') }}</p>
    @else
        <form method="POST" action="{{ route('panel.con_materials.count.save', $project) }}" class="card max-w-2xl" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
            @foreach (['rows', 'form', 'project_id'] as $field)@error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
            <ul class="divide-y divide-gray-100">
                @foreach ($rows as $i => $r)
                    @php $id = (string) $r['item']->getKey(); $mine = $units[$id] ?? []; @endphp
                    <li class="space-y-2 py-3">
                        <div class="flex items-center justify-between gap-3">
                            <label for="qty_{{ $id }}" class="min-w-0"><span class="block break-words font-medium">{{ $r['item']->name }}</span><span class="block text-sm text-gray-600">{{ __('con_materials.counting.book', ['qty' => StockQty::text($r['item'], Num::format($r['now'], 3), $business)]) }}</span></label>
                            <div class="flex items-center gap-2"><input type="hidden" name="rows[{{ $i }}][item_id]" value="{{ $id }}">
                                <input type="text" id="qty_{{ $id }}" name="rows[{{ $i }}][qty]" value="{{ old('rows.'.$i.'.qty') }}" inputmode="decimal" autocomplete="off" placeholder="{{ __('con_materials.counting.found') }}" @class(['input !w-28 text-right text-lg', 'input-error' => $errors->has('rows.'.$i.'.qty')])>
                                @if (count($mine) > 1)<select name="rows[{{ $i }}][unit_id]" class="input !w-24" aria-label="{{ __('con_materials.fields.unit') }}">@foreach ($mine as $unit => $name)<option value="{{ $unit }}" @selected(old('rows.'.$i.'.unit_id', array_key_first($mine)) === (string) $unit)>{{ $name }}</option>@endforeach</select>@else<span class="w-14 text-sm text-gray-700">{{ reset($mine) ?: $r['item']->unitSymbol() }}</span>@endif</div>
                        </div>
                        @if ($manages)<fieldset class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm"><legend class="sr-only">{{ __('con_materials.counting.less') }}</legend><span class="text-gray-600" aria-hidden="true">{{ __('con_materials.counting.less') }}:</span>@foreach (['use', 'loss'] as $part)<label class="flex items-center gap-1.5"><input type="radio" name="rows[{{ $i }}][part]" value="{{ $part }}" class="h-5 w-5 text-emerald-600" @checked(old('rows.'.$i.'.part', 'use') === $part)> {{ __('con_materials.counting.part.'.$part) }}</label>@endforeach</fieldset>@endif
                        @foreach (['qty', 'unit_id', 'part'] as $field)@error('rows.'.$i.'.'.$field)<p class="error !mt-0">{{ $message }}</p>@enderror @endforeach
                    </li>
                @endforeach
            </ul>
            @if ($manages)<div class="mt-2"><x-form.text name="loss_reason" :label="__('con_materials.fields.loss_reason')" :help="__('con_materials.counting.loss_help')" maxlength="200" /></div>@else<p class="help">{{ __('con_materials.counting.loss_who') }}</p>@endif
            <div class="mt-3 grid gap-3 sm:grid-cols-2"><x-form.date name="day" :label="__('con_materials.fields.day')" :value="$today" :max="$today" required /><x-form.text name="note" :label="__('con_materials.fields.note')" maxlength="200" /></div>
            <button type="submit" class="btn-primary mt-4 w-full justify-center !py-3 text-base sm:w-auto">{{ __('con_materials.counting.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
