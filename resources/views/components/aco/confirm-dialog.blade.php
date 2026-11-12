{{--
    The one confirmation dialog of the app, rendered by the layout and driven by
    resources/js/aco/confirm.js (wire:aco-confirm and $acoConfirm).
--}}
<dialog
    x-data="acoConfirmDialog"
    x-on:aco-confirm.window="open($event.detail)"
    x-on:close="settle(false)"
    x-on:click.self="settle(false)"
    data-label="{{ __('Confirm') }}"
    aria-labelledby="aco-confirm-title"
    class="m-auto w-[calc(100%-2rem)] max-w-sm rounded-xl bg-overlay p-0 text-ink shadow-float backdrop:bg-black/60"
    data-test="confirm-dialog"
>
    <div class="px-5 pt-5">
        <h2 id="aco-confirm-title" class="text-base font-semibold" x-text="title"></h2>
        <p class="mt-1.5 text-sm text-ink-muted" x-show="body" x-text="body"></p>
    </div>

    <div class="flex justify-end gap-2 px-5 pt-5 pb-5">
        <flux:button variant="filled" x-ref="cancel" x-on:click="settle(false)">{{ __('Cancel') }}</flux:button>
        <flux:button x-show="danger" variant="danger" x-on:click="settle(true)" data-test="confirm-dialog-accept"><span x-text="label"></span></flux:button>
        <flux:button x-show="! danger" x-cloak variant="primary" x-on:click="settle(true)" data-test="confirm-dialog-accept"><span x-text="label"></span></flux:button>
    </div>
</dialog>
