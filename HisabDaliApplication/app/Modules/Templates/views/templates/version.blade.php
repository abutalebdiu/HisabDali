{{--
    M22.03 One old version of a template (Added by hand): read-only, with the preview, and
    "আবার চালু করুন", which makes a new version with this text (FR-M22.03-06).
--}}
@php
    use App\Support\Display;
    $tpl = $notificationTemplate;
    $v = $templateVersion;
@endphp

<x-layouts.admin :title="__('templates.version_no', ['version' => Display::number($v->version)])">
    <a href="{{ route('admin.templates.show', $tpl) }}" class="text-sm text-indigo-700 hover:underline">← {{ $tpl->label() }}</a>
    <div class="flex flex-wrap items-start justify-between gap-3 mt-2 mb-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold flex flex-wrap items-center gap-2">
                {{ __('templates.version_no', ['version' => Display::number($v->version)]) }}
                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal text-gray-600 ring-1 ring-inset ring-gray-200">{{ __('templates.old_version') }}</span>
            </h1>
            <p class="text-sm text-gray-500 mt-0.5">{{ __('templates.by', ['name' => $v->creator?->name ?? __('templates.someone'), 'date' => Display::date($v->created_at)]) }}@if ($v->change_note) · {{ $v->change_note }}@endif</p>
        </div>
        @if ($v->version !== $tpl->version)
            <form method="POST" action="{{ route('admin.templates.restore', [$tpl, $v]) }}">
                @csrf
                <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('templates.restore') }}</button>
            </form>
        @endif
    </div>

    <p class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('templates.old_version_note') }}</p>

    <div class="space-y-4 max-w-4xl">
        @include('templates::templates._preview', ['notificationTemplate' => $oldTemplate, 'previews' => $previews])

        <div class="card">
            <h2 class="font-semibold mb-3">{{ __('templates.texts') }}</h2>
            <dl class="grid gap-x-6 gap-y-3 sm:grid-cols-[10rem_1fr] text-sm">
                @if ($v->title_bn)
                    <dt class="text-gray-500">{{ __('templates.fields.title_bn') }}</dt>
                    <dd>{{ $v->title_bn }}</dd>
                    <dt class="text-gray-500">{{ __('templates.fields.title_en') }}</dt>
                    <dd>{{ $v->title_en ?: '—' }}</dd>
                @endif
                <dt class="text-gray-500">{{ __('templates.fields.body_bn') }}</dt>
                <dd class="whitespace-pre-line break-words font-mono text-[13px]">{{ $v->body_bn }}</dd>
                <dt class="text-gray-500">{{ __('templates.fields.body_en') }}</dt>
                <dd class="whitespace-pre-line break-words font-mono text-[13px]">{{ $v->body_en ?: '—' }}</dd>
                @if ($tpl->isSms())
                    <dt class="text-gray-500">{{ __('templates.fields.max_segments') }}</dt>
                    <dd>{{ Display::number($v->max_segments) }}</dd>
                @endif
            </dl>
        </div>
    </div>
</x-layouts.admin>
