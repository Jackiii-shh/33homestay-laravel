<div id="appConfirmModal"
     class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4 backdrop-blur-sm transition-opacity duration-150"
     role="dialog"
     aria-modal="true"
     aria-labelledby="appConfirmTitle"
     aria-describedby="appConfirmMessage">
    <div id="appConfirmCard"
         class="w-full max-w-md scale-95 rounded-2xl bg-white p-6 opacity-0 shadow-2xl ring-1 ring-slate-200 transition-all duration-150">
        <div class="flex items-start gap-4">
            <div id="appConfirmIconWrap" class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-rose-100 text-rose-600">
                <span id="appConfirmIconDanger" class="inline-flex">
                    <x-icon name="alert-triangle" class="h-5 w-5" />
                </span>
                <span id="appConfirmIconPrimary" class="hidden">
                    <x-icon name="check-circle" class="h-5 w-5" />
                </span>
            </div>
            <div class="min-w-0 flex-1">
                <h3 id="appConfirmTitle" class="text-base font-bold text-slate-900">Konfirmasi Tindakan</h3>
                <p id="appConfirmMessage" class="mt-1.5 text-sm leading-relaxed text-slate-600"></p>
            </div>
            <button type="button" id="appConfirmClose" aria-label="Tutup dialog"
                    class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 transition">
                <x-icon name="x" class="h-4 w-4" />
            </button>
        </div>

        <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <button type="button" id="appConfirmCancel"
                    class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300 transition">
                Batal
            </button>
            <button type="button" id="appConfirmSubmit"
                    class="inline-flex items-center justify-center rounded-xl bg-rose-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-rose-700 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:ring-offset-1 transition">
                Ya, Lanjutkan
            </button>
        </div>
    </div>
</div>
