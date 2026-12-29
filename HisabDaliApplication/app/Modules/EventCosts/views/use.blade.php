{{-- M68.04 Own goods out of the stock for an event (/panel/event_costs/use?event=). Needs $events, $chosen, $goods (Uses::goods), $n, $today, $key. Added by hand (batch 40). --}}
@php $id = $chosen?->getKey(); @endphp
<x-layouts.panel :title="__('event_costs.use.title')">
    <p class="mb-2 text-sm"><a href="{{ $id ? route('panel.event_costs.event', $id) : route('panel.event_costs.index') }}" class="btn-link !px-0">← {{ $chosen?->title ?? __('event_costs.title') }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('event_costs.use.title') }}</h1><p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('event_costs.use.help') }}</p>
    @if ($events === [])<p class="card max-w-2xl text-gray-600">{{ __('event_costs.no_events') }}</p>
    @elseif ($goods['items'] === [])<p class="card max-w-2xl text-gray-600">{{ __('event_costs.use.none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.event_costs.use.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
            @foreach (['form', 'rows', 'goods'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            <x-form.select name="event" :label="__('event_costs.fields.event')" :options="$events" :value="$id" required />
            <div class="space-y-2">@for ($i = 0; $i < $n; $i++)
                <div class="grid grid-cols-[1fr_5.5rem_7rem] gap-2">
                    <x-form.select :name="'goods['.$i.'][item_id]'" :options="$goods['items']" :aria-label="__('event_costs.fields.item_id')" /><x-form.number :name="'goods['.$i.'][qty]'" :aria-label="__('event_costs.fields.row_qty')" :placeholder="__('event_costs.fields.row_qty')" /><x-form.select :name="'goods['.$i.'][unit_id]'" :options="$goods['units']" :aria-label="__('event_costs.fields.unit_id')" />
                    @foreach (['item_id', 'qty', 'unit_id'] as $f)@error("rows.$i.$f")<p class="error col-span-3">{{ $message }}</p>@enderror @endforeach</div>
            @endfor</div>
            <p class="help">{{ __('event_costs.use.unit_help') }}</p>
            <x-form.date name="day" :label="__('event_costs.fields.day')" :value="$today" required /><x-form.text name="note" :label="__('event_costs.fields.note')" maxlength="200" />
            <button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto">{{ __('event_costs.use.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
