<?php

namespace App\Modules\FamilyRemits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Family\Controllers\FamilyPages;
use App\Modules\Family\Support\Family;
use App\Modules\Family\Support\FamilyRights;
use App\Modules\FamilyRemits\Models\FamilyRemit;
use App\Modules\FamilyRemits\Support\RemitBook;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M53.04 Money from abroad of a time by sender, month, way and heading, and the papers for who sent it. Added by hand (batch 33). */
class FamilyRemitReportController extends Controller
{
    use FamilyPages;

    public function index(Request $request): View
    {
        self::sees();
        [$from, $until, $sender] = self::asked($request);

        return view('family_remits::report', ['made' => RemitBook::report(self::business(), $from, $until, $sender), 'from' => $from, 'until' => $until, 'sender' => $sender, 'today' => Family::today(),
            'with' => array_filter(['from' => $from, 'until' => $until, 'sender' => $sender])]);
    }

    public function paper(Request $request): Response
    {
        return $this->all($request, 'pdf');
    }

    public function export(Request $request): Response
    {
        return $this->all($request, 'xlsx');
    }

    public function onePaper(Request $request, FamilyRemit $familyRemit): Response
    {
        return $this->one($request, $familyRemit, 'pdf');
    }

    public function oneExport(Request $request, FamilyRemit $familyRemit): Response
    {
        return $this->one($request, $familyRemit, 'xlsx');
    }

    // ------------------------------------------------------------- inside

    private function all(Request $request, string $format): Response
    {
        self::sees();
        [$from, $until, $sender] = self::asked($request);

        return RemitBook::reportPaper(self::business(), $request->user(), $from, $until, $sender, $format);
    }

    private function one(Request $request, FamilyRemit $remit, string $format): Response
    {
        self::sees();
        abort_unless($remit->voucher->isPosted(), 404);

        return RemitBook::paper(self::business(), $request->user(), $remit->load(['member', 'party']), $request->boolean('words'), $format);
    }

    /** Days of the address, else this year; a sender as FamilyRemit::senderKey() says it. @return array{0: string, 1: string, 2: ?string} */
    private static function asked(Request $request): array
    {
        $today = CarbonImmutable::parse(Family::today());
        $day = fn (string $k, string $else) => is_string($said = $request->query($k)) && preg_match('/^20\d\d-\d\d-\d\d$/', $said) === 1 && strtotime($said) !== false ? CarbonImmutable::parse($said)->toDateString() : $else;
        [$from, $until] = [$day('from', $today->startOfYear()->toDateString()), $day('until', $today->toDateString())];
        $sender = $request->query('sender');

        return [min($from, $until), max($from, $until), is_string($sender) && preg_match('/^[mp]:[0-9a-f-]{36}$/', $sender) === 1 ? $sender : null];
    }

    private static function sees(): void
    {
        abort_unless(FamilyRights::mine()->seesAll(), 403);
    }
}
