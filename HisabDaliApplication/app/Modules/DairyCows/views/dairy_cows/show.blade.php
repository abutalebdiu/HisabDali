{{-- M58.01 One cow: how she is now, the pages of the others about her (milk, breeding, vaccines, costs), calves, pictures, leaving. Added by hand (batch 35). --}}
@php
    use App\Modules\DairyCows\Controllers\DairyCowLeaveController; use App\Modules\DairyCows\Support\CowList; use App\Modules\Livestock\Support\UnitFigures; use App\Modules\Livestock\Support\Units; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $asset = $cow->asset; $d = $cow->dairy; $here = $asset->isActive(); $litre = fn (?float $v) => $v === null ? '–' : __('dairy_cows.card.litre', ['n' => Display::quantity($v)]); $female = $cow->sex !== 'male'; $gives = in_array($group, ['milking', 'dry'], true);
    $cells = [[__('dairy_cows.show.group'), __('dairy_cows.groups.'.$group)]];
    if ($age = UnitFigures::ageOf($cow)) $cells[] = [__('dairy_cows.show.age'), $age];
    if ($group === 'milking' || $milkToday !== null) { $cells[] = [__('dairy_cows.show.milk_today'), $litre($milkToday)]; $cells[] = [__('dairy_cows.show.milk_yesterday'), $litre($milkYesterday)]; }
    if ($inMilk !== null) $cells[] = [__('dairy_cows.show.days_in_milk'), __('dairy_cows.show.day', ['n' => Display::number($inMilk)])];
    if ($female && ($calvings > 0 || $gives)) $cells[] = [__('dairy_cows.show.calvings'), __('dairy_cows.show.times', ['n' => Display::number($calvings)])];
    $left = $here ? null : DairyCowLeaveController::left($cow);
@endphp
<x-layouts.panel :title="$asset->name">
    <a href="{{ route('panel.dairy_cows.index', $here ? [] : ['show' => 'gone']) }}" class="btn-link !px-0">← {{ __('dairy_cows.title') }}</a>
    @if (session('warning'))<p class="card mb-3 max-w-3xl border-amber-300 text-sm text-amber-900" role="status">{{ session('warning') }}</p>@endif
    <div class="mb-3 mt-1 flex items-start gap-3">
        @if ($cow->photo_path)<img src="{{ route('panel.livestock.photo', $cow) }}" alt="{{ __('dairy_cows.photos.alt', ['name' => $asset->name]) }}" class="h-24 w-24 shrink-0 rounded-xl object-cover">@endif
        <div class="min-w-0 flex-1">
            <h1 class="text-xl font-semibold sm:text-2xl">{{ $asset->name }}</h1>
            <p class="text-sm text-gray-600">{{ implode(' · ', array_filter([$cow->tag && $cow->tag !== $asset->name ? $cow->tag : null, $asset->code, $cow->sex ? __('dairy_cows.sexes.'.$cow->sex) : null, $cow->breed, $cow->colour])) }}</p>
            <p class="text-sm text-gray-600">{{ __('dairy_cows.gots.'.$cow->got) }} · {{ Display::date($cow->got_on) }}@if ($cow->mother) · {{ __('dairy_cows.show.mother') }}: <a class="underline" href="{{ route('panel.dairy_cows.show', $cow->mother) }}">{{ $cow->mother->asset->name }}</a>@endif @if ($d?->father) · {{ __('dairy_cows.show.father') }}: {{ $d->father }}@endif @if ($d?->birth_kg) · {{ __('dairy_cows.show.birth_kg') }}: {{ __('livestock.now.kg', ['n' => Display::quantity($d->birth_kg)]) }}@endif</p>
        </div>
        @if ($here)@allowed('agri.livestock.unit.manage')<a href="{{ route('panel.dairy_cows.edit', $cow) }}" class="btn-secondary shrink-0">{{ __('ui.edit') }}</a>@endallowed @endif
    </div>
    @if (! $here)<p class="card mb-4 text-sm text-gray-700" role="status">{{ CowList::left([(string) $cow->getKey()])[(string) $cow->getKey()] ?? $asset->status_reason }}@if ($asset->status_on) · {{ Display::date($asset->status_on) }}@endif</p>@endif
    @include('livestock::partials.waiting')
    <dl class="mb-4 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">@foreach ($cells as [$word, $value])<div class="card !p-3"><dt class="text-xs text-gray-600">{{ $word }}</dt><dd class="font-semibold">{{ $value }}</dd></div>@endforeach</dl>
    @if ($group === 'dry' && $d?->dry_since)<p class="mb-3 text-sm text-gray-600">{{ __('dairy_cows.card.dry_since', ['day' => Display::date($d->dry_since)]) }}</p>@endif

    @if ($here)
        <div class="mb-4 flex flex-wrap gap-2">
            @if ($group === 'milking' && Access::allows('agri.livestock.record.create'))<a class="btn-primary" href="{{ route('panel.dairy_milk.index') }}">{{ __('dairy_cows.show.write_milk') }}</a>@endif
            @if ($female && ! in_array($group, ['calf', 'other'], true))@allowed('agri.livestock.unit.manage')<a class="btn-secondary" href="{{ route('panel.dairy_cows.calf', ['mother' => $cow->getKey()]) }}">+ {{ __('dairy_cows.new_calf') }}</a>@endallowed @endif
            <a class="btn-secondary" href="{{ route('panel.dairy_cows.card', $cow) }}">{{ __('dairy_cows.show.paper') }}</a>
        </div>
        @if ($priceLater)<p class="card mb-4 max-w-3xl text-sm">{{ __('dairy_cows.show.price_later') }} <a class="underline" href="{{ route('panel.livestock_books.trades.create', ['kind' => 'buy', 'of' => Units::key($cow)]) }}">{{ __('dairy_cows.show.price_write') }}</a></p>@endif
    @endif

    @includeIf('dairy_milk::partials.cow', ['cow' => $cow])
    @if ($female)@includeIf('dairy_breeding::partials.cow', ['cow' => $cow])@endif
    @includeIf('care_plans::partials.of', ['of' => $cow])
    @includeIf('dairy_costs::partials.cow', ['cow' => $cow])

    @if ($here && $female && $group !== 'calf')
        @allowed('agri.livestock.unit.manage')
            <details class="card mb-4 max-w-2xl" @error('since') open @enderror><summary class="cursor-pointer font-semibold">{{ __('dairy_cows.show.milk_state') }}</summary>
                <form method="POST" action="{{ route('panel.dairy_cows.milk', $cow) }}" class="mt-3 flex flex-wrap items-end gap-3" novalidate>@csrf
                    <div class="w-48"><x-form.date name="since" :label="__('dairy_milk.day')" :value="$today" :max="$today" /></div>
                    @if ($group !== 'milking')<button class="btn-primary" name="to" value="milking">{{ __('dairy_cows.show.to_milk') }}</button>@else<button class="btn-primary" name="to" value="dry">{{ __('dairy_cows.show.to_dry') }}</button>@endif
                </form>
            </details>
        @endallowed
    @endif
    @if ($cow->children->isNotEmpty())
        <section class="card mb-4" aria-labelledby="calves"><h2 id="calves" class="font-semibold">{{ __('dairy_cows.show.calves') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($cow->children as $calf)<li class="flex justify-between gap-3 py-2"><a class="underline" href="{{ route('panel.dairy_cows.show', $calf) }}">{{ $calf->asset->name }}</a><span class="text-gray-600">{{ $calf->sex ? __('dairy_cows.sexes.'.$calf->sex) : '' }}@if ($calf->born_on) · {{ Display::date($calf->born_on) }}@endif</span></li>@endforeach</ul>
        </section>
    @endif

    <section id="photos" class="card mb-4" aria-labelledby="photo-title"><h2 id="photo-title" class="font-semibold">{{ __('dairy_cows.parts.photos') }}</h2>
        @if ($photos->isNotEmpty() || $cow->photo_path)
            <ul class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                @if ($cow->photo_path)<li><img src="{{ route('panel.livestock.photo', $cow) }}" alt="{{ __('dairy_cows.photos.alt', ['name' => $asset->name]) }}" loading="lazy" class="aspect-square w-full rounded-lg object-cover"><p class="text-xs text-gray-600">{{ __('dairy_cows.photos.cover') }}</p>
                    @allowed('agri.livestock.unit.manage')<form method="POST" action="{{ route('panel.dairy_cows.photos.remove', $cow) }}">@csrf<button class="btn-link !px-0 text-xs text-red-700">{{ __('dairy_cows.photos.remove') }}</button></form>@endallowed</li>@endif
                @foreach ($photos as $p)<li><img src="{{ route('panel.dairy_cows.photos.show', [$cow, $p]) }}" alt="{{ __('dairy_cows.photos.alt', ['name' => $asset->name]) }}" loading="lazy" class="aspect-square w-full rounded-lg object-cover">
                    @allowed('agri.livestock.unit.manage')<form method="POST" action="{{ route('panel.dairy_cows.photos.first', [$cow, $p]) }}">@csrf<button class="btn-link !px-0 text-xs">{{ __('dairy_cows.photos.first') }}</button></form><form method="POST" action="{{ route('panel.dairy_cows.photos.remove', $cow) }}">@csrf<input type="hidden" name="photo" value="{{ $p->getKey() }}"><button class="btn-link !px-0 text-xs text-red-700">{{ __('dairy_cows.photos.remove') }}</button></form>@endallowed</li>@endforeach
            </ul>
        @endif
        @php $most = Display::number((int) \App\Modules\DairyCows\Support\DairySettings::get('photos')); @endphp
        @allowed('agri.livestock.unit.manage')
            @if ($room > 0)<form method="POST" action="{{ route('panel.dairy_cows.photos.store', $cow) }}" enctype="multipart/form-data" class="mt-3 max-w-md space-y-2">@csrf
                <label class="label" for="photos-new">{{ __('dairy_cows.photos.add') }}</label><input id="photos-new" type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="input"><p class="help">{{ __('dairy_cows.help.photo', ['n' => $most]) }}</p>
                @foreach (['photos', 'photos.0', 'photo'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
                <button class="btn-secondary">{{ __('dairy_cows.photos.add') }}</button></form>
            @else<p class="help mt-2">{{ __('dairy_cows.photos.full', ['n' => $most]) }}</p>@endif
        @endallowed
    </section>

    @if ($records->isNotEmpty())<section class="card mb-4" aria-labelledby="last"><h2 id="last" class="font-semibold">{{ __('dairy_cows.show.records') }}</h2>
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($records as $r)<li @class(['flex justify-between gap-3 py-2', 'text-gray-500' => $r->isCancelled()])><a class="min-w-0 hover:underline" href="{{ route('panel.livestock.records.show', $r) }}"><span class="font-medium">{{ __('livestock.records.'.$r->kind) }}</span> @include('livestock::partials.what')@if ($r->isCancelled()) ({{ __('dairy_cows.show.cancelled') }})@endif</a><span class="shrink-0 text-gray-600">{{ Display::date($r->done_on) }}</span></li>@endforeach</ul>
        <a href="{{ route('panel.livestock.records.index', ['of' => Units::key($cow)]) }}" class="btn-link !px-0">{{ __('dairy_cows.show.all_records') }}</a></section>@endif
    @if ($asset->notes)<p class="card mb-4 whitespace-pre-line text-sm text-gray-700">{{ $asset->notes }}</p>@endif

    @if ($here)
        @if (DairyCowLeaveController::hows() !== [])<p class="mb-4"><a class="btn-secondary" href="{{ route('panel.dairy_cows.leave', $cow) }}">{{ __('dairy_cows.show.leave') }}</a></p>@endif
        @if ($mayRemove)@allowed('agri.livestock.unit.manage')
            <details class="card max-w-2xl" @error('reason') open @enderror><summary class="cursor-pointer font-medium text-red-700">{{ __('dairy_cows.show.remove') }}</summary>
                <form method="POST" action="{{ route('panel.dairy_cows.remove', $cow) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.textarea name="reason" :label="__('dairy_cows.fields.remove_reason')" required maxlength="200" :help="__('dairy_cows.help.remove')" /><button type="submit" class="btn-danger">{{ __('dairy_cows.show.remove') }}</button></form></details>
        @endallowed @endif
    @elseif ($left && Access::allows($left->kind === 'death' ? 'agri.livestock.record.cancel' : 'agri.livestock.money.reverse'))
        <details class="card max-w-2xl" @error('reason') open @enderror><summary class="cursor-pointer font-medium">{{ __('dairy_cows.leave.back_title') }}</summary>
            <form method="POST" action="{{ route('panel.dairy_cows.back', $cow) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.textarea name="reason" :label="__('dairy_cows.fields.reason')" required maxlength="200" :help="__('dairy_cows.help.back')" /><button type="submit" class="btn-primary">{{ __('dairy_cows.leave.back') }}</button></form></details>
    @endif
</x-layouts.panel>
