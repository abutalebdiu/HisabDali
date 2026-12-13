<?php

namespace App\Modules\Ai\Support;

/**
 * Permission keys of the AI pages (M36.01, M36.07), in one place. Added by hand.
 *
 * Admin: the SRS keys admin.ai.view (Super, Rollout, Finance),
 * admin.ai_prompt.activate (Super, Rollout), admin.ai_limit.update (Super)
 * and admin.ai_cost.update (Super, Finance) are not in
 * App\Support\Access\PlatformRoles yet, so the nearest existing keys stand in
 * (see the batch report, new admin keys). When the lead adds them, only the
 * constants below change; routes and views read them from here.
 *
 * Business: ai.assistant.usage.view and ai.assistant.usage.view_members
 * (M36.07 §7), asked for in the batch report (Permissions::rows()).
 */
final class AiKeys
{
    /** Stand-in for admin.ai.view: admin.settings.view (Super, Operations, Rollout, Finance). */
    public const VIEW = 'admin.settings.view';

    /** Stand-in for admin.ai_prompt.activate (and adding draft versions): admin.module.update (Super, Rollout). */
    public const PROMPT_UPDATE = 'admin.module.update';

    /** Stand-in for admin.ai_limit.update (Super): admin.settings.update. */
    public const LIMIT_UPDATE = 'admin.settings.update';

    /** Stand-in for admin.setting.update and admin.ai_cost.update: admin.settings.update (Super). */
    public const SETTINGS_UPDATE = 'admin.settings.update';

    /** Business: see this month's AI use and limit. */
    public const USAGE_VIEW = 'ai.assistant.usage.view';

    /** Business: see AI use per member. */
    public const USAGE_MEMBERS = 'ai.assistant.usage.view_members';
}
