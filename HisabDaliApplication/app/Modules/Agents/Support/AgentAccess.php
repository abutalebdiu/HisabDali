<?php

namespace App\Modules\Agents\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Agents\Models\AgentJob;
use App\Modules\Agents\Models\DeliveryAgent;

/**
 * M19.05 Who sees the agents' pages. With the service off nobody does, only
 * agents and sellers who still have something to bring to an end. Added by
 * hand (batch 17).
 */
final class AgentAccess
{
    /** The signed-in agent, or a 404; approved once, not somebody who still waits. */
    public static function mine(?User $user): DeliveryAgent
    {
        $agent = Agents::of($user);
        abort_if($agent === null || in_array($agent->state, [DeliveryAgent::WAITING, DeliveryAgent::REFUSED], true) || (! AgentSettings::on() && ! Agents::hasWork($agent)), 404);

        return $agent;
    }

    public static function inPanel(Business $business): bool
    {
        return AgentSettings::on() || AgentJob::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->exists();
    }

    /** For the link on the account page: apply, the state of the application, or the work. */
    public static function link(?User $user): ?string
    {
        $agent = Agents::of($user);

        return match (true) {
            $agent !== null && Agents::hasWork($agent) => 'work',
            ! AgentSettings::on() => null,
            $agent === null => 'apply',
            in_array($agent->state, [DeliveryAgent::WAITING, DeliveryAgent::REFUSED], true) => 'applied',
            default => 'work',
        };
    }
}
