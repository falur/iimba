export default function landingBackground() {
    let canvas, context, frame, resizeObserver, media;
    let onVisibility, onMotion, onPointer;
    let width = 0, height = 0, time = 0, last = 0, disposed = false;
    let pointerX = 0, pointerY = 0, scrollDepth = 0;

    const glow = (x, y, radius, color, opacity) => {
        const gradient = context.createRadialGradient(x, y, 0, x, y, radius);
        gradient.addColorStop(0, `rgba(${color},${opacity})`);
        gradient.addColorStop(0.45, `rgba(${color},${opacity * 0.45})`);
        gradient.addColorStop(1, `rgba(${color},0)`);
        context.fillStyle = gradient;
        context.fillRect(x - radius, y - radius, radius * 2, radius * 2);
    };

    return {
        playing: false,
        dark: false,

        init() {
            media = window.matchMedia('(prefers-reduced-motion: reduce)');
            this.playing = !media.matches;
            this.$nextTick(() => {
                if (disposed) return;
                canvas = this.$refs.canvas;
                context = canvas.getContext('2d', { alpha: false });
                if (!context) return;
                const resize = () => {
                    width = window.innerWidth;
                    height = window.innerHeight;
                    const ratio = Math.min(window.devicePixelRatio || 1, 1.5);
                    canvas.width = Math.round(width * ratio);
                    canvas.height = Math.round(height * ratio);
                    context.setTransform(ratio, 0, 0, ratio, 0, 0);
                    this.draw();
                };
                resizeObserver = new ResizeObserver(resize);
                resizeObserver.observe(canvas);
                onVisibility = () => this.schedule();
                onMotion = () => { this.playing = !media.matches; this.schedule(); };
                onPointer = (event) => {
                    pointerX = event.clientX / Math.max(width, 1) - 0.5;
                    pointerY = event.clientY / Math.max(height, 1) - 0.5;
                };
                document.addEventListener('visibilitychange', onVisibility);
                media.addEventListener('change', onMotion);
                window.addEventListener('pointermove', onPointer, { passive: true });
                resize();
                this.schedule();
            });
        },

        setDark(value) {
            this.dark = value;
            this.draw();
        },

        schedule() {
            cancelAnimationFrame(frame);
            last = 0;
            if (!context || !this.playing || document.hidden || disposed) return;
            const tick = (now) => {
                if (disposed || !this.playing || document.hidden) return;
                if (!last || now - last >= 32) {
                    time += last ? Math.min((now - last) / 1000, 0.1) : 0;
                    last = now;
                    this.draw();
                }
                frame = requestAnimationFrame(tick);
            };
            frame = requestAnimationFrame(tick);
        },

        draw() {
            if (!context || !width || !height) return;
            const dark = this.dark;
            scrollDepth += ((this.playing ? window.scrollY / Math.max(height, 1) : scrollDepth) - scrollDepth) * 0.08;
            const t = time + scrollDepth * 2;
            const w = width, h = height, size = Math.max(w, h);
            context.globalCompositeOperation = 'source-over';
            context.globalAlpha = 1;
            context.fillStyle = dark ? '#12091f' : '#fff1f7';
            context.fillRect(0, 0, w, h);
            context.save();
            context.translate(pointerX * 12, pointerY * 10);
            context.globalCompositeOperation = dark ? 'screen' : 'source-over';

            const colors = ['236,72,153', '139,92,246', '249,115,22', '6,182,212', '99,102,241'];
            colors.forEach((color, i) => {
                const x = w * (0.5 + Math.sin(t * 0.22 + i * 1.7) * 0.39);
                const y = h * (0.48 + Math.cos(t * 0.18 + i * 1.9) * 0.32);
                glow(x, y, size * 0.47, color, dark ? 0.58 : 0.3);
            });
            for (let i = 0; i < 7; i++) {
                context.beginPath();
                context.ellipse(w * 0.66, h * 0.45, w * (0.2 + i * 0.045), h * (0.1 + i * 0.035), t * 0.055 + i * 0.14, 0, Math.PI * 2);
                context.strokeStyle = dark ? 'rgba(255,190,236,0.12)' : 'rgba(147,51,234,0.08)';
                context.lineWidth = 1;
                context.stroke();
            }
            context.restore();
            // Keep the text column readable while preserving the vivid edges.
            const veil = context.createLinearGradient(0, 0, w, 0);
            veil.addColorStop(0, dark ? 'rgba(5,9,22,0.26)' : 'rgba(255,255,255,0.28)');
            veil.addColorStop(0.5, dark ? 'rgba(5,9,22,0.18)' : 'rgba(255,255,255,0.18)');
            veil.addColorStop(1, 'rgba(0,0,0,0)');
            context.fillStyle = veil;
            context.fillRect(0, 0, w, h);
        },

        destroy() {
            disposed = true;
            cancelAnimationFrame(frame);
            resizeObserver?.disconnect();
            document.removeEventListener('visibilitychange', onVisibility);
            media?.removeEventListener('change', onMotion);
            window.removeEventListener('pointermove', onPointer);
        },
    };
}
