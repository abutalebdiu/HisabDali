{{-- M45.03 The attendance of one site and day (/panel/con_labour/sheet). Needs what LabourController::sheet gives. Works without javascript; the script only adds up and folds. Added by hand (batch 28). --}}
@php
    use App\Modules\ConLabour\Support\ConLabourSettings; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $warnings = session('sheet_warnings', []);
    $here = $there->where('pay_basis', 'day')->map(fn ($r) => (string) $r->party_id)->flip();
    $note = fn (string $id) => isset($here[$id]) ? __('con_labour.sheet.is_there') : (isset($elsewhere[$id]) ? __('con_labour.sheet.elsewhere') : null);
    $lines = max(count((array) old('gangs', $before['gangs'])), count($before['gangs'])) + 1; $lines = max($lines, (int) ConLabourSettings::get('gang_lines'));
    $gangOpen = $before['gangs'] !== [] || collect((array) old('gangs'))->contains(fn ($g) => filled($g['headcount'] ?? null)) || $first->isEmpty() && $others->isEmpty();
    $othersOpen = $first->isEmpty() || collect((array) old('people'))->only($others->keys()->all())->contains(fn ($p) => ($p['mark'] ?? 'absent') !== 'absent');
@endphp
<x-layouts.panel :title="__('con_labour.sheet.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_labour.index') }}" class="btn-link !px-0">← {{ __('con_labour.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('con_labour.sheet.title') }}</h1>
    @error('labour')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($project === null)
        <p class="card text-sm">{{ __('con_labour.no_site') }} @if (Route::has('panel.con_projects.index'))@allowed('service.contractor.project.view')<a href="{{ route('panel.con_projects.index') }}" class="btn-link">{{ __('con_labour.to_projects') }}</a>@endallowed @endif</p>
    @else
        <form method="GET" action="{{ route('panel.con_labour.sheet') }}" class="card mb-3 grid max-w-3xl grid-cols-2 items-end gap-2">
            <div class="col-span-2"><label for="s_project" class="label">{{ __('con_labour.fields.project_id') }}</label><select id="s_project" name="project" class="input">@foreach ($projects as $id => $name)<option value="{{ $id }}" @selected((string) $project->getKey() === (string) $id)>{{ $name }}</option>@endforeach</select></div>
            <div><label for="s_day" class="label">{{ __('con_labour.fields.day') }}</label><input type="date" id="s_day" name="day" value="{{ $day }}" max="{{ $today }}" class="input"></div>
            <button type="submit" class="btn-secondary justify-center">{{ __('con_labour.buttons.open') }}</button>
        </form>
        <p class="mb-2 text-lg font-semibold">{{ $project->name }} · {{ Display::date(\Illuminate\Support\Carbon::parse($day)) }}</p>
        @if ($there->isNotEmpty())<p class="mb-2 text-sm">{{ __('con_labour.sheet.there', ['n' => Display::number($there->where('pay_basis', 'day')->sum('headcount'))]) }} <a href="{{ route('panel.con_labour.day', [$project->getKey(), $day]) }}" class="btn-link">{{ __('con_labour.sheet.there_link') }}</a></p>@endif

        @if ($first->isEmpty() && $others->isEmpty())
            <p class="card max-w-3xl text-sm">{{ __('con_labour.no_workers') }} <a href="{{ route('panel.con_labour.workers') }}#add" class="btn-link">{{ __('con_labour.nav.workers') }}</a></p>
        @else
        <form method="POST" action="{{ route('panel.con_labour.sheet.store') }}" class="max-w-3xl space-y-3" novalidate id="sheet">
            @csrf <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="project_id" value="{{ $project->getKey() }}"><input type="hidden" name="worked_on" value="{{ $day }}">
            @if ($warnings !== [])
                <section class="card border-amber-300 bg-amber-50 text-sm text-amber-900" role="alert"><h2 class="font-semibold">{{ __('con_labour.sheet.warnings') }}</h2><ul class="mt-1 list-disc pl-5">@foreach ($warnings as $words)<li>{{ $words }}</li>@endforeach</ul>
                    <label class="mt-3 flex items-center gap-2 font-medium"><input type="checkbox" name="yes" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600">{{ __('con_labour.sheet.yes') }}</label></section>
            @endif
            @foreach (['people', 'project_id', 'worked_on', 'form_key'] as $field) @error($field)<p class="alert-error" role="alert">{{ $message }}</p>@enderror @endforeach

            <section class="card !p-0" aria-labelledby="people-title">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-4 py-3">
                    <h2 id="people-title" class="font-semibold">{{ __('con_labour.sheet.people') }}</h2>
                    <div class="flex flex-wrap gap-2">@if ($before['day'] !== null && ! $copy)<a href="{{ route('panel.con_labour.sheet', ['project' => $project->getKey(), 'day' => $day, 'copy' => 1]) }}" class="btn-secondary !py-1.5 text-sm">{{ __('con_labour.buttons.copy') }}</a>@endif
                        <button type="button" class="btn-link !py-1.5 text-sm" data-all="full" hidden>{{ __('con_labour.buttons.all_full') }}</button><button type="button" class="btn-link !py-1.5 text-sm" data-all="absent" hidden>{{ __('con_labour.buttons.all_absent') }}</button></div>
                    @if ($first->isNotEmpty())<p class="w-full text-xs text-gray-600">{{ $copy ? __('con_labour.sheet.copied', ['date' => Display::date(\Illuminate\Support\Carbon::parse($before['day']))]) : __('con_labour.sheet.before') }}</p>@endif
                </div>
                <ul class="divide-y divide-gray-100" id="first">@foreach ($first as $id => $w)@include('con_labour::partials.person', ['w' => $w, 'id' => $id, 'mark' => $marks[$id]['mark'] ?? 'full', 'overtime' => $marks[$id]['overtime'] ?? null, 'rates' => $rates[$id] ?? [], 'note' => $note($id)])@endforeach</ul>
                @if ($others->isNotEmpty())
                    <details class="border-t border-gray-200" @if ($othersOpen) open @endif><summary class="cursor-pointer px-4 py-3 font-medium">{{ __('con_labour.sheet.others', ['n' => Display::number($others->count())]) }}</summary>
                        <ul class="divide-y divide-gray-100">@foreach ($others as $id => $w)@include('con_labour::partials.person', ['w' => $w, 'id' => $id, 'mark' => 'absent', 'overtime' => null, 'rates' => $rates[$id] ?? [], 'note' => $note($id)])@endforeach</ul></details>
                @endif
            </section>

            <details class="card" @if ($gangOpen) open @endif><summary class="cursor-pointer font-semibold">{{ __('con_labour.sheet.gangs') }}</summary>
                <p class="mt-1 text-sm text-gray-600">{{ __('con_labour.sheet.gangs_help') }}</p>
                @for ($i = 0; $i < $lines; $i++) @php $g = $before['gangs'][$i] ?? []; $usual = isset($g['party_id']) ? ($rates[$g['party_id']][$g['trade']] ?? null) : null; @endphp
                    <fieldset class="mt-3 grid grid-cols-2 gap-2 border-t border-gray-100 pt-3 sm:grid-cols-5" data-gang data-usual="{{ (int) $usual }}">
                        <div class="col-span-2"><x-form.select :name="'gangs['.$i.'][party_id]'" :label="__('con_labour.fields.leader')" :options="$leaders" :value="$g['party_id'] ?? null" /></div>
                        <x-form.select :name="'gangs['.$i.'][trade]'" :label="__('con_labour.fields.trade')" :options="$trades" :value="$g['trade'] ?? null" />
                        <x-form.number :name="'gangs['.$i.'][headcount]'" :label="__('con_labour.fields.headcount')" :value="$g['headcount'] ?? null" :decimals="0" />
                        <div><label for="gangs_{{ $i }}_mark" class="label">{{ __('con_labour.fields.mark') }}</label><select id="gangs_{{ $i }}_mark" name="gangs[{{ $i }}][mark]" class="input">@foreach (['full', 'half'] as $key)<option value="{{ $key }}" @selected(old("gangs.$i.mark", $g['mark'] ?? 'full') === $key)>{{ __('con_labour.marks.'.$key) }}</option>@endforeach</select></div>
                        @if ($mayRate)<div class="col-span-2"><x-form.number :name="'gangs['.$i.'][rate]'" :label="__('con_labour.fields.gang_rate')" :value="$usual ? Money::toTaka($usual) : null" /></div>
                        @else @error("gangs.$i.rate")<p class="error col-span-2" role="alert">{{ $message }}</p>@enderror @endif
                    </fieldset>
                @endfor
            </details>

            <div class="card"><x-form.text name="work" :label="__('con_labour.fields.work')" maxlength="80" /></div>
            <div class="card sticky bottom-2 flex items-center justify-between gap-3 shadow-lg">
                <p class="text-sm" data-total hidden><span class="text-gray-600">{{ __('con_labour.sheet.total') }}</span> <strong data-people></strong><br><strong class="tabular-nums" data-money></strong></p>
                <button type="submit" class="btn-primary ml-auto">{{ __('con_labour.buttons.'.($warnings !== [] ? 'save_yes' : 'save')) }}</button>
            </div>
        </form>
        <script>
            (() => {
                const form = document.getElementById('sheet'), bn = '০১২৩৪৫৬৭৮৯', isBn = document.documentElement.lang === 'bn';
                const num = (el) => el ? parseFloat(String(el.value).replace(/[০-৯]/g, (d) => bn.indexOf(d)).replace(/[,\s]/g, '')) || 0 : 0;
                const say = (s) => isBn ? String(s).replace(/[0-9]/g, (d) => bn[d]) : String(s);
                const taka = (n) => '৳' + say(n.toLocaleString('en-IN', { maximumFractionDigits: 2 }));
                const day = { full: 1, half: 0.5 };
                const box = (row, name) => row.querySelector('[name$="[' + name + ']"]');
                const add = () => {
                    let people = 0, sum = 0;
                    form.querySelectorAll('[data-person]').forEach((row) => {
                        const mark = row.querySelector('input[type=radio]:checked')?.value ?? 'absent';
                        const rate = box(row, 'rate') ? num(box(row, 'rate')) : row.dataset.rate / 100, hour = box(row, 'overtime_rate') ? num(box(row, 'overtime_rate')) : row.dataset.hour / 100;
                        const wage = mark === 'absent' ? 0 : day[mark] * rate + num(box(row, 'overtime')) * hour;
                        row.querySelector('[data-sum]').textContent = mark === 'absent' ? '' : taka(wage);
                        people += mark === 'absent' ? 0 : 1; sum += wage;
                    });
                    form.querySelectorAll('[data-gang]').forEach((row) => {
                        const n = num(box(row, 'headcount')), rate = box(row, 'rate') ? num(box(row, 'rate')) : row.dataset.usual / 100;
                        people += n; sum += n * day[box(row, 'mark').value] * rate;
                    });
                    form.querySelector('[data-people]').textContent = say(people); form.querySelector('[data-money]').textContent = taka(sum); form.querySelector('[data-total]').hidden = false;
                };
                form.addEventListener('input', add); form.addEventListener('change', add);
                form.querySelectorAll('[data-all]').forEach((b) => { b.hidden = false; b.addEventListener('click', () => { form.querySelectorAll('#first input[type=radio][value=' + b.dataset.all + ']').forEach((r) => { r.checked = true; }); add(); }); });
                add();
            })();
        </script>
        @endif
    @endif
</x-layouts.panel>
