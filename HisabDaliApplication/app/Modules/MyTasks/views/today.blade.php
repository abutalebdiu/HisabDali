{{-- M56 The page of today: greeting, one line to write in, late, today by time, the next days. Rows of the other modules come from their Support\Today. Needs what TodayController gives. Written by hand (batch 34). --}}
@php
    use App\Modules\MyTasks\Support\Board;
    use App\Modules\MyTasks\Support\TaskSettings;
    use App\Support\Access\Access;
    use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('my_day.'.$k, $v);
    $buttons = array_filter([
        ['task', 'panel.my_tasks.create', 'home.assistant.task.manage'], ['expense', 'panel.expenses.create', 'core.ledger.expense.create'], ['bill', 'panel.my_bills.index', 'home.assistant.bill.view'],
        ['paper', 'panel.my_papers.index', 'home.assistant.paper.view'], ['day', 'panel.my_days.index', 'home.assistant.day.view'],
    ], fn (array $b) => Route::has($b[1]) && Access::allows($b[2]));
    $date = \Carbon\CarbonImmutable::parse(TaskSettings::today());
    $daily = fn (array $r) => \Illuminate\Support\Facades\Lang::has('my_day.kinds.'.$r['kind']) ? $w('kinds.'.$r['kind']) : '';
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('hello', ['greeting' => $greeting, 'name' => auth()->user()->name]) }}</h1>
    <p class="mb-3 mt-1 text-sm text-gray-600">{{ $w('today', ['day' => __('my_tasks.weekdays.'.strtolower($date->format('D'))).', '.Display::date($date)]) }}</p>
    @include('my_tasks::partials.undo', ['from' => 'day'])
    @if ($voice && Route::has('panel.my_voice.store'))
        <form method="POST" action="{{ route('panel.my_voice.store') }}" class="card mb-4 max-w-3xl" novalidate>@csrf
            <label for="text" class="label !text-base">{{ $w('ask') }}</label>
            <div class="flex flex-wrap gap-2"><input type="text" id="text" name="text" maxlength="{{ config('hisabdali.my_voice.max') }}" autocomplete="off" class="input min-w-0 flex-1 !py-3 text-base"><button type="submit" class="btn-primary">{{ $w('send') }}</button><a href="{{ route('panel.my_voice.create') }}" class="btn-secondary">{{ $w('speak') }}</a></div>
            <p class="help">{{ $w('ask_help') }}</p>
        </form>
    @elseif ($may)
        <form method="POST" action="{{ route('panel.my_tasks.store') }}" class="card mb-4 max-w-3xl" novalidate>@csrf<input type="hidden" name="from" value="day"><input type="hidden" name="when" value="today"><input type="hidden" name="form_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <label for="title" class="label !text-base">{{ $w('ask') }}</label>
            <div class="flex flex-wrap gap-2"><input type="text" id="title" name="title" maxlength="{{ TaskSettings::get('title_max') }}" autocomplete="off" class="input min-w-0 flex-1 !py-3 text-base"><button type="submit" class="btn-primary">{{ $w('send') }}</button></div>
            @error('title')<p class="error" role="alert">{{ $message }}</p>@enderror</form>
    @endif
    @if ($buttons)<div class="mb-4 grid max-w-3xl grid-cols-2 gap-2 sm:grid-cols-5">@foreach ($buttons as [$key, $route])<a href="{{ route($route) }}" class="btn-secondary min-h-12 justify-center text-center">{{ $w('buttons.'.$key) }}</a>@endforeach</div>@endif
    <div class="max-w-3xl space-y-4">
        @if ($late !== [])
            <section><h2 class="mb-2 font-semibold text-amber-800">{{ $w('late') }}</h2><ul class="card divide-y divide-gray-100 !p-0">@foreach ($late as $r)@include('my_tasks::partials.day_row', ['r' => $r, 'may' => $may, 'label' => $daily($r), 'late' => true])@endforeach</ul></section>
        @endif
        <section><h2 class="mb-2 font-semibold">{{ $w('now') }}</h2>
            @if ($today === [])<p class="card text-gray-600">{{ $w('none') }}</p>@else<ul class="card divide-y divide-gray-100 !p-0">@foreach ($today as $r)@include('my_tasks::partials.day_row', ['r' => $r, 'may' => $may, 'label' => $daily($r), 'late' => false])@endforeach</ul>@endif</section>
        <section><h2 class="mb-2 font-semibold">{{ $w('coming', ['n' => Display::number(TaskSettings::get('soon_days'))]) }}</h2>
            @forelse ($coming as $day => $rows)<h3 class="mb-1 mt-3 text-sm font-medium text-gray-700">{{ Board::dayLabel($day) }}</h3><ul class="card divide-y divide-gray-100 !p-0">@foreach ($rows as $r)@include('my_tasks::partials.day_row', ['r' => $r, 'may' => $may, 'label' => $daily($r), 'late' => false])@endforeach</ul>@empty<p class="card text-gray-600">{{ $w('none_coming') }}</p>@endforelse</section>
    </div>
</x-layouts.panel>
