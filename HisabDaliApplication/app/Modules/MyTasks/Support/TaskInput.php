<?php

namespace App\Modules\MyTasks\Support;

use App\Modules\MyTasks\Models\MyTask;
use App\Modules\Operations\Support\ScheduleRules;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;

/**
 * M56.03 The fields of a task on a form (partial my_tasks::partials.fields):
 * their rules, and what Tasks takes. The page of the to-do list has them once,
 * the page that checks a spoken sentence (M56.05) once for each task. Added
 * by hand (batch 34).
 */
final class TaskInput
{
    public const WHEN = ['none', 'today', 'tomorrow', 'friday', 'date'];

    public const TEXT = ['title', 'time', 'list', 'steps', 'words'];

    /** Rules of the fields; $at is "" or "items.0.". @return array<string, mixed> */
    public static function rules(string $at = ''): array
    {
        $rules = [
            'title' => ['required', ...FieldRules::shortText((int) TaskSettings::get('title_max'))],
            'when' => ['nullable', 'string', ...FieldRules::oneOf(self::WHEN)],
            'day' => ['nullable', 'required_if:'.$at.'when,date', 'string', ...FieldRules::planDate(), 'before_or_equal:'.TaskSettings::now()->addYears(20)->toDateString()],
            'time' => ['nullable', 'string', 'regex:/^([01]?\d|2[0-3]):[0-5]\d$/'],
            'remind' => ['nullable', 'string', ...FieldRules::oneOf(MyTask::REMINDS)],
            'repeat' => ['nullable', 'string', ...FieldRules::oneOf(['none', ...Tasks::FREQS])],
            'every' => ['nullable', ...FieldRules::count(1, (int) TaskSettings::get('every_max'))],
            'days' => ['nullable', 'array', 'max:7'],
            'days.*' => ['string', ...FieldRules::oneOf(ScheduleRules::WEEKDAYS)],
            'important' => ['nullable', 'boolean'],
            'list' => ['nullable', ...FieldRules::shortText((int) TaskSettings::get('list_max'))],
            'steps' => ['nullable', ...FieldRules::longText(1500)],
            'words' => ['nullable', ...FieldRules::longText((int) TaskSettings::get('words_max'))],
        ];

        return array_combine(array_map(fn (string $f) => $at.$f, array_keys($rules)), $rules);
    }

    /** "৫:৩০" or "5.30" as "05:30". */
    public static function time(mixed $value): mixed
    {
        if (! is_string($value) || trim($value) === '') {
            return is_string($value) ? null : $value;
        }

        $value = str_replace(['.', '।'], ':', trim((string) BanglaInput::digits($value)));

        return preg_match('/^(\d{1,2}):(\d{2})(:\d{2})?$/', $value, $m) === 1 ? str_pad($m[1], 2, '0', STR_PAD_LEFT).':'.$m[2] : $value;
    }

    /** What Tasks::add and Tasks::update take, from checked fields. A field that was not on the form is left out. @param array<string, mixed> $v @return array<string, mixed> */
    public static function data(array $v): array
    {
        $today = CarbonImmutable::parse(TaskSettings::today());
        $out = ['title' => $v['title'], 'time' => $v['time'] ?? null, 'remind' => $v['remind'] ?? null];
        $out['day'] = match ($v['when'] ?? (($v['day'] ?? null) === null ? 'none' : 'date')) {
            'today' => $today->toDateString(),
            'tomorrow' => $today->addDay()->toDateString(),
            'friday' => $today->addDays((5 - $today->dayOfWeek + 7) % 7)->toDateString(),
            'date' => $v['day'] ?? null,
            default => null,
        };

        if (array_key_exists('repeat', $v)) {
            $freq = $v['repeat'] ?? 'none';
            $out['rule'] = in_array($freq, [null, '', 'none'], true) ? null : ['freq' => $freq, 'interval' => (int) ($v['every'] ?? 1) ?: 1] + ($freq === 'weekly' ? ['by_weekday' => (array) ($v['days'] ?? [])] : []);
        }

        foreach (['list', 'words'] as $f) {
            array_key_exists($f, $v) && $out[$f] = $v[$f];
        }

        array_key_exists('steps', $v) && $out['steps'] = preg_split('/\R/u', (string) $v['steps'], -1, PREG_SPLIT_NO_EMPTY) ?: [];
        // An unticked box sends nothing; the full form is known by its "repeat".
        array_key_exists('repeat', $v) && $out['priority'] = ($v['important'] ?? false) ? 'important' : 'plain';

        return $out;
    }

    /** What the form begins with. @return array<string, mixed> */
    public static function was(?MyTask $task): array
    {
        if ($task === null) {
            return self::from([]);
        }

        $c = $task->content();

        return self::from(['title' => $c['title'], 'day' => $task->day?->toDateString(), 'time' => $task->time, 'remind' => $task->remind, 'rule' => $task->rule, 'important' => $task->isImportant(),
            'list' => $c['list'], 'words' => $c['words'], 'steps' => implode("\n", array_column((array) $c['steps'], 0))]);
    }

    /** The same from the words of Reader or Tasks. @param array<string, mixed> $data @return array<string, mixed> */
    public static function from(array $data): array
    {
        $day = $data['day'] ?? null;
        $today = CarbonImmutable::parse(TaskSettings::today());
        $rule = $data['rule'] ?? null;

        return [
            'title' => $data['title'] ?? null, 'when' => match ($day) {
                null => 'none', $today->toDateString() => 'today', $today->addDay()->toDateString() => 'tomorrow', default => 'date',
            },
            'day' => $day, 'time' => $data['time'] ?? null, 'remind' => $data['remind'] ?? null, 'repeat' => $rule['freq'] ?? 'none', 'every' => $rule['interval'] ?? 1, 'days' => $rule['by_weekday'] ?? [],
            'important' => $data['important'] ?? false, 'list' => $data['list'] ?? null, 'words' => $data['words'] ?? null, 'steps' => $data['steps'] ?? null,
        ];
    }

    /** @return array<string, string> */
    public static function attributes(string $at = ''): array
    {
        $names = (array) __('my_tasks.fields');

        return array_combine(array_map(fn (string $f) => $at.$f, array_keys($names)), $names);
    }

    /** @return array<string, string> */
    public static function messages(string $at = ''): array
    {
        return [$at.'title.required' => __('my_tasks.errors.title'), $at.'title.max' => __('my_tasks.errors.title_long', ['n' => Display::number(TaskSettings::get('title_max'))]),
            $at.'day.required_if' => __('my_tasks.errors.day'), $at.'time.regex' => __('my_tasks.errors.time')];
    }
}
