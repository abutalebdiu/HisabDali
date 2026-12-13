<?php

namespace App\Modules\Privacy\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\Privacy\Requests\DataRequestRequest;
use App\Modules\Privacy\Support\DataRequests;
use Illuminate\Http\RedirectResponse;

/**
 * M26.04 A person asks for a copy of their data or for data to be deleted,
 * from "আমার সম্মতি". Written by hand. A second request of the same kind
 * while one is open returns the open one.
 */
class DataRequestController extends Controller
{
    public function store(DataRequestRequest $request): RedirectResponse
    {
        $row = DataRequests::create($request->user(), (string) $request->input('request_type'), $request->input('note'), 'web');

        $key = $row->wasRecentlyCreated ? 'data_requests.msg.received' : 'data_requests.msg.already_open';

        return redirect()->route('account.consents.index')
            ->with('status', __($key, ['date' => AccountDeletion::date($row->due_at)]));
    }
}
