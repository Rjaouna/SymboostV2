import confetti from 'canvas-confetti';

/** Use the active dialog's top layer so the celebration also appears in AJAX workspaces. */
export function celebrateGift(element) {
    const canvas = document.createElement('canvas');
    canvas.className = 'sb-gift-confetti';
    canvas.setAttribute('aria-hidden', 'true');
    Object.assign(canvas.style, { position: 'fixed', inset: '0', width: '100%', height: '100%', pointerEvents: 'none', zIndex: '2147483647' });
    (element.closest('dialog[open]') || document.body).append(canvas);
    try {
        const burst = confetti.create(canvas, { resize: true, useWorker: false });
        let disposed = false;
        const cleanup = () => { if (!disposed) { disposed = true; burst.reset(); canvas.remove(); } };
        Promise.resolve(burst({ particleCount: 65, spread: 65, origin: { y: 0.4 },
            colors: ['#cf2337', '#21836b', '#e8bb48'], disableForReducedMotion: true })).then(cleanup, cleanup);
        return cleanup;
    } catch { canvas.remove(); return () => {}; }
}
