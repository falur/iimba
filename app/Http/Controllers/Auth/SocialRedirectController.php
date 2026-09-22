<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\BuildSocialConsentUrl;
use App\Enums\SocialProvider;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

/**
 * Начало входа через соцсеть: браузер уходит на страницу согласия провайдера.
 * Не Livewire-страница, а переадресация, поэтому обычный контроллер.
 */
final class SocialRedirectController extends Controller
{
    public function __invoke(SocialProvider $provider, BuildSocialConsentUrl $buildSocialConsentUrl): RedirectResponse
    {
        return redirect()->away($buildSocialConsentUrl->handle($provider));
    }
}
