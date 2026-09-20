<?php

declare(strict_types=1);

namespace App\Integrations\Contracts;

use App\Data\Telegram\BotMessageData;
use App\Data\Telegram\BotMessageResultData;
use App\Data\Telegram\BotUpdatesData;
use App\Data\Telegram\MiniAppLaunchData;
use App\Data\Telegram\WebhookRegistrationResultData;

/**
 * Единственный выход к телеграм-боту. За контрактом скрыты формат запроса,
 * разбор ответа, обработка ошибок провайдера и проверка подлинности данных
 * запуска встроенного приложения. Ошибки транспорта наружу исключением
 * не выходят: недоступность возвращается состоянием ответа, чтобы задача
 * очереди и команда выката обрабатывали её одинаково.
 */
interface MessengerProvider
{
    /**
     * Отправить человеку сообщение с необязательной кнопкой открытия
     * встроенного приложения. Исход отправки решает не только судьбу самого
     * сообщения: блокировка бота получателем помечает подключение молчащим,
     * а недоступность просит повторить попытку позже.
     */
    public function sendMessage(BotMessageData $message): BotMessageResultData;

    /**
     * Забрать у Telegram очередную порцию обновлений, начиная с указанного
     * номера. Ожидание держит соединение открытым до появления обновления
     * или до конца отведённого срока: так порция приходит сразу, а не по
     * расписанию опроса.
     *
     * Недоступность возвращается как `null`: отличать её от отказа вызывающему
     * незачем — он одинаково подождёт и спросит снова.
     */
    public function fetchUpdates(?int $offset, int $waitSeconds): ?BotUpdatesData;

    /**
     * Снять регистрацию вебхука. Telegram не отдаёт обновления опросом, пока
     * за ботом числится адрес вебхука, поэтому снятие предшествует опросу.
     */
    public function removeWebhook(): WebhookRegistrationResultData;

    /**
     * Проверить подписанные данные запуска встроенного приложения и разобрать
     * их. Непрошедшие проверку подписи или свежести данные не возвращаются
     * вовсе: отличить подделку от протухшего открытия вызывающему незачем —
     * отказ у них один и тот же.
     */
    public function verifyLaunchData(string $initData): ?MiniAppLaunchData;
}
