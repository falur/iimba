import cookieNotice from './cookie-notice';
import landingDemo from './landing-demo';
import landingBackground from './landing-background';
import landingEffects from './landing-effects';
import registerServiceWorker, { installButton } from './pwa';

window.iimbaCookieNotice = cookieNotice;
window.iimbaLandingDemo = landingDemo;
window.iimbaLandingBackground = landingBackground;
window.iimbaLandingEffects = landingEffects;
window.iimbaInstallButton = installButton;

registerServiceWorker();
