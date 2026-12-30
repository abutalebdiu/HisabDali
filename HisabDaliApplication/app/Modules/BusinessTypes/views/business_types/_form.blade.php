{{--
    M31.02 The fields of a business type, for a new one and for a change (batch 49; taken out of edit).
    $type, $made (the code does not know it), $modules (codes offered), $modes (choices per module).
--}}
@php
    use App\Modules\BusinessTypes\Models\BusinessType;
    use App\Modules\ModuleRegistry\Support\ModuleCatalog;

    $menusText = implode("\n", array_map(fn ($m) => $m['bn'].' | '.$m['en'], (array) $type->menus));
    $modeOptions = ['none' => __('business_types.options.mode.none')] + collect($modes)->mapWithKeys(fn ($m) => [$m => __('business_types.options.mode.'.$m)])->all();
@endphp

<div class="grid gap-4 sm:grid-cols-2">
    <x-form.text name="name_bn" :label="__('business_types.fields.name_bn')" :value="$type->name_bn" required maxlength="80" />
    <x-form.text name="name_en" :label="__('business_types.fields.name_en')" :value="$type->name_en" required maxlength="80" />
    <x-form.select name="group" :label="__('business_types.fields.group')" :value="$type->group" required :options="$made ? \Illuminate\Support\Arr::except(__('business_types.options.group'), 'personal') : __('business_types.options.group')" :help="$made ? __('business_types.help.group_made') : null" />
    <x-form.select name="status" :label="__('business_types.fields.status')" :value="$type->status" required :options="__('business_types.options.status')" :help="__('business_types.help.status')" />
    <x-form.text name="icon" :label="__('business_types.fields.icon')" :value="$type->icon" maxlength="16" :help="__('business_types.help.icon')" />
    <x-form.number name="sort" :label="__('business_types.fields.sort')" :value="$type->sort" required :decimals="0" :help="__('business_types.help.sort')" />
</div>

<fieldset class="mt-6" @error('modules') aria-invalid="true" aria-describedby="modules_error" @enderror>
    <legend class="label">{{ __('business_types.fields.modules') }}</legend>
    <p class="help mb-2">{{ $made ? __('business_types.help.modules_made') : __('business_types.help.modules') }}</p>
    @error('modules')
        <p id="modules_error" class="error mb-2">{{ $message }}</p>
    @enderror
    <div class="grid gap-2 md:grid-cols-2">
        @foreach ($modules as $code)
            @php
                $field = 'modules.'.$code;
                $current = old('modules.'.$code, $type->modeOf($code) ?? 'none');
                $module = ModuleCatalog::find($code);
            @endphp
            <div class="rounded-lg border border-gray-200 px-3 py-2">
                <label for="modules_{{ $code }}" class="flex items-center justify-between gap-2 text-sm">
                    <span class="min-w-0">
                        <span class="font-mono text-gray-500">{{ $code }}</span> {{ ModuleCatalog::name($code) }}
                        @if ($module && ! $module->isBuilt())
                            <span class="block text-xs text-amber-700">{{ isset(ModuleCatalog::PART_OF[$code]) ? __('business_types.part_of', ['module' => ModuleCatalog::name(ModuleCatalog::PART_OF[$code])]) : __('modules.options.status.coming') }}</span>
                        @elseif ($module && $module->rollout !== 'all')
                            <span class="block text-xs text-amber-700">{{ __('modules.options.rollout.'.$module->rollout) }}</span>
                        @endif
                    </span>
                    <select id="modules_{{ $code }}" name="modules[{{ $code }}]" @class(['input !w-40 shrink-0', 'input-error' => $errors->has($field)])
                            @error($field) aria-invalid="true" aria-describedby="modules_{{ $code }}_error" @enderror>
                        @foreach ($modeOptions as $value => $text)
                            <option value="{{ $value }}" @selected($current === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </label>
                @error($field)
                    <p id="modules_{{ $code }}_error" class="error">{{ $message }}</p>
                @enderror
            </div>
        @endforeach
    </div>
</fieldset>

<div class="grid gap-4 sm:grid-cols-2 mt-6">
    <x-form.textarea name="menus" :label="__('business_types.fields.menus')" :value="$menusText" required :help="$made ? __('business_types.help.menus_made') : __('business_types.help.menus')" />
    <x-form.textarea name="reason" :label="__('business_types.fields.reason')" required maxlength="250" :help="__('business_types.help.reason')" />
</div>
