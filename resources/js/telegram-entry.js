/**
 * Страница-приёмник встроенного приложения Telegram. Подписанные данные
 * запуска приходят в браузер якорем адреса и на сервер сами не попадают,
 * поэтому их забирает мост Telegram, а сюда они уходят отдельным запросом.
 */
export default function telegramEntry({ enterUrl, siteUrl }) {
    return {
        failed: false,

        init() {
            this.enter();
        },

        async enter() {
            const bridge = window.Telegram?.WebApp;

            if (bridge) {
                bridge.ready();
                bridge.expand?.();
            }

            const initData = bridge?.initData ?? '';

            if (initData === '') {
                this.failed = true;

                return;
            }

            try {
                const response = await fetch(enterUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ initData, destination: this.destination() }),
                });

                const payload = await response.json().catch(() => ({}));

                if (! response.ok || typeof payload.redirect !== 'string') {
                    this.failed = true;

                    return;
                }

                window.location.replace(payload.redirect);
            } catch {
                this.failed = true;
            }
        },

        /**
         * Адрес назначения передаётся кнопкой сообщения: она открывает
         * приложение сразу на нужной генерации. Его проверяет сервер —
         * сюда он приходит из адреса страницы.
         */
        destination() {
            return new URLSearchParams(window.location.search).get('to');
        },

        siteUrl,
    };
}
