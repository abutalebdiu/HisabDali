{{-- M56.05 What the sentence was understood as, every field open. Nothing is saved before the press. Needs what MyVoiceController::check gives. Written by hand (batch 34). --}}
@php
    use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('my_voice.'.$k, $v);
    $as = array_map(fn (array $i) => $i['kind'], $items);
@endphp
<x-layouts.panel :title="$w('check')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('check') }}</h1>
    <blockquote class="my-3 max-w-3xl border-l-4 border-emerald-500 pl-3"><span class="block text-xs text-gray-500">{{ $w('said_was') }}</span><span class="whitespace-pre-line break-words text-lg" lang="bn">{{ $text }}</span></blockquote>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ $w('check_help') }}</p>
    @error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.my_voice.confirm') }}" class="max-w-3xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}">
        @foreach ($items as $n => $item)
            @php $at = 'items.'.$n.'.'; $kind = $item['kind']; $f = fn (string $field) => 'items['.$n.']['.$field.']'; @endphp
            <section class="card space-y-4" @if (count($items) > 1) aria-label="{{ $w('n', ['n' => Display::number($n + 1)]) }}" @endif>
                <input type="hidden" name="{{ $f('kind') }}" value="{{ $kind }}">
                <div class="flex flex-wrap gap-2 text-sm" role="group" aria-label="{{ $w('fields.kind') }}">
                    @foreach ([...$kinds, 'skip'] as $k)<a href="{{ route('panel.my_voice.check', ['as' => array_replace($as, [$n => $k])]) }}" @if ($k === $kind) aria-current="true" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $k === $kind, 'border-gray-200 text-gray-700' => $k !== $kind])>{{ $w('kinds.'.$k) }}</a>@endforeach
                </div>
                @error($at.'kind')<p class="error" role="alert">{{ $message }}</p>@enderror
                @if ($item['unsure'] || $item['notes'] !== [])
                    <ul class="space-y-1 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                        @if ($item['unsure'])<li>{{ $w('choose') }}</li>@endif
                        @foreach ($item['notes'] as [$code, $words])<li>{{ $w('notes.'.$code, ['words' => $words]) }}</li>@endforeach
                    </ul>
                @endif
                @if ($kind === 'skip')
                    <p class="text-sm text-gray-600">{{ $item['title'] }}: {{ $w('skipped') }}</p>
                @elseif ($kind === 'task')
                    @include('my_tasks::partials.fields', ['at' => $at, 'was' => $item['task']])
                @else
                    <x-form.number :name="$f('amount')" :label="$w('fields.amount')" :value="$item['amount']" required class="!text-xl font-semibold" />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.select :name="$f('heading')" :label="$w('fields.heading')" :value="$item['heading']" :options="$headings[$kind]" required />
                        <x-form.select :name="$f('account_id')" :label="$kind === 'income' ? $w('account_in') : $w('fields.account_id')" :value="array_key_first($places)" :options="$places" required />
                        <x-form.date :name="$f('on')" :label="$w('fields.on')" :value="$item['on']" max="{{ now('Asia/Dhaka')->toDateString() }}" required />
                        <x-form.text :name="$f('note')" :label="$w('fields.note')" :value="$item['note']" maxlength="200" />
                    </div>
                @endif
            </section>
        @endforeach
        <div class="flex flex-wrap items-center gap-2"><button type="submit" class="btn-primary min-h-12">{{ $w('save') }}</button><a href="{{ route('panel.my_voice.create') }}" class="btn-secondary min-h-12">{{ $w('again') }}</a></div>
    </form>
    <form method="POST" action="{{ route('panel.my_voice.discard') }}" class="mt-3">@csrf<button type="submit" class="btn-link !px-0">{{ $w('discard') }}</button></form>
    @if ($ai)
        <section class="card mt-4 max-w-3xl text-sm"><h2 class="font-semibold">{{ $w('ai.title') }}</h2><p class="mt-1">{{ $w('ai.text') }}</p><form method="POST" action="{{ route('panel.my_voice.ai') }}" class="mt-3">@csrf<button type="submit" class="btn-secondary">{{ $w('ai.press') }}</button></form></section>
    @endif
</x-layouts.panel>
