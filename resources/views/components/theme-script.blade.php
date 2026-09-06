<script>
    (() => {
        const readMode = () => {
            try { return localStorage.getItem('iimba-theme') || 'system'; }
            catch { return 'system'; }
        };
        const media = window.matchMedia('(prefers-color-scheme: dark)');
        const apply = (mode) => {
            const dark = mode === 'dark' || (mode === 'system' && media.matches);
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
            return dark;
        };
        apply(readMode());
        window.iimbaTheme = () => ({
            mode: readMode(),
            darkTheme: apply(readMode()),
            onSystem: null,
            onStorage: null,
            init() {
                this.$watch('mode', (mode) => {
                    this.darkTheme = apply(mode);
                    try { localStorage.setItem('iimba-theme', mode); } catch {}
                });
                this.onSystem = () => { this.darkTheme = apply(this.mode); };
                this.onStorage = (event) => {
                    if (event.key === 'iimba-theme' || event.key === null) {
                        this.mode = readMode();
                        this.darkTheme = apply(this.mode);
                    }
                };
                media.addEventListener('change', this.onSystem);
                window.addEventListener('storage', this.onStorage);
            },
            destroy() {
                media.removeEventListener('change', this.onSystem);
                window.removeEventListener('storage', this.onStorage);
            }
        });
    })();
</script>
