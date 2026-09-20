<?php

declare(strict_types=1);

namespace App\Filament\Resources\AudioVoices\Pages;

use App\Filament\Resources\AudioVoices\AudioVoiceResource;
use Filament\Resources\Pages\ListRecords;

class ListAudioVoices extends ListRecords
{
    protected static string $resource = AudioVoiceResource::class;

    /**
     * Съёмка образцов из панели не запускается: она обходит весь справочник
     * голосов, обращаясь к провайдеру по каждому из них и дожидаясь
     * готовности, — число обращений растёт вместе с перечнем и предела
     * не имеет. Такой обход — работа консольной команды `audio-voices:preview`,
     * а не запроса администратора: в запросе он занял бы процесс веб-сервера
     * до его собственного таймаута и оборвался бы, не сообщив итога.
     *
     * @return array<int, never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
