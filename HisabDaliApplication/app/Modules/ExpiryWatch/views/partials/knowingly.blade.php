{{-- M60.04 After a refusal: feed that is out of date may be sold knowingly, with a word, by who may put the stock right. Nothing is shown before. Added by hand (batch 37). --}}
@if ($errors->has('expired_note') || old('expired_ok'))
    <div class="card space-y-3 border-amber-300 bg-amber-50" role="alert">
        @if (\App\Support\Access\Access::allows(\App\Modules\ExpiryWatch\Support\SaleStops::KEY))
            <x-form.checkbox name="expired_ok" :label="__('expiry_watch.knowingly.tick')" :checked="false" />
            <x-form.text name="expired_note" :label="__('expiry_watch.knowingly.note')" maxlength="200" :placeholder="__('expiry_watch.knowingly.example')" />
        @else
            <p class="text-sm text-amber-900">{{ $errors->first('expired_note') }}</p>
        @endif
    </div>
@endif
