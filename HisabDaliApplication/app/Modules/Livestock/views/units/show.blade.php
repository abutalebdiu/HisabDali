{{-- M30.02 One animal, group or pond: the numbers now, what can be written, dates, weight, batches, last records. Needs $unit, $heads, $batches, $batchHeads, $figures, $waiting, $next, $weights, $records, $costs, $kinds, $mayRemove. Added by hand (batch 25). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Support\StockPick; use App\Modules\Livestock\Support\UnitFigures; use App\Modules\Livestock\Support\Units; use App\Support\Access\Access; use App\Support\Display;
    $asset = $unit->asset; $key = Units::key($unit); $f = $figures[$key] ?? null; $here = $asset->isActive();
    $cells = [];
    if (! $unit->isAnimal()) $cells[] = [__($unit->isPond() ? 'livestock.now.alive_fish' : 'livestock.now.alive'), __('livestock.now.heads', ['n' => Display::number($heads->alive)])];
    if ($age = UnitFigures::ageOf($unit)) $cells[] = [__('livestock.now.age'), $age];
    if ($f && $f['weight'] !== null) $cells[] = [__('livestock.now.weight'), __('livestock.now.kg', ['n' => Display::quantity($f['weight'])])];
    if ($f && $f['milk'] > 0) $cells[] = [__('livestock.now.milk_week'), __('livestock.now.litre', ['n' => Display::quantity($f['milk'])])];
    foreach ($f['feed'] ?? [] as $u => $q) $cells[] = [__('livestock.now.feed_month'), StockPick::amount($q, $u)];
    if ($costs !== null) $cells[] = [__('livestock.now.cost'), Money::signed((int) array_sum($costs))];
@endphp
<x-layouts.panel :title="$asset->name">
    <a href="{{ route('panel.livestock.index') }}" class="btn-link !px-0">← {{ __('livestock.title') }}</a>
    <div class="mb-3 mt-1 flex items-start gap-3">
        @if ($unit->photo_path)<img src="{{ route('panel.livestock.photo', $unit) }}" alt="{{ __('livestock.photo_alt', ['name' => $asset->name]) }}" class="h-20 w-20 shrink-0 rounded-xl object-cover">@endif
        <div class="min-w-0 flex-1">
            <h1 class="text-xl font-semibold sm:text-2xl">{{ $asset->name }}</h1>
            <p class="text-sm text-gray-600">{{ implode(' · ', array_filter([$unit->isPond() ? __('livestock.forms.pond') : $unit->kindName(), $asset->code, $unit->tag, $unit->sex ? __('livestock.sexes.'.$unit->sex) : null, $unit->breed, $unit->colour, $unit->isPond() && $asset->typeAttribute('water_area') ? __('livestock.now.area', ['n' => Display::quantity($asset->typeAttribute('water_area'))]) : null, $unit->isPond() && $asset->typeAttribute('avg_depth_ft') ? __('livestock.now.depth', ['n' => Display::quantity($asset->typeAttribute('avg_depth_ft'))]) : null, $asset->ownership === 'lease' ? ($unit->lease_to ? __('livestock.now.lease', ['day' => Display::date($unit->lease_to)]) : __('livestock.now.lease_open')) : null, $asset->ownerParty?->name])) }}</p>
            <p class="text-sm text-gray-600">{{ __('livestock.gots.'.$unit->got) }} · {{ __('livestock.since', ['day' => Display::date($unit->got_on)]) }}@if ($unit->mother) · <a href="{{ route('panel.livestock.show', $unit->mother) }}" class="underline">{{ __('livestock.mother', ['name' => $unit->mother->asset->name]) }}</a>@endif</p>
        </div>
        @if ($here)@allowed('agri.livestock.unit.manage')<a href="{{ route('panel.livestock.edit', $unit) }}" class="btn-secondary shrink-0">{{ __('ui.edit') }}</a>@endallowed @endif
    </div>
    @if (! $here)<p class="card mb-4 text-sm text-gray-700" role="status">{{ __('livestock.now.gone', ['why' => (string) $asset->status_reason]) }}@if ($asset->status_on) · {{ Display::date($asset->status_on) }}@endif</p>@endif
    @include('livestock::partials.waiting')
    @include('livestock::partials.numbers')
    @if ($unit->isAnimal())
        @include('livestock::partials.write', ['of' => $key])
        @if ($here && Route::has('panel.livestock_books.trades.create'))@allowed('agri.livestock.money.create')<p class="mb-4"><a href="{{ route('panel.livestock_books.trades.create', ['kind' => 'sale', 'of' => $key]) }}" class="btn-secondary">{{ __('livestock.whys.sold') }}</a></p>@endallowed @endif
        @include('livestock::partials.next', ['of' => $key])
        @include('livestock::partials.line', ['weights' => $weights[''] ?? []])
    @else
        <section class="card mb-4" aria-labelledby="batches">
            <div class="flex flex-wrap items-center justify-between gap-2"><h2 id="batches" class="font-semibold">{{ __($unit->isPond() ? 'livestock.cycles' : 'livestock.batches') }}</h2>
                @if ($here && ! ($unit->isPond() && $batches->contains->isRunning()))@allowed('agri.livestock.unit.manage')<a href="{{ route('panel.livestock.batches.create', $unit) }}" class="btn-secondary !py-1">+ {{ __($unit->isPond() ? 'livestock.cycle_new' : 'livestock.batch_new') }}</a>@endallowed @endif</div>
            @if ($batches->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __($unit->isPond() ? 'livestock.now.no_cycle' : 'livestock.now.no_batch') }}</p>
            @else
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($batches as $b)
                        <li><a href="{{ route('panel.livestock.batches.show', $b) }}" class="flex items-center justify-between gap-3 py-2 hover:underline"><span class="min-w-0"><span class="font-medium">{{ $b->operation->title }}</span><span class="block text-xs text-gray-600">{{ $b->operation->code }} · {{ $b->isRunning() ? Display::date($b->operation->starts_on) : __('livestock.batch_done', ['day' => Display::date($b->operation->ends_on)]) }}</span></span><span class="shrink-0 text-right">@if ($b->isRunning()){{ __($unit->isPond() ? 'livestock.now.about' : 'livestock.now.heads', ['n' => Display::number(($batchHeads[(string) $b->getKey()] ?? null)?->alive ?? 0)]) }}@endif @if ($costs !== null)<span class="block text-xs text-gray-600">{{ __('livestock.now.cost') }} {{ Money::signed($costs['b-'.$b->getKey()] ?? 0) }}</span>@endif</span></a></li>
                    @endforeach
                </ul>
            @endif
        </section>
        @include('livestock::partials.write', ['of' => $key])
    @endif
    @if ($unit->isAnimal() && $unit->sex !== 'male' && ($unit->children->isNotEmpty() || ($here && $records->contains(fn ($r) => $r->kind === 'birth' && ! $r->isCancelled()))))
        <section class="card mb-4" aria-labelledby="children"><h2 id="children" class="font-semibold">{{ __('livestock.children') }}</h2>
            <ul class="text-sm">@foreach ($unit->children as $child)<li class="py-1"><a href="{{ route('panel.livestock.show', $child) }}" class="hover:underline">{{ $child->label() }}</a>@if ($child->born_on) <span class="text-xs text-gray-600">{{ Display::date($child->born_on) }}</span>@endif</li>@endforeach</ul>
            @allowed('agri.livestock.unit.manage')<a href="{{ route('panel.livestock.create', ['form' => 'animal', 'mother' => $unit->getKey()]) }}" class="btn-secondary mt-2">+ {{ __('livestock.add_child') }}</a>@endallowed
        </section>
    @endif
    <section class="card mb-4" aria-labelledby="last"><h2 id="last" class="font-semibold">{{ __('livestock.last') }}</h2>
        @if ($records->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('livestock.last_none') }}</p>@else @include('livestock::partials.records')<a href="{{ route('panel.livestock.records.index', ['of' => $key]) }}" class="btn-link !px-0">{{ __('livestock.all_records') }}</a>@endif
    </section>
    @if ($asset->notes)<p class="card mb-4 whitespace-pre-line text-sm text-gray-700">{{ $asset->notes }}</p>@endif
    @if ($mayRemove)
        @allowed('agri.livestock.unit.manage')
            <details class="card max-w-2xl" @error('reason') open @enderror><summary class="cursor-pointer font-medium text-red-700">{{ __('livestock.remove') }}</summary>
                <form method="POST" action="{{ route('panel.livestock.remove', $unit) }}" class="mt-3 space-y-3" novalidate>@csrf
                    <x-form.textarea name="reason" :label="__('livestock.fields.reason')" required minlength="10" maxlength="200" :help="__('livestock.help.remove')" />
                    <button type="submit" class="btn-danger">{{ __('livestock.remove') }}</button>
                </form>
            </details>
        @endallowed
    @endif
</x-layouts.panel>
