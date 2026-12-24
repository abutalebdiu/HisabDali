{{-- M49.02 The sheet of a day (/panel/coop_savings): who came, how much, one press. Needs what SheetController::index gives. Added by hand (batch 30). --}}
@php
    use App\Modules\CoopSavings\Support\SheetList;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $again = old('form_key') !== null;
    $write = $may['record'] && $rows->count() > 0;
@endphp
<x-layouts.panel :title="__('coop_savings.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('coop_savings.sheet.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('coop_savings.sheet.help') }}</p></div>
        <a href="{{ route('panel.coop_savings.print', array_filter(['day' => $day, 'group' => $group, 'q' => $words])) }}" class="btn-secondary">{{ __('coop_savings.buttons.paper') }}</a>
    </div>
    @include('coop_savings::partials.nav')
    @include('coop_savings::partials.filter', ['route' => 'panel.coop_savings.index'])
    @if ($came)<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('coop_savings.sheet.came', ['date' => SheetList::date($day)]) }} <a href="{{ route('panel.coop_savings.sheets') }}" class="underline">{{ __('coop_savings.sheets.open_all') }}</a></p>@endif
    @includeIf('coop_loans::partials.sheet_link', ['day' => $day])
    @if ($rows->isEmpty())
        <p class="card max-w-3xl text-gray-600">{{ $words !== '' || $group ? __('ui.no_match') : __('coop_savings.sheet.nobody') }} @if ($words === '' && ! $group)<a href="{{ route('panel.coop_members.index') }}" class="underline">{{ __('coop_savings.sheet.members') }}</a>@endif</p>
    @else
        <form method="POST" action="{{ route('panel.coop_savings.store', array_filter(['q' => $words, 'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null])) }}" class="max-w-3xl space-y-3" novalidate id="savings">
            @csrf <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="day" value="{{ $day }}">@if ($group && $group !== 'none')<input type="hidden" name="group" value="{{ $group }}">@endif
            @if ($write)<div class="card grid gap-3 sm:grid-cols-2">
                <p class="text-sm"><span class="block text-gray-600">{{ __('coop_savings.fields.day') }}</span><strong class="text-base">{{ SheetList::date($day) }}</strong></p>
                <x-form.select name="account_id" :label="__('coop_savings.fields.account_id')" :options="$accounts" :value="$account" required />
            </div>@endif
            @error('day')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
            @error('rows')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($rows as $r)
                    <li class="px-4 py-3" data-row>
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="min-w-0 flex-1"><a href="{{ route('panel.coop_savings.member', $r->id) }}" class="font-medium text-emerald-800">{{ $r->number ? Display::number($r->number).'. ' : '' }}{{ $r->name }}</a>
                                <span class="block text-xs">@include('coop_savings::partials.state', ['state' => $r->state])</span></div>
                            @if ($write)
                                @if ($r->ask > 0)<label class="flex shrink-0 items-center gap-2 rounded-lg border border-gray-300 px-3 py-2 text-sm"><input type="hidden" name="rows[{{ $r->id }}][ask]" value="{{ $r->ask }}"><input type="checkbox" name="rows[{{ $r->id }}][full]" value="1" class="h-6 w-6 rounded border-gray-300 text-emerald-600" data-full="{{ $r->ask / 100 }}" aria-label="{{ __('coop_savings.sheet.full_of', ['name' => $r->name, 'sum' => SheetList::sum($r->ask)]) }}" @checked($again && old("rows.{$r->id}.full"))> {{ SheetList::sum($r->ask) }}</label>@endif
                                <div class="w-28"><input type="text" inputmode="decimal" autocomplete="off" name="rows[{{ $r->id }}][main]" value="{{ old("rows.{$r->id}.main") }}" @class(['input text-right', 'input-error' => $errors->has("rows.{$r->id}.main")]) placeholder="{{ __('coop_savings.sheet.other') }}" aria-label="{{ __('coop_savings.sheet.sum_of', ['name' => $r->name]) }}" data-main></div>
                            @else<span class="shrink-0 text-sm tabular-nums">{{ SheetList::sum($r->balance) }}</span>@endif
                        </div>
                        @if ($write && ($r->second !== null || $r->fine['paisa'] > 0))
                            <div class="mt-2 flex flex-wrap items-end gap-3 text-sm">
                                @if ($r->second !== null)<div><label class="label" for="second_{{ $r->id }}">{{ $r->second['name'] }}@if ($r->ask_second > 0) ({{ SheetList::sum($r->ask_second) }})@endif</label><input id="second_{{ $r->id }}" type="text" inputmode="decimal" autocomplete="off" name="rows[{{ $r->id }}][second]" value="{{ old("rows.{$r->id}.second") }}" class="input w-28 text-right" data-second></div>@endif
                                @if ($r->fine['paisa'] > 0)
                                    <div><label class="label" for="fine_{{ $r->id }}">{{ __('coop_savings.sheet.fine', ['sum' => SheetList::sum($r->fine['paisa'])]) }}</label><input id="fine_{{ $r->id }}" type="text" inputmode="decimal" autocomplete="off" name="rows[{{ $r->id }}][fine]" value="{{ $again ? old("rows.{$r->id}.fine") : Display::number(preg_replace('/\.00$/', '', Money::toTaka($r->fine['paisa']))) }}" class="input w-28 text-right" data-fine></div>
                                    @if ($why)<div class="min-w-0 flex-1"><label class="label" for="why_{{ $r->id }}">{{ __('coop_savings.sheet.why') }}</label><input id="why_{{ $r->id }}" type="text" maxlength="120" name="rows[{{ $r->id }}][why]" value="{{ old("rows.{$r->id}.why") }}" class="input"></div>@endif
                                @endif
                            </div>
                        @endif
                        @foreach (['main', 'second', 'fine', 'why'] as $f)@error("rows.{$r->id}.$f")<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
                    </li>
                @endforeach
            </ul>
            @if ($rows->hasPages())<p class="text-sm text-amber-800">{{ __('coop_savings.sheet.pages', ['n' => Display::number($rows->perPage())]) }}</p>@endif
            @if ($write)
                @if ($fines)<p class="help">{{ __('coop_savings.sheet.fine_help') }}</p>@endif
                <div class="card grid gap-3 sm:grid-cols-2">
                    <div><x-form.number name="counted" :label="__('coop_savings.fields.counted')" :help="__('coop_savings.sheet.counted_help')" />
                        @error('counted')<label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="counted_yes" value="1" class="h-5 w-5 rounded border-gray-300"> {{ __('coop_savings.sheet.counted_yes') }}</label>@enderror</div>
                    <x-form.text name="note" :label="__('coop_savings.fields.note')" maxlength="150" />
                </div>
                <div class="card sticky bottom-2 flex items-center justify-between gap-3 shadow-lg"><p class="text-sm" data-total hidden><span class="text-gray-600">{{ __('coop_savings.sheet.total') }}</span><br><strong class="text-lg tabular-nums" data-money></strong></p><button type="submit" class="btn-primary ml-auto !px-6 !py-3 !text-base">{{ __('coop_savings.buttons.take') }}</button></div>
            @endif
        </form>
        <div class="mt-3">{{ $rows->links() }}</div>
        @if ($write)<script>
            (() => {
                const form = document.getElementById('savings'), bn = '০১২৩৪৫৬৭৮৯', isBn = document.documentElement.lang === 'bn';
                const num = (el) => el ? (parseFloat(String(el.value).replace(/[০-৯]/g, (d) => bn.indexOf(d)).replace(/[,\s]/g, '')) || 0) : 0;
                const add = () => {
                    let sum = 0, people = 0;
                    form.querySelectorAll('[data-row]').forEach((row) => {
                        const main = row.querySelector('[data-main]'), full = row.querySelector('[data-full]'), second = row.querySelector('[data-second]');
                        const came = main.value.trim() !== '' || (full && full.checked) || (second && second.value.trim() !== '');
                        if (! came) return;
                        people++; sum += (main.value.trim() !== '' ? num(main) : (full && full.checked ? parseFloat(full.dataset.full) : 0)) + num(second) + num(row.querySelector('[data-fine]'));
                    });
                    const s = sum.toLocaleString('en-IN', { maximumFractionDigits: 2 }) + ' (' + people + ')';
                    form.querySelector('[data-money]').textContent = '৳' + (isBn ? s.replace(/[0-9]/g, (d) => bn[d]) : s); form.querySelector('[data-total]').hidden = false;
                };
                form.addEventListener('input', add); form.addEventListener('change', add); add();
            })();
        </script>@endif
    @endif
    @include('coop_savings::partials.licence')
</x-layouts.panel>
