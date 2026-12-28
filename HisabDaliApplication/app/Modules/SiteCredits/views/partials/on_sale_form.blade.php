{{-- M64.02 In the common sale form: the site the goods are for. The script shows only sites of the chosen buyer; the server checks it anyway. Needs $sites; $siteNow (batch 39: the one of a quotation that is changed). Added by hand (batch 38). --}}
<section class="card grid gap-3 sm:grid-cols-2" data-sites>
    <div><label for="site_id" class="label">{{ __('site_credits.sale.label') }}</label>
        <select id="site_id" name="site_id" @class(['input', 'input-error' => $errors->has('site_id')])><option value="">{{ __('ui.select_one') }}</option>@foreach ($sites as $s)<option value="{{ $s->id }}" data-party="{{ $s->party_id }}" @selected((is_string(old('site_id')) ? old('site_id') : ($siteNow ?? request()->query('site'))) === (string) $s->id)>{{ $s->party?->name }} · {{ $s->name }}</option>@endforeach</select>
        <p class="help">{{ __('site_credits.sale.help') }}</p>@error('site_id')<p class="error">{{ $message }}</p>@enderror</div>
    @if ($errors->has('over') || $errors->has('site_over') || old('site_over'))<div>@allowed('commerce.hardware.site.manage')<x-form.text name="site_over" :label="__('site_credits.sale.over')" maxlength="200" />@endallowed @error('over')<p class="error">{{ $message }}</p>@enderror</div>@endif
</section>
<script>
    (() => {
        const box = document.currentScript.previousElementSibling, site = box.querySelector('select'), buyer = document.querySelector('[name=party_id]');
        if (!buyer) return;
        const show = () => { let any = false; [...site.options].forEach((o) => { if (!o.value) return; const mine = o.dataset.party === buyer.value; o.hidden = o.disabled = !mine; any = any || mine; if (!mine && o.selected) site.value = ''; }); box.classList.toggle('hidden', !any && !box.querySelector('.error')); };
        buyer.addEventListener('change', show); show();
    })();
</script>
