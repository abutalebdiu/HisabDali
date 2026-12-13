{{--
    Permission checklist, grouped by module (FR-M02.03-04). Items only the
    owner may do are shown with a lock and can't be ticked (FR-M02.03-06).
    With $readonly every box is shown but none can change (role details page).
--}}
@php
    $readonly = $readonly ?? false;
    $checked = array_map('strval', (array) $checked);
@endphp

<div class="grid gap-3 md:grid-cols-2">
    @foreach ($catalogue as $groupKey => $group)
        @php
            $keys = array_keys($group['permissions']);
            $on = count(array_intersect($keys, $checked));
        @endphp
        <fieldset class="rounded-xl border border-gray-200 bg-white" data-perm-group>
            <legend class="sr-only">{{ $group['label'] }}</legend>
            <div class="flex items-center justify-between gap-2 px-3 py-2 border-b border-gray-100 bg-gray-50 rounded-t-xl">
                <span class="font-medium text-sm">{{ $group['label'] }}</span>
                <span class="flex items-center gap-2">
                    <span class="text-xs text-gray-500">{{ \App\Support\Display::number($on) }}/{{ \App\Support\Display::number(count($keys)) }}</span>
                    @unless ($readonly)
                        <button type="button" class="text-xs text-emerald-700 hover:underline" data-perm-all>{{ __('roles.all_in_group') }}</button>
                    @endunless
                </span>
            </div>
            <ul class="p-2 space-y-0.5">
                @foreach ($group['permissions'] as $key => $permission)
                    @php $isOn = in_array($key, $checked, true); @endphp
                    <li>
                        <label @class(['flex items-center gap-3 rounded-lg px-2 py-1.5 text-sm', 'cursor-pointer hover:bg-gray-50' => ! $readonly && ! $permission['owner_only'], 'text-gray-400' => $permission['owner_only']])>
                            @if ($permission['owner_only'])
                                <span class="h-4 w-4 grid place-items-center text-gray-400">@include('site.partials.icon', ['name' => 'lock', 'class' => 'h-4 w-4'])</span>
                                <span class="flex-1">{{ $permission['label'] }}</span>
                                <span class="text-[10px] rounded bg-gray-100 px-1.5 py-0.5">{{ __('roles.owner_only') }}</span>
                            @else
                                <input type="checkbox" name="permissions[]" value="{{ $key }}" class="h-4 w-4 rounded border-gray-300 text-emerald-600 accent-emerald-600" @checked($isOn) @disabled($readonly)>
                                <span class="flex-1">{{ $permission['label'] }}</span>
                            @endif
                        </label>
                    </li>
                @endforeach
            </ul>
        </fieldset>
    @endforeach
</div>

@unless ($readonly)
    <script>
        document.querySelectorAll('[data-perm-all]').forEach(function (button) {
            button.addEventListener('click', function () {
                var boxes = button.closest('[data-perm-group]').querySelectorAll('input[type=checkbox]:not(:disabled)');
                var turnOn = Array.prototype.some.call(boxes, function (b) { return ! b.checked; });
                boxes.forEach(function (b) { b.checked = turnOn; });
            });
        });
    </script>
@endunless
