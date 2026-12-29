{{-- M67.04 The round of one day: every outlet with what it got, and the form of the one he stands at. Works without javascript. Needs $day, $before, $after, $outlets, $supplies, $of, $names, $at, $may, $form, $formKey, $sees, $mayManage, $any. Written by hand (batch 40). --}}
@php use App\Modules\BakeSupplies\Support\SupplySettings; use App\Modules\CoreReports\Support\Fmt; $mine = $at && old('outlet') === (string) $at->id; @endphp
<x-layouts.panel :title="__('bake_supplies.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('bake_supplies.title') }}</h1>
    @include('bake_supplies::partials.nav', ['at' => 'round'])
    @if ($outlets->isEmpty())
        <div class="card max-w-2xl text-gray-600"><p>{{ __($any ? 'bake_supplies.all_closed' : 'bake_supplies.none') }}</p>@if ($mayManage)<p class="mt-2"><a href="{{ route('panel.bake_outlets.create') }}" class="btn-primary">+ {{ __('bake_supplies.outlet.add') }}</a></p>@endif</div>
    @else
        <nav class="mb-4 flex items-center gap-2" aria-label="{{ __('bake_supplies.fields.day') }}"><a class="btn-secondary" href="{{ route('panel.bake_supplies.index', ['day' => $before]) }}" aria-label="{{ __('bake_supplies.day_before') }}">←</a><span class="min-w-28 text-center font-semibold">{{ Fmt::date($day) }}</span>@if ($after)<a class="btn-secondary" href="{{ route('panel.bake_supplies.index', ['day' => $after]) }}" aria-label="{{ __('bake_supplies.day_after') }}">→</a>@endif</nav>
        @if ($at)
            <form method="POST" action="{{ route('panel.bake_supplies.store') }}" class="mb-6 max-w-2xl" novalidate>@csrf
                <input type="hidden" name="form_key" value="{{ $mine && is_string(old('form_key')) ? old('form_key') : $formKey }}"><input type="hidden" name="outlet" value="{{ $at->id }}"><input type="hidden" name="day" value="{{ $day }}">
                <section class="card border-emerald-300"><h2 class="text-lg font-semibold">{{ $at->label() }}</h2>
                    <p class="mb-2 text-sm text-gray-600">{{ $form['last'] ? __('bake_supplies.last_on', ['day' => Fmt::date($form['last']->day->toDateString())]) : __('bake_supplies.first_time') }}@if ($at->note) · {{ $at->note }}@endif</p>
                    @include('bake_orders::partials.errors')
                    <div class="grid grid-cols-2 gap-3 text-center text-sm font-medium"><span>{{ __('bake_supplies.fields.give') }}</span><span>{{ __('bake_supplies.fields.back') }}</span></div>
                    @foreach ($form['rows'] as $id => $r) @php $unit = $r['item']->unitSymbol(); @endphp
                        <div class="border-t border-gray-100 py-3"><p><span class="font-medium">{{ $r['item']->name }}</span> <span class="text-xs text-gray-600">{{ $unit }} · {{ implode(' · ', array_filter([$r['given'] > 0 ? __('bake_supplies.last_given', ['n' => Fmt::qty($r['given'])]) : null, $r['back'] > 0 ? __('bake_supplies.was.back', ['n' => Fmt::qty($r['back'])]) : null, __('bake_supplies.have', ['n' => Fmt::qty($r['have'])])])) }}</span></p>
                            <div class="mt-1 grid grid-cols-2 gap-3"><x-form.number :name="'goods['.$id.'][give]'" :aria-label="$r['item']->name.': '.__('bake_supplies.fields.give')" :decimals="3" class="!py-3 text-center !text-xl" /><x-form.number :name="'goods['.$id.'][back]'" :aria-label="$r['item']->name.': '.__('bake_supplies.fields.back')" :decimals="3" class="!py-3 text-center !text-xl" /></div>
                            <div class="mt-1 flex justify-end"><x-form.checkbox :name="'goods['.$id.'][waste]'" :label="__('bake_supplies.fields.waste')" /></div></div>
                    @endforeach
                    @if ($form['others'] !== [])<details class="border-t border-gray-100 py-3" @if (old('more')) open @endif><summary class="cursor-pointer text-emerald-700">{{ __('bake_supplies.more') }}</summary>@for ($i = 0; $i < (int) SupplySettings::get('free_rows'); $i++)<div class="mt-2 grid grid-cols-2 gap-3"><div class="col-span-2"><x-form.select :name="'more['.$i.'][item]'" :label="__('bake_supplies.fields.good')" :options="$form['others']" /></div><x-form.number :name="'more['.$i.'][give]'" :label="__('bake_supplies.fields.give')" :decimals="3" /><x-form.number :name="'more['.$i.'][back]'" :label="__('bake_supplies.fields.back')" :decimals="3" /></div>@endfor</details>@endif
                    <details class="border-t border-gray-100 py-3" @if (old('note') || $errors->has('override_reason')) open @endif><summary class="cursor-pointer text-sm text-gray-700">{{ __('bake_supplies.fields.note') }}</summary><x-form.text name="note" maxlength="200" :aria-label="__('bake_supplies.fields.note')" />@if ($errors->has('override_reason') || old('override_reason'))<x-form.text name="override_reason" :label="__('bake_supplies.fields.override_reason')" maxlength="200" />@endif</details>
                    <button type="submit" class="btn-primary w-full justify-center !py-3 text-lg">{{ __('bake_supplies.save') }}</button>
                    <p class="help">{{ __($at->isShop() ? 'bake_supplies.help.shop' : 'bake_supplies.help.own') }}</p>
                </section>
            </form>
        @elseif ($may)<p class="card mb-4 max-w-2xl">{{ __('bake_supplies.all_done') }}</p>@endif
        <ul class="card max-w-2xl divide-y divide-gray-100 !py-1">@foreach ($outlets as $id => $o) @php $done = $supplies->get($id) ?? collect(); @endphp
            <li class="flex items-start justify-between gap-3 py-3"><div class="min-w-0"><p class="font-semibold">{{ $o->label() }}@unless ($o->isShop()) <span class="rounded-full bg-gray-100 px-2 text-xs font-normal">{{ __('bake_supplies.own') }}</span>@endunless</p>
                @forelse ($done as $s)<a href="{{ route('panel.bake_supplies.show', $s->id) }}" class="mt-1 block text-sm text-gray-700">@include('bake_supplies::partials.goods', ['goods' => $of[$s->id], 'items' => $names])</a>@empty<p class="text-sm text-amber-800">{{ __('bake_supplies.not_yet') }}</p>@endforelse</div>
                @if ($may && (string) $at?->id !== (string) $id)<a href="{{ route('panel.bake_supplies.index', ['day' => $day, 'outlet' => $id]) }}" class="btn-secondary shrink-0">{{ __($done->isEmpty() ? 'bake_supplies.write' : 'bake_supplies.write_more') }}</a>@endif</li>
        @endforeach</ul>
        @if ($sees && $mayManage)<p class="mt-3"><a href="{{ route('panel.bake_outlets.create') }}" class="btn-link !px-0">+ {{ __('bake_supplies.outlet.add') }}</a></p>@endif
    @endif
</x-layouts.panel>
