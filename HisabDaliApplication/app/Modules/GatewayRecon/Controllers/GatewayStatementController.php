<?php

namespace App\Modules\GatewayRecon\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GatewayRecon\Models\GatewayStatement;
use App\Modules\GatewayRecon\Models\GatewayStatementLine;
use App\Modules\GatewayRecon\Requests\StatementRequest;
use App\Modules\GatewayRecon\Support\GatewayStatements;
use App\Modules\GatewayRecon\Support\StatementException;
use App\Modules\OnlinePayments\Support\Gateways;
use App\Modules\SellerPayouts\Requests\PayoutNoteRequest;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M18.06 Statements of the payment companies against ours (/admin/gateway_statements). Added by hand (batch 16). */
class GatewayStatementController extends Controller
{
    public function index(): View
    {
        return view('gateway_recon::index', [
            'statements' => GatewayStatement::query()->withCount(['lines', 'lines as problems_count' => fn ($q) => $q->where('result', '!=', GatewayStatementLine::OK)->whereNull('note')])->orderByDesc('to_on')->orderByDesc('created_at')->paginate(25),
            'gateways' => collect(Gateways::keys())->mapWithKeys(fn ($k) => [$k => Gateways::row($k)->label()])->all(),
        ]);
    }

    public function store(StatementRequest $request): RedirectResponse
    {
        try {
            $row = GatewayStatements::make($request->validated('gateway'), $request->validated('from_on'), $request->validated('to_on'), $request->file('file'), $request->columns(), $request->user('admin')?->getKey());
        } catch (StatementException $e) {
            return redirect()->route('admin.gateway_statements.index')->withInput($request->except('file'))->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route('admin.gateway_statements.show', $row->getKey())->with('success', __('gateway_statement.done.made'));
    }

    public function show(Request $request, string $statement): View
    {
        $row = GatewayStatement::query()->with('closer')->findOrFail($statement);
        $show = $request->query('show') === 'all' ? 'all' : 'problems';

        return view('gateway_recon::show', [
            'statement' => $row, 'sums' => $row->isOpen() ? GatewayStatements::sums($row) : (array) $row->sheet, 'missing' => GatewayStatements::missing($row), 'show' => $show,
            'lines' => $row->lines()->when($show === 'problems', fn ($q) => $q->where('result', '!=', GatewayStatementLine::OK))->with(['payment', 'refund.payment', 'payout', 'dealPayout.deal'])->paginate(100)->withQueryString(),
        ]);
    }

    public function look(string $statement): RedirectResponse
    {
        return $this->act($statement, 'looked', fn (GatewayStatement $s) => GatewayStatements::look($s));
    }

    public function note(PayoutNoteRequest $request, string $statement, string $line): RedirectResponse
    {
        return $this->act($statement, 'noted', fn (GatewayStatement $s) => GatewayStatements::note($s, $line, (string) $request->validated('note'), $request->user('admin')?->getKey()));
    }

    public function close(Request $request, string $statement): RedirectResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']], [], ['note' => __('gateway_statement.fields.note')])['note'] ?? null;

        return $this->act($statement, 'closed', fn (GatewayStatement $s) => GatewayStatements::close($s, $note, $request->user('admin')?->getKey()));
    }

    public function destroy(PayoutNoteRequest $request, string $statement): RedirectResponse
    {
        try {
            GatewayStatements::remove(GatewayStatement::query()->findOrFail($statement), (string) $request->validated('note'), $request->user('admin')?->getKey());
        } catch (StatementException $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.gateway_statements.index')->with('success', __('gateway_statement.done.removed'));
    }

    private function act(string $id, string $done, Closure $step): RedirectResponse
    {
        $to = redirect()->route('admin.gateway_statements.show', $id);

        try {
            $step(GatewayStatement::query()->findOrFail($id));
        } catch (StatementException $e) {
            return $to->withInput()->with('error', $e->userMessage());
        }

        return $to->with('success', __('gateway_statement.done.'.$done));
    }
}
