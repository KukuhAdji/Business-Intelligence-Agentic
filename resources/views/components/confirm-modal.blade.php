{{-- Global Alpine Confirmation Modal (triggered via $dispatch('brise-confirm', { title, message, confirmText, variant, onConfirm })) --}}
<div x-data="{
        open: false,
        title: 'Konfirmasi Tindakan',
        message: '',
        confirmText: 'Lanjutkan',
        cancelText: 'Batal',
        variant: 'brand',
        busy: false,
        callback: null,
        openModal(detail) {
            this.title = detail.title || 'Konfirmasi Tindakan';
            this.message = detail.message || 'Apakah Anda yakin ingin melanjutkan tindakan ini?';
            this.confirmText = detail.confirmText || 'Lanjutkan';
            this.cancelText = detail.cancelText || 'Batal';
            this.variant = detail.variant || 'brand';
            this.callback = typeof detail.onConfirm === 'function' ? detail.onConfirm : null;
            this.busy = false;
            this.open = true;
            this.$nextTick(() => this.$refs.confirmBtn?.focus());
        },
        close() {
            if (this.busy) return;
            this.open = false;
            this.callback = null;
        },
        confirm() {
            if (this.busy) return;
            this.busy = true;
            const fn = this.callback;
            this.open = false;
            this.callback = null;
            this.busy = false;
            if (fn) fn();
        }
    }"
     @brise-confirm.window="openModal($event.detail)"
     @keydown.escape.window="if (open) close()"
     x-show="open"
     x-cloak
     class="fixed inset-0 z-[70] flex items-center justify-center p-4"
     role="dialog"
     aria-modal="true"
     aria-labelledby="brise-confirm-title">
    <div class="fixed inset-0 bg-[#1B130F]/60 backdrop-blur-xs" @click="close()"></div>

    <div class="relative w-full max-w-md bg-ivory rounded-2xl border border-[#241A15]/15 shadow-2xl p-6 space-y-4">
        <div class="space-y-1.5">
            <h3 id="brise-confirm-title" class="font-serif text-xl font-semibold text-ink" x-text="title"></h3>
            <p class="text-sm text-muted-mono leading-relaxed" x-text="message"></p>
        </div>

        <div class="flex items-center justify-end gap-2.5 pt-2">
            <button type="button"
                    @click="close()"
                    class="min-h-11 px-4 rounded-xl border border-[#241A15]/18 bg-[#FAF7F1] hover:bg-sand text-xs font-semibold text-ink transition-colors"
                    x-text="cancelText"></button>
            <button type="button"
                    x-ref="confirmBtn"
                    @click="confirm()"
                    :class="{
                        'bg-[#9F1239] hover:bg-[#881337] text-white': variant === 'danger',
                        'bg-[#065F46] hover:bg-[#044E3A] text-white': variant === 'success',
                        'bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1]': variant !== 'danger' && variant !== 'success'
                    }"
                    class="min-h-11 px-5 rounded-xl text-xs font-semibold transition-colors"
                    x-text="confirmText"></button>
        </div>
    </div>
</div>
