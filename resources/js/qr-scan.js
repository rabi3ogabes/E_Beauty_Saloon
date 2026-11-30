/*
 * Camera QR scanner for the stamp desk and the POS. Uses the native BarcodeDetector where it exists
 * (Chrome, Android) and jsQR everywhere else (Safari / iPhone). Calls onResult(text) once per new code.
 */
import jsQR from 'jsqr';

window.luxeQrScanner = function ({ video, onResult, onError }) {
    let stream = null; let raf = 0; let last = ''; let lastAt = 0; let detector = null;
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d', { willReadFrequently: true });

    async function decode() {
        if (detector) {
            try { const codes = await detector.detect(video); return codes[0]?.rawValue || null; } catch (e) { detector = null; }
        }
        const w = video.videoWidth; const h = video.videoHeight; if (!w || !h) return null;
        const scale = Math.min(1, 640 / Math.max(w, h));
        canvas.width = Math.round(w * scale); canvas.height = Math.round(h * scale);
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
        return jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' })?.data || null;
    }

    async function loop() {
        if (!stream) return;
        if (video.readyState >= 2) {
            const text = await decode();
            if (text && (text !== last || performance.now() - lastAt > 4000)) {
                last = text; lastAt = performance.now();
                navigator.vibrate?.(40);
                onResult(text);
            }
        }
        raf = setTimeout(loop, 160);
    }

    return {
        async start() {
            try {
                if ('BarcodeDetector' in window) {
                    const formats = await window.BarcodeDetector.getSupportedFormats?.();
                    if (!formats || formats.includes('qr_code')) detector = new window.BarcodeDetector({ formats: ['qr_code'] });
                }
                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 } }, audio: false });
                video.srcObject = stream; video.setAttribute('playsinline', ''); await video.play();
                loop();
                return true;
            } catch (e) { onError?.(e); return false; }
        },
        stop() {
            clearTimeout(raf); stream?.getTracks().forEach((t) => t.stop()); stream = null; video.srcObject = null;
        },
    };
};
