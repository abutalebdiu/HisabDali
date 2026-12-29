{{-- M67.02 "আজ কী বানালেন": a quantity for each good, all on one page. Needs $day, $today, $goods, $recipes (item ids), $yesterday, $soFar (thousandths by item), $batches, $makers, $formKey, $mayWrite. Added by hand (batch 40). --}}
@php use App\Modules\Stock\Support\Num; use App\Support\Display; $q = fn (int $milli) => Display::quantity(Num::format($milli, 3)); @endphp
<x-layouts.panel :title="__('bake_batches.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $day === $today ? __('bake_batches.title') : __('bake_batches.title_day').': '.Display::date(\Carbon\CarbonImmutable::parse($day)) }}</h1>
    @include('bake_goods::partials.nav', ['at' => 'batches'])
    @include('bake_orders::partials.today')

    @if ($goods->isEmpty())<p class="card max-w-xl text-gray-600">{{ __('bake_batches.no_goods') }} <a class="btn-link !px-0" href="{{ route('panel.bake_goods.index') }}">{{ __('bake_batches.add_goods') }}</a></p>
    @elseif ($mayWrite)
        @error('rows')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
        <form method="POST" action="{{ route('panel.bake_batches.store') }}" class="max-w-3xl space-y-4" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ $formKey }}"><input type="hidden" name="day" value="{{ $day }}">
            @error('day')<p class="error">{{ $message }}</p>@enderror
            <p class="text-sm text-gray-600">{{ __('bake_batches.intro') }}</p>
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($goods as $good)
                    @php $id = (string) $good->item_id; @endphp
                    <li class="flex items-start justify-between gap-3 px-4 py-3">
                        <label for="qty_{{ $id }}" class="min-w-0"><span class="font-medium">{{ $good->item->name }}</span>
                            <span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([isset($yesterday[$id]) ? __('bake_batches.yesterday', ['qty' => $q($yesterday[$id])]) : null, isset($soFar[$id]) ? __('bake_batches.so_far', ['qty' => $q($soFar[$id])]) : null])) }}</span>
                            @if (! in_array($id, $recipes, true))<span class="block text-xs text-gray-500">{{ __('bake_batches.no_recipe') }}</span>@endif</label>
                        <span class="flex w-36 shrink-0 items-center gap-2"><span class="w-24"><x-form.number :name="'rows['.$id.'][qty]'" :id="'qty_'.$id" :decimals="3" class="text-right text-lg" /></span><span class="text-sm text-gray-600">{{ $good->item->unitSymbol() }}</span></span>
                    </li>
                @endforeach
            </ul>
            @if ($makers !== [])<div class="max-w-xs"><x-form.select name="maker_party_id" :label="__('bake_batches.fields.maker_party_id')" :options="$makers" :value="count($makers) === 1 ? array_key_first($makers) : null" /></div>@endif
            <x-form.text name="note" :label="__('bake_batches.fields.note')" maxlength="200" />
            <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('bake_batches.save') }}</button><button type="submit" name="look" value="1" class="btn-secondary">{{ __('bake_batches.look') }}</button></div>
            <p class="help !mt-1">{{ __('bake_batches.look_help') }}</p>
        </form>
    @endif

    <section class="mt-6 max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('bake_batches.done_list') }}</h2>
        @include('bake_batches::partials.rows', ['batches' => $batches, 'money' => false, 'none' => __('bake_batches.none'), 'days' => false])
        <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
            <a class="btn-link !px-0 text-sm" href="{{ route('panel.bake_batches.list') }}">{{ __('bake_batches.list') }}</a>
            <form method="GET" action="{{ route('panel.bake_batches.index') }}" class="flex items-end gap-2"><x-form.date name="day" id="other_day" :label="__('bake_batches.other_day')" :value="$day" :max="$today" /><button type="submit" class="btn-secondary">{{ __('bake_batches.show_day') }}</button></form>
        </div>
        @if (Route::has('panel.baker_wages.index'))@allowed('commerce.bakery.wage.view')<p class="mt-3 text-sm"><a class="btn-link !px-0" href="{{ route('panel.baker_wages.index') }}">{{ __('bake_batches.wages') }}</a></p>@endallowed @endif
    </section>
</x-layouts.panel>
