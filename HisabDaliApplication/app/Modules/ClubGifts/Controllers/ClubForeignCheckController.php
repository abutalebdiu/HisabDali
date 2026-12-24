<?php

namespace App\Modules\ClubGifts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Modules\ClubGifts\Models\ClubForeignCheck;
use App\Modules\ClubGifts\Models\ClubForeignPaper;
use App\Modules\ClubGifts\Requests\ForeignCheckRequest;
use App\Modules\ClubGifts\Support\ForeignChecks;
use App\Modules\ClubPeople\Support\ClubException;
use App\Support\Access\Access;
use App\Support\FieldRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** M51.02 /admin/club_foreign: the legal opinion without which no club writes down money from abroad. No donor and no sum is shown here. Added by hand (batch 31). */
class ClubForeignCheckController extends Controller
{
    public function index(): View
    {
        return view('club_gifts::admin.index', ['check' => ForeignChecks::current()?->load('opener:id,name'), 'past' => ClubForeignCheck::query()->whereNotNull('shut_at')->with(['opener:id,name', 'shutter:id,name'])->latest()->limit(20)->get(), 'may' => Access::allows('admin.club_foreign.update'),
            'clubs' => Business::query()->whereHas('modules', fn ($q) => $q->where('module', 'M51')->where('enabled', true))->count(), 'registered' => ClubForeignPaper::query()->withoutGlobalScope('business')->running()->count()]);
    }

    public function open(ForeignCheckRequest $request): RedirectResponse
    {
        return $this->trying(fn () => ForeignChecks::open($request->validated(), self::admin()), 'opened');
    }

    public function shut(Request $request, string $check): RedirectResponse
    {
        $row = ClubForeignCheck::query()->findOrFail($check);
        $reason = $request->validate(['reason' => ['required', ...FieldRules::shortText(500), 'min:5']], attributes: ['reason' => __('club_foreign.fields.reason')])['reason'];

        return $this->trying(fn () => ForeignChecks::shut($row, $reason, self::admin()), 'shut');
    }

    private static function admin(): User
    {
        $user = Auth::guard('admin')->user();
        assert($user instanceof User);

        return $user;
    }

    /** @param Closure(): ClubForeignCheck $do */
    private function trying(Closure $do, string $done): RedirectResponse
    {
        $to = redirect()->route('admin.club_foreign.index');

        try {
            $do();
        } catch (ClubException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }

        return $to->with('success', __('club_foreign.done.'.$done));
    }
}
