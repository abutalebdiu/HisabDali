{{-- M19.04 One district of a courier with its upazilas. Needs $courier, $district, $rows (by upazila, '' = the district). Added by hand (batch 17). --}}
@php
    use App\Support\Access\Access; use App\Support\Site\Locations; use App\Support\Site\SampleCatalog; use App\Support\Site\Upazilas;
    $may = Access::allows('admin.courier.update');
    $name = SampleCatalog::t(Locations::district($district));
    $places = ['_' => ['', __('couriers.areas.district')]];
    foreach (Upazilas::names($district) as $i => $upazila) { $places[$i] = [$upazila, Upazilas::label($district, $upazila)]; }
@endphp
<x-layouts.admin :title="$courier->label().' · '.$name">
    <a href="{{ route('admin.couriers.show', $courier) }}#areas" class="text-sm text-indigo-700 hover:underline">← {{ $courier->label() }}</a>
    <h1 class="mt-2 text-xl font-semibold">{{ $name }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('couriers.areas.intro_'.$courier->covers) }} {{ __('couriers.areas.help') }}</p>
    <form method="POST" action="{{ route('admin.couriers.areas.save', [$courier, $district]) }}">
        @csrf
        @method('PUT')
        @if ($errors->any())<p class="error mb-3" role="alert">{{ $errors->first() }}</p>@endif
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('couriers.areas.place') }}</th><th>{{ __('couriers.areas.served') }}</th>@foreach (['their_city', 'their_zone', 'their_area'] as $c)<th>{{ __('couriers.areas.'.$c) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($places as $key => [$upazila, $label])
                        @php $row = $rows->get($upazila); $served = old("areas.$key.served", $row === null ? '' : ($row->served ? 'yes' : 'no')); @endphp
                        <tr>
                            <td @class(['font-medium' => $key === '_'])>{{ $label }}</td>
                            <td><select name="areas[{{ $key }}][served]" class="input" aria-label="{{ $label }}: {{ __('couriers.areas.served') }}" @disabled(! $may)>
                                @foreach (['' => 'usual', 'yes' => 'yes', 'no' => 'no'] as $value => $word)<option value="{{ $value }}" @selected($served === $value)>{{ __('couriers.areas.'.$word) }}</option>@endforeach
                            </select></td>
                            @foreach (['their_city', 'their_zone', 'their_area'] as $c)
                                <td><input type="text" name="areas[{{ $key }}][{{ $c }}]" value="{{ old("areas.$key.$c", $row?->{$c}) }}" maxlength="40" class="input w-28 font-mono" aria-label="{{ $label }}: {{ __('couriers.areas.'.$c) }}" @disabled(! $may)></td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($may)<button type="submit" class="btn-primary mt-4">{{ __('ui.save') }}</button>@endif
    </form>
</x-layouts.admin>
