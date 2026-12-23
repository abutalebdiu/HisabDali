{{-- M28.02 The work of the next 14 days on paper (A4). Added by hand (batch 25). --}}
@php use App\Modules\CropAlerts\Support\AlertWords; use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('crop_alerts.agenda.title').' · '.$business->name, 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="p-4 text-sm print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.crop_alerts.agenda') }}" class="btn-link !px-0">← {{ __('crop_alerts.agenda.title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('crop_alerts.agenda.print') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p><p>{{ __('crop_alerts.agenda.title') }} · {{ __('crop_alerts.agenda.printed', ['day' => Display::date(now('Asia/Dhaka'))]) }}</p></header>
        @include('crop_alerts::agenda._notes')
        @if ($late !== [])<h2 class="font-semibold">{{ __('crop_alerts.agenda.late') }}</h2><ul class="mb-3 divide-y divide-gray-200">@foreach ($late as $task)@include('crop_alerts::agenda._task', ['links' => false])@endforeach</ul>@endif
        <table class="w-full border-collapse text-left align-top">
            <thead><tr class="border-b border-gray-400">@foreach (['day', 'weather', 'work'] as $c)<th scope="col" class="py-1 pr-2">{{ __('crop_alerts.agenda.columns.'.$c) }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($days as $one)
                    <tr class="border-b border-gray-200 align-top"><td class="whitespace-nowrap py-1 pr-2">{{ AlertWords::day($one['date'], $today) }}</td><td class="py-1 pr-2">@include('crop_alerts::agenda._sky', ['sky' => $one['sky'], 'many' => count($one['sky']) > 1])</td>
                        <td class="py-1"><ul>@foreach ($one['tasks'] as $task)@include('crop_alerts::agenda._task', ['links' => false])@endforeach</ul></td></tr>
                @endforeach
            </tbody>
        </table>
        <p class="mt-3 text-xs text-gray-600">{{ __('crop_alerts.not_sure') }}</p>
    </main>
</body>
</html>
