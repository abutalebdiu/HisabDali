{{-- M69.04 "On the room", second step: goods with a number, services with a price. Without what the guest owes: the kitchen uses it. Needs $room, $stay, $goods (with a box each), $more (to choose from), $rows, $services, $key, $from. Added by hand (batch 41). --}}
@php use App\Modules\HotelBills\Support\StayItems; use App\Modules\HotelStays\Models\HotelStay; use App\Support\Display; $kinds = collect(StayItems::SERVICES)->mapWithKeys(fn ($k) => [$k => __('hotel_bills.services.'.$k)]); $n = $goods->count(); @endphp
<x-layouts.panel :title="__('hotel_bills.room.title')">
    <a href="{{ $from ? route('panel.hotel_stays.show', $stay) : route('panel.hotel_bills.room') }}" class="btn-link !px-0">← {{ $from ? __('hotel_bills.paper.back_link') : __('hotel_bills.room.other_room') }}</a>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('hotel_bills.room_n', ['n' => $room->label()]) }} · {{ $stay->guest() }}</h1><p class="help mb-3 max-w-2xl">{{ __('hotel_bills.room.help') }}</p>
    <form method="POST" action="{{ route('panel.hotel_bills.charge', $stay) }}" class="max-w-2xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="room_id" value="{{ $room->getKey() }}">@if ($from)<input type="hidden" name="from" value="{{ $from }}">@endif
        <section class="card"><h2 class="font-semibold">{{ __('hotel_bills.room.goods') }}</h2>
            @if ($goods->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('hotel_bills.room.no_goods') }}</p>
            @else
                @if ($n > 12)<label for="find" class="sr-only">{{ __('hotel_bills.room.find') }}</label><input type="search" id="find" class="input mt-2" placeholder="{{ __('hotel_bills.room.find') }}" autocomplete="off" hidden>@endif
                <ul class="mt-2 divide-y divide-gray-100" id="goods">@foreach ($goods as $i => $item)
                    <li class="grid grid-cols-[1fr_5rem] items-center gap-3 py-2" data-name="{{ mb_strtolower($item->name.' '.$item->name_en) }}"><input type="hidden" name="goods[{{ $i }}][item_id]" value="{{ $item->getKey() }}">
                        <span class="min-w-0"><span class="block">{{ app()->getLocale() === 'en' && filled($item->name_en) ? $item->name_en : $item->name }}</span><span class="block text-sm text-gray-600">{{ $item->sell_price === null ? __('hotel_bills.room.no_price') : Display::money($item->sell_price) }}</span></span>
                        <x-form.number :name="'goods['.$i.'][qty]'" aria-label="{{ __('hotel_bills.fields.qty') }}: {{ $item->name }}" />
                        @if ($item->sell_price === null)<div class="col-span-2"><x-form.number :name="'goods['.$i.'][rate]'" :label="__('hotel_bills.fields.rate')" /></div>@else @error('goods.'.$i.'.rate')<p class="error col-span-2">{{ $message }}</p>@enderror @endif</li>@endforeach</ul>
            @endif
            @if ($more->isNotEmpty())<h3 class="mt-3 text-sm font-medium">{{ __('hotel_bills.room.others') }}</h3>@for ($j = 0; $j < $rows; $j++)@php $k = $n + $j; @endphp
                <div class="mt-2 grid grid-cols-[1fr_5rem_6rem] gap-2"><x-form.select :name="'goods['.$k.'][item_id]'" :label="$j === 0 ? __('hotel_bills.fields.good') : null" :options="$more->mapWithKeys(fn ($i) => [(string) $i->getKey() => $i->name])" aria-label="{{ __('hotel_bills.fields.good') }}" /><x-form.number :name="'goods['.$k.'][qty]'" :label="$j === 0 ? __('hotel_bills.fields.qty') : null" aria-label="{{ __('hotel_bills.fields.qty') }}" /><x-form.number :name="'goods['.$k.'][rate]'" :label="$j === 0 ? __('hotel_bills.fields.rate') : null" aria-label="{{ __('hotel_bills.fields.rate') }}" /></div>@endfor @endif
        </section>
        <section class="card"><h2 class="font-semibold">{{ __('hotel_bills.room.services') }}</h2>@for ($i = 0; $i < $services; $i++)
            <div class="mt-2 grid grid-cols-2 gap-2 border-b border-gray-100 pb-3 sm:grid-cols-[1fr_1fr_5rem_7rem]"><x-form.select :name="'services['.$i.'][kind]'" id="service_{{ $i }}_kind" :label="$i === 0 ? __('hotel_bills.fields.service') : null" :options="$kinds" aria-label="{{ __('hotel_bills.fields.service') }}" /><x-form.text :name="'services['.$i.'][name]'" :label="$i === 0 ? __('hotel_bills.fields.service_name') : null" maxlength="150" aria-label="{{ __('hotel_bills.fields.service_name') }}" />
                <x-form.number :name="'services['.$i.'][qty]'" :label="$i === 0 ? __('hotel_bills.fields.qty') : null" :value="1" aria-label="{{ __('hotel_bills.fields.qty') }}" /><x-form.number :name="'services['.$i.'][rate]'" :label="$i === 0 ? __('hotel_bills.fields.rate') : null" aria-label="{{ __('hotel_bills.fields.rate') }}" /></div>@endfor</section>
        <div class="max-w-xs"><x-form.date name="day" :label="__('hotel_bills.fields.day')" :value="HotelStay::today()" :help="__('hotel_bills.room.day_help')" /></div>
        @error('override_reason')<x-form.text name="override_reason" :label="__('hotel_bills.fields.override_reason')" maxlength="200" />@enderror
        @error('form')<p class="error">{{ $message }}</p>@enderror
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('hotel_bills.room.save') }}</button></form>
    <script>
        (() => { const box = document.getElementById('find'); if (! box) return; box.hidden = false; const rows = [...document.querySelectorAll('#goods li')];
            box.addEventListener('input', () => { const w = box.value.trim().toLowerCase(); rows.forEach(r => { const typed = r.querySelector('input[inputmode]').value !== ''; r.style.display = w === '' || typed || r.dataset.name.includes(w) ? '' : 'none'; }); }); })();
    </script>
</x-layouts.panel>
