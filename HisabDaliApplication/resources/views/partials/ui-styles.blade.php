{{-- Shared Tailwind classes. Same text as the @layer block in resources/css/app.css; keep both in step. --}}
@layer components {
    body { font-family: 'Noto Sans Bengali', ui-sans-serif, system-ui, sans-serif; }
    .card { @apply bg-white border border-gray-200 rounded-xl p-4 shadow-sm; }
    .input { @apply w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-emerald-600 focus:outline-none focus:ring-2 focus:ring-emerald-600/20 disabled:bg-gray-100 disabled:text-gray-500; }
    .input-error { @apply border-red-500; }
    .label { @apply block text-sm font-medium text-gray-700 mb-1; }
    .help { @apply mt-1 text-xs text-gray-500; }
    .error { @apply mt-1 text-sm text-red-600; }
    .btn-primary { @apply inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-emerald-700; }
    .btn-secondary { @apply inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50; }
    .btn-danger { @apply inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700; }
    .btn-link { @apply text-sm text-emerald-700 hover:underline px-1; }
    .table { @apply w-full text-sm; }
    .table th { @apply text-left font-medium text-gray-600 bg-gray-50 px-4 py-2 border-b border-gray-200; }
    .table td { @apply px-4 py-2 border-b border-gray-100; }
    .side-link { @apply block rounded-lg px-3 py-2 text-sm text-gray-700 hover:bg-gray-100; }
    .side-link-active { @apply bg-emerald-50 text-emerald-800 font-medium; }
    .alert-success { @apply mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800; }
    .alert-error { @apply mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800; }
}
