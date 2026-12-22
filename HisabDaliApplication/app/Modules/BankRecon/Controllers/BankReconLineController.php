<?php

namespace App\Modules\BankRecon\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BankRecon\Models\BankRecon;
use App\Modules\BankRecon\Models\BankReconLine;
use App\Modules\BankRecon\Models\BankReconMatch;
use App\Modules\BankRecon\Requests\ReconColumnsRequest;
use App\Modules\BankRecon\Requests\ReconLineRequest;
use App\Modules\BankRecon\Requests\ReconPickRequest;
use App\Modules\BankRecon\Support\ReconException;
use App\Modules\BankRecon\Support\Recons;
use App\Modules\BankRecon\Support\ReconSettings;
use App\Modules\BankRecon\Support\StatementReader;
use App\Modules\Imports\Support\ImportException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M13.16 The lines of a statement (from a file with the columns chosen, or
 * typed), what is matched with what, and entries for charges and interest.
 * Added by hand (batch 15).
 */
class BankReconLineController extends Controller
{
    public function upload(Request $request, BankRecon $bankRecon): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'extensions:csv,xlsx', 'max:'.(int) ReconSettings::get('max_kb')]], [
            'file.required' => __('bank_recons.errors.file'), 'file.extensions' => __('imports.errors.bad_type'),
            'file.max' => __('imports.errors.too_large', ['max' => Display::number((int) ReconSettings::get('max_kb'))]),
        ]);

        try {
            Recons::stage($bankRecon, $request->file('file'));
        } catch (ImportException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        } catch (ReconException $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('panel.bank_recon.columns', $bankRecon);
    }

    public function columns(Request $request, BankRecon $bankRecon): View|RedirectResponse
    {
        if ($bankRecon->staged === null) {
            return redirect()->route('panel.bank_recon.show', $bankRecon);
        }

        $rows = Recons::staged($bankRecon);
        $header = (int) $request->query('header', (string) $bankRecon->staged['header']);
        $header = isset($rows[$header]) ? $header : (int) array_key_first($rows);

        return view('bank_recon::bank_recons.columns', [
            'recon' => $bankRecon->load('account'),
            'rows' => array_slice($rows, 0, (int) ReconSettings::get('header_rows'), true),
            'header' => $header,
            'map' => $header === (int) $bankRecon->staged['header'] ? (array) $bankRecon->staged['map'] : StatementReader::mapOf($rows[$header]),
            'sample' => array_slice(array_filter($rows, fn ($no) => $no >= $header, ARRAY_FILTER_USE_KEY), 0, (int) ReconSettings::get('sample_rows'), true),
            'count' => count(array_filter(array_keys($rows), fn ($no) => $no > $header)),
        ]);
    }

    public function read(ReconColumnsRequest $request, BankRecon $bankRecon): RedirectResponse
    {
        try {
            $done = Recons::read($bankRecon, (int) $request->validated('header'), $request->map());
        } catch (ReconException $e) {
            return back()->withInput()->withErrors(['map' => $e->userMessage()]);
        }

        $n = array_map(fn (int $v) => Display::number($v), $done);

        return redirect()->route('panel.bank_recon.show', $bankRecon)->with('success',
            __('bank_recons.done.read', ['count' => $n['added']]).($done['left'] > 0 ? ' '.__('bank_recons.done.left', ['count' => $n['left']]) : '').($done['doubles'] > 0 ? ' '.__('bank_recons.done.doubles', ['count' => $n['doubles']]) : ''));
    }

    public function drop(BankRecon $bankRecon): RedirectResponse
    {
        return $this->act($bankRecon, fn () => Recons::unstage($bankRecon) ? __('bank_recons.done.dropped') : '');
    }

    public function store(ReconLineRequest $request, BankRecon $bankRecon): RedirectResponse
    {
        return $this->act($bankRecon, fn () => __(Recons::addLine($bankRecon, $request->line()) ? 'bank_recons.done.line_double' : 'bank_recons.done.line'), 'add_line');
    }

    public function destroy(BankRecon $bankRecon, BankReconLine $line): RedirectResponse
    {
        return $this->act($bankRecon, function () use ($bankRecon, $line) {
            Recons::removeLine($bankRecon, $line);

            return __('bank_recons.done.line_removed');
        });
    }

    public function keep(BankRecon $bankRecon, BankReconLine $line): RedirectResponse
    {
        return $this->act($bankRecon, function () use ($bankRecon, $line) {
            Recons::keepDouble($bankRecon, $line);

            return __('bank_recons.done.kept');
        });
    }

    /** The proposals the person ticked. */
    public function suggested(ReconPickRequest $request, BankRecon $bankRecon): RedirectResponse
    {
        return $this->act($bankRecon, function () use ($request, $bankRecon) {
            $pairs = $request->pairs();

            if ($pairs === []) {
                throw new ReconException('nothing_ticked');
            }

            return __('bank_recons.done.matched', ['count' => Display::number(Recons::match($bankRecon, $pairs, BankReconMatch::SUGGESTED, $request->user()?->getKey()))]);
        });
    }

    /** Lines and entries picked by hand on both sides. */
    public function byHand(ReconPickRequest $request, BankRecon $bankRecon): RedirectResponse
    {
        return $this->act($bankRecon, function () use ($request, $bankRecon) {
            Recons::match($bankRecon, [['bank' => $request->ids('line_ids'), 'books' => $request->ids('entry_ids')]], BankReconMatch::HAND, $request->user()?->getKey());

            return __('bank_recons.done.matched', ['count' => Display::number(1)]);
        }, 'left');
    }

    public function undo(BankRecon $bankRecon, string $match): RedirectResponse
    {
        return $this->act($bankRecon, function () use ($bankRecon, $match) {
            Recons::undo($bankRecon, $match);

            return __('bank_recons.done.undone');
        });
    }

    /** Charges, interest: one entry for each ticked line. */
    public function entries(ReconPickRequest $request, BankRecon $bankRecon): RedirectResponse
    {
        return $this->act($bankRecon, function () use ($request, $bankRecon) {
            $ids = $request->ids('line_ids');
            $type = Recons::entryType(BankReconLine::query()->whereKey($ids)->get());
            $made = Recons::writeEntries(CurrentBusiness::get(), $bankRecon, $ids, (string) $request->input('category_id.'.($type ?? 'expense')), $request->user()?->getKey());

            return __('bank_recons.done.entries', ['count' => Display::number($made)]);
        }, 'left');
    }

    /** @param Closure(): string $do gives what to tell */
    private function act(BankRecon $recon, Closure $do, string $part = ''): RedirectResponse
    {
        $to = redirect()->to(route('panel.bank_recon.show', $recon).($part === '' ? '' : '#'.$part));

        try {
            return $to->with('success', $do());
        } catch (ReconException $e) {
            return $to->withInput()->with('error', $e->userMessage());
        } catch (VoucherException $e) {
            return $to->withInput()->with('error', $e->getMessage());
        } catch (PostingException $e) {
            return $to->withInput()->with('error', $e->message());
        }
    }
}
