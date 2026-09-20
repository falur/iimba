<?php

declare(strict_types=1);

namespace App\Actions\Telegram;

use App\Data\Telegram\WebhookRegistrationResultData;
use App\Integrations\Contracts\MessengerProvider;
use Illuminate\Config\Repository as Config;
use Illuminate\Console\Command;
use Illuminate\Contracts\Routing\UrlGenerator;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Регистрация у Telegram адреса, на который бот присылает обновления, и снятие
 * этой регистрации. Выполняется при выкате, при смене домена и при смене
 * секрета вебхука: сам Telegram об этих переменах не узнаёт.
 *
 * Адрес собирается из адреса приложения и пути маршрута обновлений, чтобы
 * зарегистрированное у Telegram и принимаемое приложением не разъехались.
 */
final class RegisterBotWebhook
{
    use AsAction;

    public function __construct(
        private readonly MessengerProvider $messengerProvider,
        private readonly Config $config,
        private readonly UrlGenerator $urlGenerator,
    ) {}

    /**
     * Зарегистрировать адрес вебхука или снять регистрацию.
     */
    public function handle(bool $shouldRemove = false): WebhookRegistrationResultData
    {
        if ($shouldRemove) {
            return $this->messengerProvider->removeWebhook();
        }

        return $this->messengerProvider->registerWebhook($this->webhookUrl());
    }

    /**
     * Адрес, по которому приложение принимает обновления бота.
     */
    private function webhookUrl(): string
    {
        return $this->urlGenerator->to($this->config->string('telegram.webhook_path'));
    }

    public function getCommandSignature(): string
    {
        return 'telegram:webhook {--remove : Снять адрес вебхука вместо регистрации}';
    }

    public function getCommandDescription(): string
    {
        return 'Зарегистрировать у Telegram адрес обновлений бота или снять регистрацию';
    }

    public function asCommand(Command $command): int
    {
        $shouldRemove = (bool) $command->option('remove');
        $result = $this->handle($shouldRemove);

        if (! $result->isApplied) {
            $command->error(sprintf(
                '%s: %s',
                $shouldRemove ? 'Адрес вебхука не снят' : 'Адрес вебхука не зарегистрирован',
                $result->description ?? 'Telegram причины не назвал.',
            ));

            return Command::FAILURE;
        }

        $command->info($shouldRemove
            ? 'Адрес вебхука снят: обновления бота больше не приходят.'
            : sprintf('Адрес вебхука зарегистрирован: %s.', $this->webhookUrl()));

        return Command::SUCCESS;
    }
}
