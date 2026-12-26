{{-- M63.04 Papers of the seller and NEIR on the forms of buying and exchange. Needs $papers (UsedSettings::of). The NID never comes back after a refusal. Added by hand (batch 38). --}}
@php use App\Support\Display; @endphp
@if ($papers['ask_paper'])
    <details @if ($errors->hasAny(['nid', 'photo', 'told'])) open @endif class="card mb-4"><summary class="cursor-pointer font-semibold">{{ __('used_papers.form.title') }}</summary>
        <div class="mt-2 space-y-3"><p class="help">{{ __('used_papers.form.help', ['n' => Display::number($papers['paper_months'])]) }}</p>
            <div><label for="nid" class="label">{{ __('used_papers.fields.nid') }}</label><input type="text" id="nid" name="nid" inputmode="numeric" autocomplete="off" maxlength="30" @class(['input', 'input-error' => $errors->has('nid')])>@error('nid')<p class="error">{{ $message }}</p>@enderror</div>
            <div><label for="photo" class="label">{{ __('used_papers.fields.photo') }}</label><input type="file" id="photo" name="photo" accept="image/*" class="input">@error('photo')<p class="error">{{ $message }}</p>@enderror</div>
            <x-form.checkbox name="told" :label="__('used_papers.fields.told')" /></div></details>
@endif
<section class="card mb-4"><h2 class="font-semibold">{{ __('used_phones.neir.title') }}</h2><p class="mt-1 text-sm text-gray-700">{{ __('used_phones.neir.text') }}</p><p class="help">{{ __('used_phones.neir.source') }}</p><x-form.checkbox name="neir" :label="__('used_phones.form.neir')" /></section>
