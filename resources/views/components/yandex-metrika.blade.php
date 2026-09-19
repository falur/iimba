@php($counterId = (int) config('analytics.yandex_metrika.counter_id'))

@if ($counterId > 0)
    {{-- `data-navigate-once` оставляет счётчик на месте при переходах `wire:navigate`:
         Livewire меняет тело документа и запускает его скрипты заново, а повторный
         `init` посчитал бы один просмотр дважды. --}}
    <script data-navigate-once>
        (function (counter) {
            // Загрузчик из документации Яндекс.Метрики: тег подгружается асинхронно
            // и второй раз в документ не вставляется.
            (function (m, e, t, r, i, k, a) {
                m[i] = m[i] || function () { (m[i].a = m[i].a || []).push(arguments) };
                m[i].l = 1 * new Date();
                for (var j = 0; j < document.scripts.length; j++) { if (document.scripts[j].src === r) { return } }
                k = e.createElement(t), a = e.getElementsByTagName(t)[0], k.async = 1, k.src = r, a.parentNode.insertBefore(k, a)
            })(window, document, 'script', 'https://mc.yandex.ru/metrika/tag.js?id=' + counter, 'ym');

            // Вебвизор выключен намеренно и включать его нельзя: он записывает ввод
            // в поля, то есть промпты пользователей, а выносить их наружу запрещено.
            window.ym(counter, 'init', {
                ssr: true,
                clickmap: true,
                trackLinks: true,
                accurateTrackBounce: true,
                webvisor: false,
            });

            // Переход по `wire:navigate` документ не перезагружает, и сам счётчик такой
            // просмотр не замечает — его отправляет обработчик ниже. Первое событие
            // приходит на обычной загрузке страницы: её просмотр счётчик уже учёл.
            var previousUrl = location.href;
            var initialLoadCounted = false;

            document.addEventListener('livewire:navigated', function () {
                if (! initialLoadCounted) {
                    initialLoadCounted = true;
                    previousUrl = location.href;

                    return
                }

                if (location.href === previousUrl) {
                    return
                }

                window.ym(counter, 'hit', location.href, { title: document.title, referer: previousUrl });
                previousUrl = location.href;
            });
        })({{ $counterId }});
    </script>

    <noscript><div><img src="https://mc.yandex.ru/watch/{{ $counterId }}" width="1" height="1" alt="" class="absolute -left-[9999px]"></div></noscript>
@endif
