{{-- M13.19 One line of the sheet while it is worked on: $l (Lines), $personal. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Zakat\Support\Lines;
    use App\Support\Display;
    use App\Support\TickBox;

    $field = 'lines['.$l['id'].']';
    $dot = 'lines.'.$l['id'];
    $id = 'l_'.preg_replace('/[^a-z0-9]+/i', '_', $l['id']);
    $name = Lines::label($l);
    $note = Lines::note($l);
    $changed = Lines::changed($l);
    $taka = $l['software'] === null && (int) $l['paisa'] === 0 ? '' : Display::number(preg_replace('/\.00$/', '', Money::toTaka((int) $l['paisa'])));
@endphp
<li class="py-3">
    <div class="flex items-start gap-3">
        {{ TickBox::mark($field.'[used]') }}
        <input type="checkbox" id="{{ $id }}_used" name="{{ $field }}[used]" value="1" @checked(TickBox::on($field.'[used]', $l['used'])) class="mt-1 h-5 w-5 shrink-0 rounded border-gray-300 text-emerald-600" aria-label="{{ __('zakat.count_it', ['name' => $name]) }}">
        <div class="min-w-0 grow">
            @if ($l['own'])
                <input type="text" name="{{ $field }}[name]" value="{{ old($dot.'.name', $name) }}" maxlength="100" class="input" aria-label="{{ __('zakat.fields.name') }}">
            @else
                <label for="{{ $id }}_used" class="font-medium break-words">{{ $name }}</label>
            @endif
            @if ($note !== '')<p class="text-xs text-gray-600">{{ $note }}</p>@endif
            @if ($changed)<p class="text-xs text-gray-600">{{ __($personal ? 'zakat.found_own' : 'zakat.found', ['amount' => Money::show((int) $l['software'])]) }}</p>@endif
        </div>
        <div class="w-32 shrink-0 sm:w-40">
            <input type="text" inputmode="decimal" autocomplete="off" name="{{ $field }}[taka]" value="{{ old($dot.'.taka', $taka) }}" placeholder="০" aria-label="{{ $name }}: {{ __('zakat.fields.taka') }}" @class(['input text-right', 'input-error' => $errors->has($dot.'.taka')])>
        </div>
    </div>
    @error($dot.'.taka')<p class="error">{{ $message }}</p>@enderror
    @error($dot.'.name')<p class="error">{{ $message }}</p>@enderror
    @if ($l['software'] !== null && ! $personal)
        <details class="mt-1 pl-8" @if ($changed || $errors->has($dot.'.why') || old($dot.'.why')) open @endif>
            <summary class="cursor-pointer text-xs text-gray-500">{{ __('zakat.why_label') }}</summary>
            <input type="text" name="{{ $field }}[why]" value="{{ old($dot.'.why', $l['why']) }}" maxlength="200" aria-label="{{ $name }}: {{ __('zakat.fields.why') }}" @class(['input mt-1', 'input-error' => $errors->has($dot.'.why')])>
            @error($dot.'.why')<p class="error">{{ $message }}</p>@enderror
        </details>
    @endif
</li>
