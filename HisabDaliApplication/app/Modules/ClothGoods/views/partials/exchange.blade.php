{{-- M62.01 Somebody wants another size: the memo opens on the common return page, then a new sale. Needs nothing. Added by hand (batch 37). --}}
@allowed('core.sales.sale_return.create')
    <form method="GET" action="{{ route('panel.cloth_goods.exchange') }}" class="card mt-4 flex max-w-xl flex-wrap items-end gap-2 text-sm print:hidden">
        <div class="grow"><x-form.text name="memo" :label="__('cloth_goods.exchange.label')" maxlength="40" :help="__('cloth_goods.exchange.help')" /></div>
        <button type="submit" class="btn-secondary">{{ __('cloth_goods.exchange.button') }}</button>
    </form>
@endallowed
