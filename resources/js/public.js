import cookieNotice from './cookie-notice';
import landingBackground from './landing-background';
import landingEffects from './landing-effects';
import registerServiceWorker, { installButton } from './pwa';

window.iimbaCookieNotice = cookieNotice;
window.iimbaLandingBackground = landingBackground;
window.iimbaLandingEffects = landingEffects;
window.iimbaInstallButton = installButton;

registerServiceWorker();
