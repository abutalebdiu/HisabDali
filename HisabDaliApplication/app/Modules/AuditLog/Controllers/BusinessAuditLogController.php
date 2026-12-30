<?php

namespace App\Modules\AuditLog\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Membership;
use App\Modules\AuditLog\Support\AuditFilters;
use App\Modules\AuditLog\Support\AuditVeil;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M02.05 Audit log for one business (panel, web PG-W21 → অডিট লগ): what
 * the business's people did, newest first (SRS M02.05 §3). The Owner and
 * the Manager can read it (core.business.audit_log.view). Only events with
 * this business's id are shown; user-level events (sign-in, profile) and
 * other businesses' events never are (FR-M02.05-05). An admin's action on
 * the business (suspend, restore) shows as "হিসাবডালি টিম", without the
 * admin's name.
 * Hand-written next to the generated admin page. Export (Owner, CSV, M26.07
 * exports) is not built yet.
 */
class BusinessAuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = AuditFilters::fromRequest($request);
        $members = self::members();
        $actor = array_key_exists((string) $request->query('actor'), $members) ? (string) $request->query('actor') : null;

        $logs = $filters->apply(AuditLog::query())
            ->where('business_id', CurrentBusiness::id())
            ->when($actor, fn ($q) => $q->where('actor_user_id', $actor)->where('actor_type', '!=', 'admin'))
            // Batch 51: a line about a thing the reader may not open names nobody.
            ->tap(fn ($q) => AuditVeil::search($q, $filters->search))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->simplePaginate(config('hisabdali.audit.per_page', 25))
            ->withQueryString();
        AuditVeil::draw($logs->getCollection());

        return view('audit_log::panel_audit_log.index', [
            'logs' => $logs,
            'filters' => $filters,
            'actor' => $actor,
            'members' => $members,
            'groups' => array_keys(AuditLog::GROUPS),
        ]);
    }

    public function show(string $auditLog): View
    {
        abort_unless(ctype_digit($auditLog), 404);

        // Only this business's own events, never another's (M02.04, FR-M02.05-05).
        $log = AuditLog::query()->where('business_id', CurrentBusiness::id())->findOrFail((int) $auditLog);
        AuditVeil::draw([$log]);

        return view('audit_log::panel_audit_log.show', ['log' => $log]);
    }

    /**
     * Current and former members with an account, for "কে করেছেন" (SRS:
     * a current or former member). user id => name.
     *
     * @return array<string, string>
     */
    private static function members(): array
    {
        return Membership::query()
            ->whereNotNull('user_id')
            ->orderBy('name')
            ->pluck('name', 'user_id')
            ->all();
    }
}
