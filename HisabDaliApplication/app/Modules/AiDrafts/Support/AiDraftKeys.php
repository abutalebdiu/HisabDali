<?php

namespace App\Modules\AiDrafts\Support;

/**
 * Permission keys of M36.02 and M36.08 in one place.
 *
 * Business keys (SRS M36.02 §7) are used as the SRS names them; their rows
 * for Permissions::rows() are in the batch 7 report (SHARED CHANGES).
 *
 * The platform keys of M36.08 §7 (admin.ai.view, admin.ai_review.update,
 * admin.ai.export) are not in PlatformRoles yet, so each maps to the
 * nearest existing key; once the lead adds them, change the values here
 * and nothing else.
 */
final class AiDraftKeys
{
    /** বলে বা লিখে AI-খসড়া বানানো (Owner, Manager, Data entry). */
    public const ENTRY_CREATE = 'ai.assistant.entry.create';

    /** নিজের AI-খসড়ার তালিকা দেখা. */
    public const ENTRY_VIEW = 'ai.assistant.entry.view';

    /** admin.ai.view (Super, Rollout, Finance) → admin.report.view (Super, Operations, Rollout, Finance). */
    public const QUALITY_VIEW = 'admin.report.view';

    /** admin.ai.export (Super, Finance) → admin.report.view. */
    public const QUALITY_EXPORT = 'admin.report.view';

    /** admin.ai_review.update (Super, Rollout) → admin.module.update (Super, Rollout). */
    public const REVIEW_UPDATE = 'admin.module.update';
}
