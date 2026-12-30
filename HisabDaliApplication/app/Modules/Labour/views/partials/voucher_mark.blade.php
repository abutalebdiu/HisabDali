{{-- M07.03 On the page of a voucher: the worker an advance or a wage is about. Needs $voucher. Added by hand (batch 50). --}}
@allowed('agri.labor.worker.view') @php $worker = \App\Modules\Labour\Support\RequireModule::on() ? \App\Modules\Labour\Models\Worker::query()->where('party_id', $voucher->party_id)->with('party')->first() : null; @endphp
@if ($worker)<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.workers.show', $worker) }}" class="underline">{{ __('wage_advances.worker_page', ['name' => $worker->name()]) }}</a></p>@endif @endallowed
