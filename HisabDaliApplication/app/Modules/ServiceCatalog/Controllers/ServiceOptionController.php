<?php

namespace App\Modules\ServiceCatalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Models\ServiceOption;
use App\Modules\ServiceCatalog\Requests\ServiceOptionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M81.01, M81.02 What the price of a service depends on, with the limits and the hint of its price; they stand on the page of the service. Added by hand (batch 22). */
class ServiceOptionController extends Controller
{
    use KeepsServices;

    public function store(ServiceOptionRequest $request, ServiceItem $serviceItem): RedirectResponse
    {
        $option = ServiceOption::create($request->columns() + ['service_item_id' => $serviceItem->getKey()]);
        $this->note('created', $option);

        return $this->to($serviceItem, __('ui.saved', ['item' => __('service_catalog.option.one')]));
    }

    public function edit(ServiceItem $serviceItem, string $option): View
    {
        return view('service_catalog::service_items.option', ['serviceItem' => $serviceItem, 'option' => $serviceItem->options()->findOrFail($option)]);
    }

    public function update(ServiceOptionRequest $request, ServiceItem $serviceItem, string $option): RedirectResponse
    {
        $row = $serviceItem->options()->findOrFail($option);
        $row->update($request->columns());
        $this->note('updated', $row);

        return $this->to($serviceItem, __('ui.updated', ['item' => __('service_catalog.option.one')]));
    }

    public function destroy(ServiceItem $serviceItem, string $option): RedirectResponse
    {
        $row = $serviceItem->options()->findOrFail($option);

        // Its prices would go with it (the database takes them along).
        if ($row->isUsed()) {
            return $this->stays($row);
        }

        $row->delete();
        $this->note('deleted', $row);

        return $this->to($serviceItem, __('ui.deleted', ['item' => __('service_catalog.option.one')]));
    }

    private function to(ServiceItem $item, string $said): RedirectResponse
    {
        return redirect()->to(route('admin.service_items.show', $item).'#options')->with('success', $said);
    }
}
