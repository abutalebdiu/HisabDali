<?php

namespace App\Modules\HotelAgents\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\HotelAgents\Models\HotelAgent;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Display;
use Symfony\Component\HttpFoundation\Response;

/** M69.05 The statement of an agent on the page, on paper and in Excel. No name of a guest. Reads only. Added by hand (batch 41). */
final class AgentReport
{
    public const REPORT = 'service.hotel.agents';

    /** @return list<array<string, mixed>> */
    public static function columns(): array
    {
        return array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('hotel_agents.statement.'.$k), 'money' => $money = in_array($k, ['sum', 'change', 'left'], true), 'align' => $money ? 'right' : 'left'], ['day', 'what', 'code', 'number', 'sum', 'change', 'left']);
    }

    /** With what stood before on top. @param array<string, mixed> $statement of AgentBook::statement() @return list<array<string, string>> */
    public static function rows(array $statement): array
    {
        $none = ['day' => '', 'what' => '', 'code' => '', 'number' => '', 'sum' => '', 'change' => '', 'left' => ''];

        return [['day' => (string) __('hotel_agents.statement.before'), 'left' => Money::signed($statement['before'])] + $none,
            ...array_map(fn (array $r) => ['day' => Fmt::date($r['day']), 'what' => $r['what'], 'code' => Display::digits($r['code']), 'number' => $r['number'], 'sum' => Money::show($r['sum']), 'change' => $r['change'] === 0 ? '' : Money::signed($r['change']), 'left' => Money::signed($r['left'])], $statement['rows'])];
    }

    /** @param array<string, mixed> $statement @return array<string, string> */
    public static function after(array $statement): array
    {
        return ['day' => (string) __('hotel_agents.statement.after'), 'what' => '', 'code' => '', 'number' => '', 'sum' => '', 'change' => '', 'left' => Money::signed($statement['after'])];
    }

    /** @param array<string, mixed> $statement */
    public static function respond(Business $b, User $user, array $entry, ReportPeriod $period, HotelAgent $agent, array $statement, string $format): Response
    {
        return ReportExport::respond($b, $user, $entry, $period, self::columns(), self::rows($statement), self::after($statement), $format, true, [(string) __('hotel_agents.singular') => $agent->label()]);
    }
}
