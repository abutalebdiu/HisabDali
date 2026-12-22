<?php

namespace App\Modules\QrCodes\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Requests\QrSettingsRequest;
use App\Modules\QrCodes\Requests\QrStopRequest;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrException;
use App\Modules\QrCodes\Support\QrPage;
use App\Modules\QrCodes\Support\QrScans;
use App\Modules\QrCodes\Support\QrSettings;
use App\Modules\QrCodes\Support\QrSheet;
use App\Modules\QrCodes\Support\QrSubjects;
use App\Support\BanglaInput;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M35.02 HisabDali looks a code up (number, link or business) and stops one that misleads people; sticker sizes. Only what the public page shows is seen here. Added by hand (batch 18). */
class AdminQrCodeController extends Controller
{
    public const TABS = ['all', 'stopped'];

    public function index(Request $request): View
    {
        $tab = in_array($request->query('status'), self::TABS, true) ? (string) $request->query('status') : 'all';
        $search = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 200);
        $all = fn (): Builder => QrCode::withoutGlobalScope('business');
        $codes = $this->search($all(), $search)->when($tab === 'stopped', fn (Builder $q) => $q->whereNotNull('stopped_at'))
            ->with('business')->orderByDesc('created_at')->orderBy('id')->paginate((int) QrSettings::get('per_page'))->withQueryString();

        return view('qr_codes::admin.index', [
            'codes' => $codes, 'labels' => QrSubjects::labels($codes->getCollection()), 'sums' => QrScans::sums(array_map(strval(...), $codes->modelKeys())),
            'tab' => $tab, 'search' => $search, 'counts' => ['all' => $all()->count(), 'stopped' => $all()->whereNotNull('stopped_at')->count()],
        ]);
    }

    public function show(string $code): View
    {
        $code = $this->find($code)->load(['business', 'stopper']);
        $id = (string) $code->getKey();

        return view('qr_codes::admin.show', ['code' => $code, 'why' => QrPage::why($code), 'page' => QrPage::of($code), 'sum' => QrScans::sums([$id])[$id]]);
    }

    public function stop(QrStopRequest $request, string $code): RedirectResponse
    {
        return $this->act($code, fn (QrCode $row) => QrCodes::stop($row, (string) $request->validated('reason'), (string) $request->user('admin')->getKey()), 'stopped');
    }

    public function resume(string $code): RedirectResponse
    {
        return $this->act($code, fn (QrCode $row) => QrCodes::resume($row), 'resumed');
    }

    public function settings(): View
    {
        return view('qr_codes::admin.settings', ['settings' => QrSettings::all(), 'defaults' => QrSettings::defaults(),
            'layouts' => collect(QrSheet::SIZES)->mapWithKeys(fn (string $size) => [$size => QrSheet::layout($size)])->all()]);
    }

    public function saveSettings(QrSettingsRequest $request): RedirectResponse
    {
        QrSettings::save($request->values());

        return redirect()->route('admin.qr_codes.settings')->with('success', __('qr_codes.done.settings'));
    }

    /** By number (Bangla digits too), by the link in the picture, or by the business's name. */
    private function search(Builder $query, string $term): Builder
    {
        if ($term === '') {
            return $query;
        }

        $digits = (string) preg_replace('/[\s\-]+/u', '', (string) BanglaInput::digits($term));

        if (preg_match('/^\d{4,12}$/', $digits) === 1) {
            return $query->where('number', 'like', '%'.$digits.'%');
        }

        if (preg_match('~/q/([a-z0-9]{12,40})~', $term, $found) === 1) {
            return $query->where('token', $found[1]);
        }

        return $query->whereIn('business_id', Business::query()->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($term), '%_\\').'%'])->select('id'));
    }

    private function find(string $id): QrCode
    {
        return QrCode::withoutGlobalScope('business')->findOrFail($id);
    }

    /** @param Closure(QrCode): mixed $do */
    private function act(string $id, Closure $do, string $done): RedirectResponse
    {
        try {
            $do($this->find($id));
        } catch (QrException $e) {
            return redirect()->route('admin.qr_codes.show', $id)->with('error', $e->userMessage());
        }

        return redirect()->route('admin.qr_codes.show', $id)->with('success', __('qr_codes.done.'.$done));
    }
}
