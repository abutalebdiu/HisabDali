<?php

namespace App\Modules\AuditLog\Support;

use App\Models\AuditLog;
use App\Support\BanglaInput;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * The audit log's filters (SRS M02.05 §2), read from the query string for
 * both the admin page and the business page:
 *  - from / to (Dhaka days): last 7 days by default, at most 366 days at a
 *    time (MSG-M02.05-04); a bad or reversed range falls back to the default;
 *  - group: kind of event (AuditLog::GROUPS);
 *  - event: one event key from the list in lang audit_log.events;
 *  - q: words in the summary, the person's name, the record or the key.
 * The admin page adds "who" (admin, business or system) and one business;
 * the business page adds one member.
 */
class AuditFilters
{
    public function __construct(
        public string $from,
        public string $to,
        public ?string $group,
        public ?string $event,
        public string $search,
        public ?string $error,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $tz = 'Asia/Dhaka';
        $days = (int) config('hisabdali.audit.default_days', 7);
        $max = (int) config('hisabdali.audit.max_range_days', 366);
        $today = Carbon::now($tz)->toDateString();
        $defaultFrom = Carbon::now($tz)->subDays($days - 1)->toDateString();

        $from = self::date($request->query('from')) ?? $defaultFrom;
        $to = self::date($request->query('to')) ?? $today;
        $error = null;

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        if (Carbon::parse($from, $tz)->diffInDays(Carbon::parse($to, $tz)) + 1 > $max) {
            $error = 'audit_log.range_too_long';
            [$from, $to] = [$defaultFrom, $today];
        }

        $group = array_key_exists((string) $request->query('group'), AuditLog::GROUPS) ? (string) $request->query('group') : null;
        $event = in_array($request->query('event'), self::eventKeys(), true) ? (string) $request->query('event') : null;
        $search = Str::limit((string) BanglaInput::text((string) $request->query('q', '')), 100, '');

        return new self($from, $to, $group, $event, $search, $error);
    }

    /** Apply the shared filters to a query. */
    public function apply(Builder $query): Builder
    {
        return $query
            ->between($this->from, $this->to)
            ->inGroup($this->group)
            ->when($this->event, fn ($q) => $q->where('event', $this->event))
            ->search($this->search);
    }

    /** Event keys that have a label, for the "কাজ" drop-down. @return list<string> */
    public static function eventKeys(): array
    {
        $events = __('audit_log.events');

        return is_array($events) ? array_keys(Arr::dot($events)) : [];
    }

    /** Event key => label in the page language. */
    public static function eventOptions(): array
    {
        $events = __('audit_log.events');

        return is_array($events) ? Arr::dot($events) : [];
    }

    /** Query values to keep in links (pages, tabs). */
    public function query(): array
    {
        return array_filter([
            'from' => $this->from,
            'to' => $this->to,
            'group' => $this->group,
            'event' => $this->event,
            'q' => $this->search ?: null,
        ]);
    }

    /** "2026-12-09" or "০৯-১২-২০২৬" style input to Y-m-d, or null. */
    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $value = (string) BanglaInput::digits(trim($value));

        foreach (['Y-m-d', 'd-m-Y', 'd/m/Y'] as $format) {
            $date = \DateTime::createFromFormat('!'.$format, $value);

            if ($date && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }
}
