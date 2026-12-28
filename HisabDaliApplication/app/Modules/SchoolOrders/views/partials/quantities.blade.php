{{-- M66.03 How many of each line go out or are billed, class by class. Needs $classes, $have, $words (deliver or bill). Added by hand (batch 39). --}}
@php use App\Modules\CoreReports\Support\Fmt; use App\Modules\Stock\Support\Num; @endphp
@error('lines')<p class="error">{{ $message }}</p>@enderror
@foreach ($classes as $c)
    <section class="card space-y-3"><h2 class="font-semibold">{{ $c['name'] }}</h2>
        @foreach ($c['lines'] as $id => $l)<div class="grid grid-cols-3 items-start gap-3 border-t border-gray-100 pt-3"><label for="lines_{{ $id }}" class="col-span-2 text-sm"><span class="font-medium">{{ $l['name'] }}</span><span @class(['block text-xs', 'text-amber-800' => ($have[$l['item_id']] ?? 0) < $l['left'], 'text-gray-600' => ($have[$l['item_id']] ?? 0) >= $l['left']])>{{ __('school_orders.'.$words.'.left', ['n' => Fmt::qty($l['left'])]) }} · {{ __('school_orders.deliver.have', ['n' => Fmt::qty($have[$l['item_id']] ?? 0)]) }}</span></label><div><x-form.number :name="'lines['.$id.']'" :id="'lines_'.$id" :value="rtrim(rtrim(Num::format($l['left'], 3), '0'), '.')" :decimals="3" />@error('lines.'.$id.'.qty')<p class="error">{{ $message }}</p>@enderror @error('lines.'.$id.'.stock_location_id')<p class="error">{{ $message }}</p>@enderror</div></div>@endforeach
    </section>
@endforeach
