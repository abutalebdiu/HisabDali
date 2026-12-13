<?php

namespace App\Modules\Help\Support;

/**
 * M01.07 admin permission keys, in one place. The SRS names four new keys
 * (Part 5a §7): admin.help.view, admin.help.update, admin.feedback.view and
 * admin.feedback.update. PlatformRoles does not have them yet, so each one
 * maps to the nearest existing key below (batch 6 report, SHARED CHANGES);
 * once the lead adds them, change the values here and nothing else.
 */
final class HelpKeys
{
    /** admin.help.view (Super, Support, Content) → admin.content.update (Super, Content). */
    public const ARTICLE_VIEW = 'admin.content.update';

    /** admin.help.update (Super, Content). */
    public const ARTICLE_UPDATE = 'admin.content.update';

    /** admin.feedback.view (Super, Support, Content) → admin.user.view (Super, Operations, Support). */
    public const FEEDBACK_VIEW = 'admin.user.view';

    /** admin.feedback.update (Super, Support) → admin.user.view until the key exists. */
    public const FEEDBACK_UPDATE = 'admin.user.view';

    /** M24.02 full number (step-up, reason, audit) lives on the admin user page. */
    public const REVEAL_MOBILE = 'admin.user.reveal_mobile';
}
