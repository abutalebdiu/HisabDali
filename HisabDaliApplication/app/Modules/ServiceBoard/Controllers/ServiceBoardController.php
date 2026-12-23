<?php

namespace App\Modules\ServiceBoard\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\ServiceComplaints;
use App\Modules\ServiceBoard\Models\BoardNote;
use App\Modules\ServiceBoard\Requests\BoardActRequest;
use App\Modules\ServiceBoard\Support\Board;
use App\Modules\ServiceBoard\Support\BoardActs;
use App\Modules\ServiceBoard\Support\BoardRules;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Models\ServiceSms;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use App\Modules\ServiceChanges\Models\ServiceMove;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\ProviderChecks;
use App\Modules\ServiceWarranty\Models\ServiceCompensation;
use App\Support\Access\Access;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * M81.15 /admin/service_board: every booking of a service for HisabDali,
 * what needs a hand first; one booking with everything that happened; and
 * what an admin can do for the two. The mobile is masked and the address
 * left out until somebody gives a reason to see them. Added by hand (batch 23).
 */
class ServiceBoardController extends Controller
{
    public function index(Request $request): View
    {
        $board = Board::read($request);

        return view('service_board::admin.index', [
            'board' => $board,
            'rows' => $board->rows()->paginate((int) BoardRules::get('per_page'))->withQueryString(),
            'counts' => $board->counts(),
            'queues' => self::queues(),
            'kinds' => ServiceCategory::options(),
            'districts' => array_map(SampleCatalog::t(...), Locations::districts()),
        ]);
    }

    public function show(string $number): Response
    {
        return $this->page($this->find($number), false);
    }

    /** The address and the numbers, for this one page view; never kept in the page's address. */
    public function look(BoardActRequest $request, string $number): Response
    {
        $booking = $this->find($number);
        BoardActs::look($booking, $request->reason(), $request->user('admin'));

        return $this->page($booking, true);
    }

    public function note(BoardActRequest $request, string $number): RedirectResponse
    {
        BoardActs::note($this->find($number), $request->reason(), $request->user('admin'));

        return redirect()->route('admin.service_board.show', $number)->with('success', __('service_board.done.note'));
    }

    public function cancel(BoardActRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'cancel', fn () => BoardActs::cancel($number, $request->reason(), $request->user('admin')));
    }

    public function open(BoardActRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'open', fn () => BoardActs::open($number, $request->reason(), $request->user('admin')));
    }

    public function prolong(BoardActRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'prolong', fn () => BoardActs::prolong($number, (int) $request->validated('minutes'), $request->reason(), $request->user('admin')));
    }

    /** What waits next to the bookings, for those who may see it: count and where it is. @return array<string, array{count: int, url: string}> */
    private static function queues(): array
    {
        $complaints = fn () => Complaint::query()->about('service')->where('state', Complaint::OPEN);
        $rows = [
            // Late ones first: a complaint has to be looked at in time (M81.13, batch 24).
            'complaints_late' => ['admin.complaint.view', fn () => $complaints()->where('due_by', '<=', now())->count(), fn () => route('admin.complaints.index', ['about' => 'service', 'status' => 'late'])],
            'compensations' => ['admin.complaint.view', fn () => ServiceCompensation::query()->where('state', ServiceCompensation::DECIDED)->count(), fn () => route('admin.service_compensations.index')],
            'applications' => ['admin.service_provider.view', fn () => Provider::query()->where('state', Provider::WAITING)->count(), fn () => route('admin.service_providers.index', ['status' => Provider::WAITING])],
            'checks' => ['admin.service_provider.view', fn () => ProviderChecks::waitingCount(), fn () => route('admin.service_providers.index', ['status' => 'to_check'])],
            'complaints' => ['admin.complaint.view', fn () => $complaints()->where('waits_on', Complaint::SUPPORT)->count(), fn () => route('admin.complaints.index', ['about' => 'service', 'status' => 'support'])],
        ];

        return array_map(fn (array $row) => ['count' => $row[1](), 'url' => $row[2]()], array_filter($rows, fn (array $row) => Access::allows($row[0])));
    }

    private function find(string $number): ServiceBooking
    {
        return ServiceBooking::query()->where('number', $number)->firstOrFail();
    }

    private function page(ServiceBooking $booking, bool $revealed): Response
    {
        $booking->load(['asks', 'steps', 'item.category', 'provider', 'business.owner', 'quotes.lines', 'bills.lines', 'bills.payments'])->loadCount('photos');

        return response()->view('service_board::admin.show', [
            'booking' => $booking,
            'revealed' => $revealed,
            'providers' => Provider::query()->whereKey($booking->asks->pluck('service_provider_id')->filter()->unique()->all())->get()->keyBy(fn (Provider $p) => (string) $p->getKey()),
            'moves' => ServiceMove::query()->where('service_booking_id', $booking->getKey())->orderBy('asked_at')->get(),
            'complaints' => ServiceComplaints::of($booking),
            'sms' => ServiceSms::query()->where('service_booking_id', $booking->getKey())->orderBy('created_at')->get(),
            'notes' => BoardNote::query()->where('service_booking_id', $booking->getKey())->with('admin')->orderByDesc('created_at')->orderByDesc('id')->get(),
            'may' => ['cancel' => BoardActs::mayCancel($booking), 'open' => BoardActs::mayOpen($booking), 'prolong' => BoardActs::mayProlong($booking)],
        ])->header('Cache-Control', 'no-store, private');
    }

    private function act(string $number, string $done, Closure $do): RedirectResponse
    {
        $this->find($number);
        $to = redirect()->route('admin.service_board.show', $number);

        try {
            $do();
        } catch (BookingException $e) {
            return $to->withInput()->with('error', $e->userMessage());
        }

        return $to->with('success', __('service_board.done.'.$done));
    }
}
