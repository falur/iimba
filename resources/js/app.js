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
import landingDemo from './landing-demo';
import landingBackground from './landing-background';
import landingEffects from './landing-effects';
import telegramEntry from './telegram-entry';

window.iimbaCookieNotice = cookieNotice;
window.iimbaLandingDemo = landingDemo;
window.iimbaLandingBackground = landingBackground;
window.iimbaLandingEffects = landingEffects;
window.iimbaTelegramEntry = telegramEntry;
