<?php

namespace App\Modules\Agents\Support;

use App\Models\Business;
use App\Models\PlatformAdmin;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Models\AgentSettlement;
use App\Modules\Agents\Models\DeliveryAgent;
use App\Modules\Notifications\Support\Notify;
use App\Support\Access\PlatformRoles;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M19.05 to M19.07 Who hears of what: the agent (agent.for_agent), the
 * seller's people (agent.for_seller) and the admins who decide about agents
 * (agent.for_support). Words: lang agent_jobs.notice.*. A buyer's name,
 * mobile or address is never in a notice. One that fails never undoes the
 * step. Added by hand (batch 17).
 */
final class AgentNotices
{
    /** @param array<string, string> $values */
    public static function agent(DeliveryAgent $agent, string $key, string $subject = '', array $values = [], ?string $url = null): void
    {
        self::send(null, [(string) $agent->user_id], 'agent.for_agent', 'agent.'.$key, $subject === '' ? (string) $agent->getKey() : $subject, ['agent' => $agent->number] + $values, $url ?? route('agent.home', absolute: false));
    }

    public static function job(AgentJob $job, DeliveryAgent $agent, string $key, array $values = []): void
    {
        self::agent($agent, $key, ':'.$job->getKey(), ['number' => (string) $job->order?->number] + $values, route('agent.jobs.show', $job, absolute: false));
    }

    /** @param array<string, string> $values */
    public static function seller(AgentJob $job, string $key, array $values = []): void
    {
        self::send(self::business($job->business_id), null, 'agent.for_seller', 'seller.'.$key, $job->getKey(),
            ['number' => (string) $job->order?->number, 'agent' => (string) $job->agent?->carrierName()] + $values, route('panel.seller_orders.show', $job->seller_order_id, absolute: false));
    }

    /** @param array<string, string> $values */
    public static function money(AgentSettlement $row, string $side, string $key, array $values = []): void
    {
        $agent = $row->agent()->first();
        $values = ['number' => $row->number, 'agent' => (string) $agent?->carrierName(), 'seller' => (string) self::business($row->business_id)?->name] + $values;
        $side === 'agent' ? self::agent($agent, $key, ':'.$row->getKey(), $values, route('agent.money', absolute: false))
            : self::send(self::business($row->business_id), null, 'agent.for_seller', 'seller.'.$key, $row->getKey(), $values, route('panel.agent_money.show', $row, absolute: false));
    }

    public static function support(DeliveryAgent $agent, string $key, string $subject = '', array $values = []): void
    {
        $roles = PlatformRoles::rolesFor('admin.agent.decide');
        $admins = PlatformAdmin::query()->where('status', PlatformAdmin::ACTIVE)->get(['user_id', 'roles'])
            ->filter(fn (PlatformAdmin $a) => array_intersect((array) $a->roles, $roles) !== [])->map(fn (PlatformAdmin $a) => (string) $a->user_id)->values()->all();
        self::send(null, $admins, 'agent.for_support', 'support.'.$key, $agent->getKey().$subject, ['agent' => $agent->number] + $values, route('admin.delivery_agents.show', $agent, absolute: false));
    }

    private static function business(string $id): ?Business
    {
        return Business::query()->find($id);
    }

    /** @param list<string>|null $userIds @param array<string, string> $values */
    private static function send(?Business $business, ?array $userIds, string $type, string $key, string $subject, array $values, string $url): void
    {
        if ($business === null && ($userIds === null || $userIds === [])) {
            return;
        }

        $texts = [];
        foreach (['bn', 'en'] as $locale) {
            foreach (['title', 'body'] as $part) {
                $texts[$part][$locale] = strtr((string) __('agent_jobs.notice.'.$key.'.'.$part, $values, $locale), '{}', '()');
            }
        }

        try {
            Notify::send($business, $userIds, $type, $texts + ['_dedupe' => mb_substr($key.':'.$subject, 0, 80)], $url);
        } catch (Throwable $e) {
            Log::warning('agents.notice failed', ['type' => $type, 'key' => $key, 'error' => $e->getMessage()]);
        }
    }
}
