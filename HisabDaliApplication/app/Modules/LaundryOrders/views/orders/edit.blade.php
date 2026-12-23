{{-- M43.01 Changing an order while nothing is billed: lines that are there (garment and work stay), new rows, day, discount, note. Needs $order, $look, OrderForm::data(). Added by hand (batch 27). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $trim = fn ($v) => rtrim(rtrim((string) $v, '0'), '.'); @endphp
<x-layouts.panel :title="__('laundry_orders.edit_title', ['n' => $order->number()])">
    <p class="mb-2 text-sm"><a href="{{ route('panel.laundry_orders.show', $order) }}" class="btn-link !px-0">← {{ __('laundry_orders.one', ['n' => $order->number()]) }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('laundry_orders.edit_title', ['n' => $order->number()]) }}</h1>
    <p class="mb-4 text-gray-700">{{ $order->name() }}</p>
    @if ($look)@include('laundry_orders::partials.look')@endif

    <form method="POST" action="{{ route('panel.laundry_orders.update', $order) }}" class="max-w-3xl" novalidate>
        @csrf @method('PUT')
        @if ($order->party_id === null)
            <section class="card mb-4"><div class="grid gap-3 sm:grid-cols-2"><x-form.text name="name" :label="__('laundry_orders.fields.name')" :value="$order->customer_name" maxlength="100" required /><x-form.mobile name="mobile" :label="__('laundry_orders.fields.mobile')" /></div>
                @if ($errors->has('same_person') || old('same_person'))<div class="mt-2">@error('same_person')<p class="error">{{ $message }}</p>@enderror<x-form.checkbox name="same_person" :label="__('laundry_orders.form.same_yes')" /></div>@endif
                <p class="help">{{ __('laundry_orders.customer.known') }}</p></section>
        @endif
        <fieldset class="card mb-4"><legend class="float-left mb-1 w-full font-semibold">{{ __('laundry_orders.form.clothes') }}</legend>
            <p class="help clear-both">{{ __('laundry_orders.form.edit_help') }}</p>
            @error('lines')<p class="error">{{ $message }}</p>@enderror
            @foreach ($order->lines as $i => $line)
                <div class="mt-3 border-t border-gray-100 pt-3">
                    <input type="hidden" name="lines[{{ $i }}][line_id]" value="{{ $line->getKey() }}">
                    <p class="font-medium">{{ $line->label() }} · {{ Money::show($line->price_paisa) }}</p>
                    <div class="mt-1 flex flex-wrap items-end gap-2">
                        <x-form.number :name="'lines['.$i.'][qty]'" :label="__('laundry_orders.form.qty')" :value="$trim($line->qty)" />
                        @if ($line->unit === 'kg')<x-form.number :name="'lines['.$i.'][pieces]'" :decimals="0" :label="__('laundry_orders.form.pieces')" :value="$line->pieces" />@endif
                        @if ($ownPrice)<x-form.number :name="'lines['.$i.'][price]'" :label="__('laundry_orders.form.price')" />@endif
                        <x-form.text :name="'lines['.$i.'][note]'" :label="__('laundry_orders.form.note')" :value="$line->note" maxlength="200" />
                    </div>
                    <p class="help">{{ __('laundry_orders.form.gone') }}</p>
                </div>
            @endforeach
            @if ($groups !== [])@include('laundry_orders::partials.rows', ['from' => $order->lines->count(), 'editing' => true])@endif
        </fieldset>
        @include('laundry_orders::partials.when')
        <div class="flex flex-wrap gap-2">
            <button type="submit" name="look" value="1" class="btn-secondary flex-1 !py-3 sm:flex-none">{{ __('laundry_orders.form.look') }}</button>
            <button type="submit" class="btn-primary flex-1 !py-3 sm:flex-none">{{ __('laundry_orders.form.save_change') }}</button>
        </div>
    </form>
</x-layouts.panel>
