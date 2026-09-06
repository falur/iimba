<?php

declare(strict_types=1);

namespace App\Filament\Resources\Chats\Pages;

use App\Enums\BalanceOperationType;
use App\Filament\Resources\BalanceOperations\BalanceOperationResource;
use App\Filament\Resources\Chats\ChatResource;
use App\Models\BalanceOperation;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Support\Money;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Карточка чата: настройки переписки и она сама целиком. Изменять чат
 * и писать от имени пользователя нельзя — страница только показывает.
 */
class ViewChat extends ViewRecord
{
    protected static string $resource = ChatResource::class;

    /**
     * @return array<int, never>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Чат')
                ->columns(3)
                ->schema([
                    TextEntry::make('title')->label('Название'),
                    TextEntry::make('user.email')->label('Пользователь'),
                    TextEntry::make('chatModel.model_code')->label('Текущая модель'),
                    TextEntry::make('context_depth')
                        ->label('Глубина контекста')
                        ->formatStateUsing(fn (Chat $record): string => $record->context_depth === 0
                            ? 'контекст отключён'
                            : $record->context_depth.' сообщ.'),
                    TextEntry::make('created_at')->label('Создан')->dateTime('d.m.Y H:i'),
                    TextEntry::make('deleted_at')
                        ->label('Удалён пользователем')
                        ->dateTime('d.m.Y H:i')
                        ->placeholder('нет'),
                ]),

            Section::make('Переписка')
                ->schema([
                    RepeatableEntry::make('messages')
                        ->hiddenLabel()
                        ->columns(4)
                        ->schema([
                            TextEntry::make('role')
                                ->label('Роль')
                                ->formatStateUsing(fn (ChatMessage $record): string => $record->isAssistant() ? 'Модель' : 'Пользователь'),

                            TextEntry::make('chatModel.model_code')
                                ->label('Модель ответа')
                                ->placeholder('—'),

                            TextEntry::make('status')
                                ->label('Статус')
                                ->badge()
                                ->formatStateUsing(fn (ChatMessage $record): string => $record->status->label()),

                            TextEntry::make('created_at')
                                ->label('Время')
                                ->dateTime('d.m.Y H:i:s'),

                            TextEntry::make('content')
                                ->label('Текст')
                                ->columnSpanFull()
                                ->placeholder('пусто')
                                ->prose(),

                            TextEntry::make('prompt_tokens')
                                ->label('Токены')
                                ->placeholder('—')
                                ->formatStateUsing(fn (ChatMessage $record): string => $record->prompt_tokens === null
                                    ? '—'
                                    : sprintf('%d вх. / %d исх.', $record->prompt_tokens, (int) $record->completion_tokens)),

                            TextEntry::make('provider_cost')
                                ->label('Себестоимость')
                                ->placeholder('—')
                                ->formatStateUsing(fn (ChatMessage $record): string => $record->provider_cost === null
                                    ? '—'
                                    : Money::format($record->provider_cost)),

                            TextEntry::make('charged_amount')
                                ->label('Наша цена')
                                ->placeholder('—')
                                ->formatStateUsing(fn (ChatMessage $record): string => $record->charged_amount === null
                                    ? '—'
                                    : Money::format($record->charged_amount)),

                            TextEntry::make('charge_link')
                                ->label('Списание')
                                ->placeholder('—')
                                ->getStateUsing(fn (ChatMessage $record): ?string => self::chargeOf($record) instanceof BalanceOperation
                                    ? 'Открыть в журнале'
                                    : null)
                                ->url(fn (ChatMessage $record): ?string => self::chargeUrl($record)),
                        ]),
                ]),
        ]);
    }

    /**
     * Списание, сделанное за этот ответ.
     */
    private static function chargeOf(ChatMessage $message): ?BalanceOperation
    {
        return BalanceOperation::query()
            ->where(column: 'type', operator: '=', value: BalanceOperationType::Charge)
            ->where(column: 'subject_type', operator: '=', value: $message->getMorphClass())
            ->where(column: 'subject_id', operator: '=', value: $message->id)
            ->first();
    }

    /**
     * Журнал операций, отфильтрованный до пользователя этого списания.
     */
    private static function chargeUrl(ChatMessage $message): ?string
    {
        $charge = self::chargeOf($message);

        if (! $charge instanceof BalanceOperation) {
            return null;
        }

        return BalanceOperationResource::getUrl(name: 'index', parameters: [
            'tableFilters' => [
                'user_id' => ['value' => $charge->user_id],
                'type' => ['value' => BalanceOperationType::Charge->value],
            ],
        ]);
    }
}
