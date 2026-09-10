export default function landingDemo() {
    let frame = null;
    let previousTime = null;
    let motionPreference;
    let onMotionChange;
    let onVisibilityChange;
    let observer;
    let disposed = false;
    let hasStarted = false;

    return {
        step: 0,
        playing: false,
        elapsed: 0,
        typed: 0,
        videoFailed: false,
        reducedMotion: false,
        answer: 'Уютный домик с тёплым светом в окнах. Вокруг — хвойный лес, горные вершины и утренний туман. Мягкий свет рассвета, кинематографичный кадр.',

        init() {
            motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
            this.reducedMotion = motionPreference.matches;
            onMotionChange = () => {
                this.reducedMotion = motionPreference.matches;
                if (this.reducedMotion) {
                    this.pause();
                    this.typed = this.answer.length;
                }
            };
            onVisibilityChange = () => {
                if (document.hidden) this.pause();
            };
            motionPreference.addEventListener('change', onMotionChange);
            document.addEventListener('visibilitychange', onVisibilityChange);
            this.$nextTick(() => {
                if (disposed) return;
                this.typed = this.answer.length;
                observer = new IntersectionObserver(([entry]) => {
                    if (!entry.isIntersecting) {
                        this.pause();
                    } else if (!hasStarted && !this.reducedMotion && !document.hidden) {
                        hasStarted = true;
                        this.select(0, true);
                    }
                });
                observer.observe(this.$el);
            });
        },

        select(step, autoplay = false) {
            this.pause();
            this.step = step;
            this.elapsed = 0;
            this.typed = this.reducedMotion || !autoplay ? this.answer.length : 0;
            this.$refs.video.currentTime = 0;
            if (autoplay) this.play();
        },

        async play() {
            if (disposed) return;
            this.playing = true;
            if (this.step === 2) {
                if (this.videoFailed) {
                    this.playing = false;
                    return;
                }
                await this.$nextTick();
                if (!this.playing || disposed || this.step !== 2) return;
                try {
                    await this.$refs.video.play();
                    if (!this.playing || disposed || this.step !== 2) this.$refs.video.pause();
                } catch {
                    if (this.step === 2) this.playing = false;
                }
                return;
            }
            previousTime = null;
            const tick = (time) => {
                if (!this.playing || disposed) return;
                if (previousTime !== null) this.elapsed += Math.min(time - previousTime, 100);
                previousTime = time;
                this.typed = this.reducedMotion ? this.answer.length : Math.min(this.answer.length, Math.floor(this.elapsed / 23));
                if (this.elapsed >= (this.step === 0 ? 6500 : 4500)) {
                    this.select(this.step + 1, true);
                    return;
                }
                frame = requestAnimationFrame(tick);
            };
            frame = requestAnimationFrame(tick);
        },

        pause() {
            this.playing = false;
            cancelAnimationFrame(frame);
            frame = null;
            previousTime = null;
            this.$refs.video?.pause();
        },

        failVideo() {
            this.pause();
            this.videoFailed = true;
        },

        destroy() {
            disposed = true;
            this.pause();
            observer?.disconnect();
            motionPreference.removeEventListener('change', onMotionChange);
            document.removeEventListener('visibilitychange', onVisibilityChange);
        },
    };
}
