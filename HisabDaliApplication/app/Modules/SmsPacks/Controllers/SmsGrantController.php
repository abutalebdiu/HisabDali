<?php

namespace App\Modules\SmsPacks\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Sms\Support\SmsWallet;
use App\Modules\SmsPacks\Models\SmsGrant;
use App\Modules\SmsPacks\Requests\SmsGrantRequest;
use App\Modules\SmsPacks\Support\SmsPackSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * M24.12 Free SMS grants (SRS §7.9 "Free grant", BR-M24.12-02). Generated
 * by "php artisan hisab:crud sms_grants".
 *
 * Added by hand: no edit and no delete (a grant is a log); the business is
 * found by name or owner mobile and picked from the results; the grant row,
 * SmsWallet::credit (reason "grant", ref the grant) and the audit event
 * platform.billing.sms_grant.created happen in one transaction, so the SMS
 * are on the balance at once or nothing is saved.
 */
class SmsGrantController extends Controller
{
    public function index(Request $request): View
    {
        $search = (string) $request->query('q', '');

        $grants = SmsGrant::query()
            ->with(['business', 'creator'])
            ->search($search)
            ->orderByDesc('created_at')
            ->paginate(config('hisabdali.lists.per_page'))
            ->withQueryString();

        return view('sms_packs::sms_grants.index', [
            'grants' => $grants,
            'search' => $search,
            'total' => (int) SmsGrant::query()->sum('sms_count'),
        ]);
    }

    /** Step 1: find the business (?find=); step 2: the form for one business (?business=). */
    public function create(Request $request): View
    {
        $find = trim((string) $request->query('find', ''));
        $business = null;
        $results = collect();

        $id = $request->query('business');
        if (is_string($id) && preg_match('/^[0-9a-f-]{36}$/i', $id)) {
            $business = Business::query()->where('status', 'active')->find($id);
        }

        if ($business === null && $find !== '') {
            $like = '%'.addcslashes(mb_strtolower($find), '%_\\').'%';
            $digits = preg_replace('/\D/', '', (string) \App\Support\BanglaInput::digits($find));

            $results = Business::query()
                ->with('owner')
                ->where('status', 'active')
                ->where(function ($q) use ($like, $digits) {
                    $q->whereRaw('lower(name) like ?', [$like]);

                    if (strlen((string) $digits) >= 4) {
                        $q->orWhereHas('owner', fn ($o) => $o->where('mobile', 'like', '%'.$digits.'%'));
                    }
                })
                ->orderBy('name')
                ->limit((int) SmsPackSettings::get('business_search_max'))
                ->get();
        }

        return view('sms_packs::sms_grants.create', [
            'business' => $business,
            'balance' => $business ? $this->balance($business) : null,
            'find' => $find,
            'results' => $results,
        ]);
    }

    public function store(SmsGrantRequest $request): RedirectResponse
    {
        $business = $request->business();
        $data = $request->validated();
        $adminId = $request->user('admin')?->getKey();

        $grant = DB::transaction(function () use ($business, $data, $adminId) {
            $grant = new SmsGrant(['business_id' => $business->getKey(), 'sms_count' => (int) $data['sms_count'], 'reason' => $data['reason']]);
            $grant->forceFill(['created_by' => $adminId])->save();

            $balance = SmsWallet::credit($business, (int) $data['sms_count'], 'grant', $grant, $adminId, $data['reason']);
            $grant->forceFill(['balance_after' => $balance])->save();

            Audit::record('platform.billing.sms_grant.created', $grant,
                summary: __('sms_grants.audit.created', ['count' => $grant->sms_count, 'business' => $business->name]),
                meta: ['reason' => $grant->reason, 'sms_count' => $grant->sms_count, 'balance_after' => $balance],
                business: $business);

            return $grant;
        });

        return redirect()
            ->route('admin.sms_grants.show', $grant)
            ->with('success', __('sms_grants.msg.granted', ['count' => Display::number($grant->sms_count), 'business' => $business->name]));
    }

    public function show(SmsGrant $smsGrant): View
    {
        $smsGrant->load(['business', 'creator']);

        return view('sms_packs::sms_grants.show', [
            'grant' => $smsGrant,
            'balance' => $smsGrant->business ? $this->balance($smsGrant->business) : null,
        ]);
    }

    /** The business's SMS balance now, or null until the Sms module is there. */
    private function balance(Business $business): ?int
    {
        return class_exists(SmsWallet::class) ? SmsWallet::balance($business) : null;
    }
}
