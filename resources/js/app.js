// Скрипты TallStackUI входят в сборку приложения и потому отдаются веб-сервером
// вместе с остальной статикой. Ядро идёт первым: остальные модули дополняют
// заведённое им. Пути к файлам поставки подставляет `vite.config.js`.
import 'tallstackui';
import 'tallstackui-chart';
import 'tallstackui-clipboard';
import 'tallstackui-date';
import 'tallstackui-editor';
import 'tallstackui-select';
import 'tallstackui-upload';

import cookieNotice from './cookie-notice';
import generationSubmit from './generation-submit';
import topUp from './top-up';
import navigationFeedback from './navigation-feedback';
import telegramEntry from './telegram-entry';
import registerServiceWorker, { installButton } from './pwa';

window.iimbaCookieNotice = cookieNotice;
window.iimbaGenerationSubmit = generationSubmit;
window.iimbaTopUp = topUp;
window.iimbaTelegramEntry = telegramEntry;
window.iimbaInstallButton = installButton;

// Service worker регистрируется сам: разметке он не нужен, а браузеру нужен
// и ради экрана «Нет соединения», и ради приглашения установить приложение.
registerServiceWorker();
navigationFeedback();
