<?php

namespace App\Modules\QrCodes\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Requests\QrMakeRequest;
use App\Modules\QrCodes\Requests\QrPrintRequest;
use App\Modules\QrCodes\Requests\QrShowRequest;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrCodes\Support\QrConsents;
use App\Modules\QrCodes\Support\QrException;
use App\Modules\QrCodes\Support\QrFields;
use App\Modules\QrCodes\Support\QrMatrix;
use App\Modules\QrCodes\Support\QrPage;
use App\Modules\QrCodes\Support\QrScans;
use App\Modules\QrCodes\Support\QrSettings;
use App\Modules\QrCodes\Support\QrSheet;
use App\Modules\QrCodes\Support\QrSubjects;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** M35.01, M35.02 The business's QR codes: list and figures, making, what the page shows with a live look, off, on, new, and the sticker print. Added by hand (batch 18). */
class QrCodeController extends Controller
{
    public const FILTERS = ['on', 'off', 'replaced'];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $kinds = QrSubjects::kinds();
        $kind = in_array($request->query('kind'), $kinds, true) ? (string) $request->query('kind') : null;
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? (string) $request->query('filter') : null;
        $search = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);

        $codes = QrCode::query()->whereIn('kind', $kind === null ? $kinds : [$kind])
            ->when($filter, fn ($q) => $q->where('state', $filter), fn ($q) => $q->where('state', '!=', QrCode::REPLACED));
        $codes = QrSubjects::search($codes, $search, (string) $business->getKey())->orderByDesc('created_at')->orderBy('id')
            ->paginate((int) QrSettings::get('per_page'))->withQueryString();

        return view('qr_codes::panel.index', [
            'codes' => $codes, 'labels' => QrSubjects::labels($codes->getCollection()), 'sums' => QrScans::sums(array_map(strval(...), $codes->modelKeys())),
            'kinds' => $kinds, 'kind' => $kind, 'filter' => $filter, 'search' => $search, 'recent' => QrScans::ofBusiness((string) $business->getKey()),
            'days' => (int) QrSettings::get('chart_days'),
        ]);
    }

    /** Records without a code: tick and make. */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $kinds = QrSubjects::kinds();
        abort_if($kinds === [], 403);
        $kind = in_array($request->query('kind'), $kinds, true) ? (string) $request->query('kind') : (in_array(QrCode::ASSET, $kinds, true) ? QrCode::ASSET : $kinds[0]);
        $search = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);

        return view('qr_codes::panel.create', [
            'kinds' => $kinds, 'kind' => $kind, 'search' => $search,
            'records' => QrSubjects::without((string) $business->getKey(), $kind, $search)->paginate((int) QrSettings::get('per_page'))->withQueryString(),
        ]);
    }

    public function store(QrMakeRequest $request): RedirectResponse
    {
        $business = CurrentBusiness::get();
        $kind = (string) $request->validated('kind');
        $made = [];

        foreach ((array) $request->validated('subjects') as $id) {
            $record = QrSubjects::find((string) $business->getKey(), $kind, (string) $id);
            abort_if($record === null, 404);

            try {
                $made[] = QrCodes::make($business, $record, (string) $request->user()->getKey());
            } catch (QrException $e) {
                return back()->with('error', $e->userMessage());
            }
        }

        return count($made) === 1
            ? redirect()->route('panel.qr_codes.show', $made[0])->with('success', __('qr_codes.done.made'))
            : redirect()->route('panel.qr_codes.index', ['kind' => $kind])->with('success', __('qr_codes.done.made_many', ['count' => Display::number(count($made))]));
    }

    public function show(QrCode $code): View
    {
        $this->see($code);
        $private = Access::allows('core.qr.contact.update');
        $shows = QrFields::of($code);
        $page = QrPage::of($code, all: true);

        // Somebody who may not switch the owner's number on does not read it here either.
        $page['rows'] = array_map(fn (array $row) => ! $private && ! $row['on'] && in_array($row['key'], QrFields::PRIVATE, true)
            ? array_replace($row, ['value' => '', 'url' => null, 'empty' => true, 'why' => 'private']) : $row, $page['rows']);
        $id = (string) $code->getKey();

        return view('qr_codes::panel.show', [
            'code' => $code->load(['creator', 'replacement']), 'label' => QrSubjects::label(QrSubjects::of($code)), 'page' => $page, 'why' => QrPage::why($code),
            'shows' => $shows, 'mayPrivate' => $private, 'svg' => QrMatrix::svg($code->url(), label: __('qr_codes.picture', ['number' => $code->number])),
            'sum' => QrScans::sums([$id])[$id], 'days' => QrScans::days($code), 'consent' => QrConsents::current((string) $code->business_id),
        ]);
    }

    public function update(QrShowRequest $request, QrCode $code): RedirectResponse
    {
        return $this->act($code, function () use ($request, $code) {
            QrCodes::show($code, $request->boolean('usual') ? null : QrFields::fromForm($code->kind, $request->ticked(), QrFields::of($code), Access::allows('core.qr.contact.update')));

            return 'shows';
        });
    }

    public function off(QrCode $code): RedirectResponse
    {
        return $this->act($code, function () use ($code) {
            QrCodes::off($code);

            return 'off';
        });
    }

    public function on(QrCode $code): RedirectResponse
    {
        return $this->act($code, function () use ($code) {
            QrCodes::on($code);

            return 'on';
        });
    }

    public function renew(Request $request, QrCode $code): RedirectResponse
    {
        $this->see($code);

        try {
            $new = QrCodes::renew($code, (string) $request->user()->getKey());
        } catch (QrException $e) {
            return redirect()->route('panel.qr_codes.show', $code)->with('error', $e->userMessage());
        }

        return redirect()->route('panel.qr_codes.show', $new)->with('success', __('qr_codes.done.renewed'));
    }

    /** The picture alone, for a visiting card or a signboard maker. */
    public function picture(QrCode $code): Response
    {
        $this->see($code);
        abort_unless($code->isCurrent(), 404);

        return response(QrMatrix::svg($code->url(), 60, (string) $code->number), 200, [
            'Content-Type' => 'image/svg+xml', 'Content-Disposition' => 'attachment; filename="qr-'.$code->number.'.svg"',
        ]);
    }

    public function print(QrPrintRequest $request): View|RedirectResponse
    {
        $ids = (array) $request->validated('codes');
        $codes = QrCode::query()->whereIn('id', $ids)->whereIn('kind', QrSubjects::kinds())->get()->sortBy(fn (QrCode $c) => array_search((string) $c->getKey(), $ids, true))->values();
        abort_if($codes->count() !== count($ids), 404);
        $good = $codes->filter(fn (QrCode $c) => QrPage::why($c) === null)->values();

        if ($good->isEmpty()) {
            return redirect()->route('panel.qr_codes.index')->with('error', __('qr_codes.errors.none_on'));
        }

        $words = $request->input('words') === 'en' ? 'en' : 'bn';
        $size = $request->size();

        return view('qr_codes::panel.print', [
            'pages' => QrSheet::pages($good, $size, $request->copies(), $request->skip()), 'layout' => QrSheet::layout($size), 'size' => $size, 'words' => $words,
            'labels' => QrSubjects::labels($good), 'left' => $codes->count() - $good->count(), 'copies' => $request->copies(), 'skip' => $request->skip(), 'ids' => $ids,
            'pictures' => $good->mapWithKeys(fn (QrCode $c) => [(string) $c->getKey() => QrMatrix::svg($c->url(), QrSheet::layout($size)['side'], (string) $c->number)])->all(),
            'business' => CurrentBusiness::get(),
        ]);
    }

    /** @param Closure(): string $do */
    private function act(QrCode $code, Closure $do): RedirectResponse
    {
        $this->see($code);

        try {
            return redirect()->route('panel.qr_codes.show', $code)->with('success', __('qr_codes.done.'.$do()));
        } catch (QrException $e) {
            return redirect()->route('panel.qr_codes.show', $code)->with('error', $e->userMessage());
        }
    }

    private function see(QrCode $code): void
    {
        abort_unless(QrSubjects::maySee($code->kind), 403);
    }
}
