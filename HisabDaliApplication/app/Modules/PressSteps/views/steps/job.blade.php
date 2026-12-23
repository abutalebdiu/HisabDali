{{-- M46.03 The steps of one job alone: leave one out, add one, another order. Needs $job, $fixed (done or begun), $open (to come), $copied (rows of the job, else those of the list). Added by hand (batch 29). --}}
@php
    use App\Support\{Display, TickBox}; $n = $fixed->count();
    $lines = $open->map(fn ($s, $i) => ['id' => $copied ? $s->getKey() : null, 'step_id' => $copied ? $s->step_id : $s->getKey(), 'name' => $s->name, 'needs_proof' => $s->needs_proof, 'order' => $n + $i + 1, 'keep' => true])->values()->all();
    foreach (range(1, 3) as $i) { $lines[] = ['id' => null, 'step_id' => null, 'name' => '', 'needs_proof' => false, 'order' => '', 'keep' => true]; }
@endphp
<x-layouts.panel :title="__('press_steps.job_title', ['n' => $job->number()])">
    <p class="mb-2 text-sm"><a href="{{ route('panel.press_jobs.show', $job) }}" class="btn-link !px-0">← {{ $job->number() }}, {{ $job->name }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('press_steps.job_title', ['n' => $job->number()]) }}</h1>
    <p class="mb-4 max-w-3xl text-sm text-gray-700">{{ __('press_steps.job_help') }}</p>
    @error('steps')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.press_steps.job.save', $job) }}" class="max-w-3xl space-y-3" novalidate>@csrf @method('PUT')
        @if ($fixed->isNotEmpty())<ul class="card divide-y divide-gray-100 !p-0 text-gray-600">@foreach ($fixed as $row)<li class="px-4 py-2">{{ Display::number($loop->iteration) }}. {{ $row->name }} · {{ __($row->done_at ? 'press_steps.is_done' : 'press_steps.is_now') }}</li>@endforeach</ul>@endif
        @foreach ($lines as $i => $line)
            <fieldset class="card !p-4"><legend class="sr-only">{{ $line['name'] ?: __('press_steps.add') }}</legend>
                @foreach (['id', 'step_id'] as $k)@if ($line[$k])<input type="hidden" name="steps[{{ $i }}][{{ $k }}]" value="{{ $line[$k] }}">@endif @endforeach
                <div class="grid grid-cols-[1fr_5rem] gap-3"><x-form.text :name="'steps['.$i.'][name]'" :label="$line['name'] === '' ? __('press_steps.add') : __('press_steps.fields.name')" :value="$line['name']" maxlength="60" /><x-form.number :name="'steps['.$i.'][order]'" :decimals="0" :label="__('press_steps.fields.sort')" :value="$line['order']" /></div>
                <div class="mt-2 flex flex-wrap gap-4 text-sm">
                    @if ($line['name'] !== ''){{ TickBox::mark('steps['.$i.'][keep]') }}<label class="flex items-center gap-2"><input type="checkbox" name="steps[{{ $i }}][keep]" value="1" @checked(TickBox::on('steps['.$i.'][keep]', true)) class="h-5 w-5 rounded border-gray-300 text-emerald-600"> {{ __('press_steps.keep') }}</label>@else<input type="hidden" name="steps[{{ $i }}][keep]" value="1">@endif
                    {{ TickBox::mark('steps['.$i.'][needs_proof]') }}<label class="flex items-center gap-2"><input type="checkbox" name="steps[{{ $i }}][needs_proof]" value="1" @checked(TickBox::on('steps['.$i.'][needs_proof]', $line['needs_proof'])) class="h-5 w-5 rounded border-gray-300 text-emerald-600"> {{ __('press_steps.fields.needs_proof') }}</label>
                </div></fieldset>
        @endforeach
        <button type="submit" class="btn-primary !py-3 text-base">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
