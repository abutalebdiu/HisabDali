{{-- M45.04 On the page of a voucher: the entry of materials it was made for. Needs $voucher. Added by hand (batch 28). --}}
@php $conPaperId = (string) (((array) $voucher->meta)['con_material_paper_id'] ?? ''); @endphp
@if ($conPaperId !== '')@allowed('service.contractor.material.view')<p class="mb-4 text-sm"><a href="{{ route('panel.con_materials.papers.show', $conPaperId) }}" class="btn-link !px-0">{{ __('con_materials.of_voucher') }}</a></p>@endallowed @endif
