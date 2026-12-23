{{-- M44.02 A box for something secret: never filled in again; says that it is written down, and lets it be taken away. Needs $field, $have, $last, $help; $tel for a mobile. Added by hand (batch 27). --}}
@php use App\Support\TickBox; $note = $have ? ($last ? __('travellers.why.keep', ['last' => '•••• '.$last]) : __('travellers.why.keep_plain')) : null; @endphp
<div>
    <label for="{{ $field }}" class="label">{{ __('travellers.fields.'.$field) }}</label>
    <input id="{{ $field }}" type="{{ ($tel ?? false) ? 'tel' : 'text' }}" name="{{ $field }}" value="" maxlength="{{ $field === 'health_note' ? 500 : 30 }}" autocomplete="off" @error($field) aria-invalid="true" aria-describedby="{{ $field }}_error" @enderror @class(['input', 'input-error' => $errors->has($field)])>
    @if ($note)<p class="help">{{ $note }}</p>@endif
    @if ($help)<p class="help">{{ $help }}</p>@endif
    @error($field)<p id="{{ $field }}_error" class="error">{{ $message }}</p>@enderror
    @if ($have)<label class="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" name="drop[]" value="{{ $field }}" @checked(in_array($field, TickBox::picked('drop'), true)) class="h-4 w-4 rounded border-gray-300 text-emerald-600"> {{ __('travellers.why.drop') }}</label>@endif
</div>
