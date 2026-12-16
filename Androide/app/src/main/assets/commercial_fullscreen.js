(() => {
    // Keep this fix inside the APK even when the server serves older assets.
    if (document.getElementById('app-symboost-fullscreen')) return;
    const style = document.createElement('style');
    style.id = 'app-symboost-fullscreen';
    style.textContent = `
        .sb-commercial-app #sb-entity-dialog[open] {
            position: fixed !important; inset: 0 !important;
            width: 100vw !important; height: 100vh !important; height: 100dvh !important;
            max-width: none !important; max-height: none !important;
            margin: 0 !important; padding: 0 !important; border: 0 !important;
            border-radius: 0 !important; opacity: 1 !important; transform: none !important;
            background: #f5f6fa !important; overflow: hidden !important;
            display: flex !important; flex-direction: column !important;
            box-sizing: border-box !important; box-shadow: none !important;
        }
        .sb-commercial-app #sb-entity-dialog::backdrop { background: #f5f6fa !important; }
        .sb-commercial-app #sb-entity-dialog > .sb-entity-heading {
            flex: 0 0 auto !important; background: #fff !important; border-radius: 0 !important;
        }
        .sb-commercial-app #sb-entity-dialog > .sb-entity-content {
            flex: 1 1 0% !important; min-height: 0 !important; min-width: 0 !important;
            width: 100% !important; overflow: auto !important; overscroll-behavior: contain;
            background: #f5f6fa !important; opacity: 1 !important;
        }
        .sb-commercial-app :is(dialog.sb-field-invoice-dialog, dialog.sb-confirm-dialog)[open] {
            position: fixed !important; inset: 0 !important; width: 100vw !important;
            height: 100vh !important; height: 100dvh !important; max-width: none !important;
            max-height: none !important; margin: 0 !important; border-radius: 0 !important;
            background: #f5f6fa !important; opacity: 1 !important; box-sizing: border-box !important;
        }
        .sb-commercial-app :is(dialog.sb-field-invoice-dialog, dialog.sb-confirm-dialog)::backdrop {
            background: #f5f6fa !important;
        }
        .sb-commercial-app .modal.show .modal-dialog {
            width: 100% !important; max-width: none !important; height: 100% !important;
            margin: 0 !important; padding: 0 !important;
        }
        .sb-commercial-app .modal.show .modal-content {
            height: 100% !important; border-radius: 0 !important; background: #fff !important;
        }
        html:has(.sb-commercial-app #sb-entity-dialog[open]),
        .sb-commercial-app:has(#sb-entity-dialog[open]) { overflow: hidden !important; }
    `;
    (document.head || document.documentElement).appendChild(style);
})();
