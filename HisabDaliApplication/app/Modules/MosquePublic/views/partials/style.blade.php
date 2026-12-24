{{-- M48.06 What the accounts add to the look of a public QR page (qr_codes::public._style); also for the look inside the panel, so everything is under .mpa. Added by hand (batch 30). --}}
<style>
.mpa h2{font-size:18px;line-height:1.35;margin:20px 0 6px}
.mpa p{margin:4px 0}
.mpa .big{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:12px 0 0}
.mpa .big div{border:1px solid #e5e7eb;border-radius:10px;padding:8px 10px}
.mpa .big span{display:block;color:#4b5563;font-size:14px}
.mpa .big b{display:block;font-size:20px;line-height:1.3;overflow-wrap:anywhere}
.mpa .big .last{border-color:#059669;background:#ecfdf5}
.mpa ul{list-style:none;margin:0;padding:0}
.mpa li{padding:7px 0;border-top:1px solid #f3f4f6}
.mpa .row{display:flex;justify-content:space-between;gap:12px;align-items:baseline}
.mpa .row span{overflow-wrap:anywhere}
.mpa .row b{white-space:nowrap;font-size:17px}
.mpa .bar{height:7px;border-radius:4px;background:#f3f4f6;margin-top:4px;overflow:hidden}
.mpa .bar i{display:block;height:100%;background:#059669}
.mpa .out .bar i{background:#d97706}
.mpa .fund{border:1px solid #e5e7eb;border-radius:10px;padding:8px 10px;margin-top:8px}
.mpa .fund .row{font-size:15px}
.mpa .fund .row b{font-size:15px}
.mpa .words{white-space:pre-line;background:#f9fafb;border-radius:10px;padding:10px 12px;margin:0}
.mpa .months{display:flex;flex-wrap:wrap;gap:8px;margin-top:6px}
.mpa .months a{border:1px solid #d1d5db;border-radius:999px;padding:8px 13px;color:#047857;text-decoration:none}
@media print{.mpa .hide,.qrp .top{display:none}.mpa .bar{-webkit-print-color-adjust:exact;print-color-adjust:exact}.mpa li,.mpa .fund{break-inside:avoid}}
</style>
