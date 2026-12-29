{{-- M67.05 Who made one batch, alone or with others (/panel/baker_wages/batches/{batch}). Needs $batch, $shares (party id => share), $paid, $names, $hrOn, $rows. Added by hand (batch 40). --}}
@php use App\Support\Display; $ids = array_keys($shares); @endphp
<x-layouts.panel :title="__('baker_wages.batch.title')">
    <a href="{{ route('panel.baker_wages.index') }}" class="btn-link !px-0">← {{ __('baker_wages.title') }}</a>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('baker_wages.batch.title') }}</h1>
    <p class="mb-3 text-gray-700">{{ $batch->item?->name }} · {{ Display::quantity($batch->qty) }} {{ $batch->item?->unitSymbol() }} · {{ Display::date($batch->day) }}</p>
    @foreach (['form', 'people', 'people.*.id', 'people.*.share'] as $f)@error($f)<p class="alert-error max-w-xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @includeWhen(! $hrOn, 'baker_wages::partials.hr_needed')
    @if (! $batch->isDone())<p class="card max-w-xl text-sm">{{ __('baker_wages.errors.batch_gone') }}</p>
    @elseif ($paid)<p class="card max-w-xl text-sm">{{ __('baker_wages.batch.paid') }}</p>@endif
    @if ($paid || ! $batch->isDone() || ! $hrOn)
        @if ($shares !== [])<ul class="card mt-3 max-w-xl divide-y divide-gray-100 text-sm">@foreach ($shares as $id => $share)<li class="flex justify-between gap-3 py-2"><span>{{ $names[$id] ?? '' }}</span>@if (count($shares) > 1)<span>{{ __('baker_wages.share_of', ['share' => Display::number($share), 'shares' => Display::number(array_sum($shares))]) }}</span>@endif</li>@endforeach</ul>@endif
    @else
        <form method="POST" action="{{ route('panel.baker_wages.divide', $batch) }}" class="card max-w-xl space-y-3" novalidate>@csrf
            <p class="text-sm text-gray-600">{{ __('baker_wages.batch.help') }}</p>
            @for ($i = 0; $i < $rows; $i++)
                <div class="grid grid-cols-[1fr_6rem] gap-2"><x-form.select :name="'people['.$i.'][id]'" :label="__('baker_wages.fields.party_id')" :options="$names" :value="$ids[$i] ?? null" /><x-form.number :name="'people['.$i.'][share]'" :label="__('baker_wages.fields.share')" :value="$shares[$ids[$i] ?? ''] ?? null" /></div>
            @endfor
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
