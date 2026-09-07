<?php

declare(strict_types=1);

namespace App\Filament\Resources\Chats\Tables;

use App\Enums\ChatMessageRole;
use App\Enums\ChatMessageStatus;
use App\Models\Chat;
use App\Models\ChatMessage;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ChatsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->label('Название')
                    ->searchable()
                    ->wrap(),

                TextColumn::make('user.email')
                    ->label('Пользователь')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('chatModel.model_code')
                    ->label('Модель')
                    ->sortable(),

                TextColumn::make('messages_count')
                    ->label('Сообщений')
                    ->counts('messages')
                    ->sortable(),

                TextColumn::make('last_answer_status')
                    ->label('Последний ответ')
                    ->badge()
                    ->getStateUsing(fn (Chat $record): string => self::lastAnswerStatus($record)?->label() ?? 'нет ответов')
                    ->color(fn (Chat $record): string => match (self::lastAnswerStatus($record)) {
                        ChatMessageStatus::Completed => 'success',
                        ChatMessageStatus::Stopped => 'warning',
                        ChatMessageStatus::Failed => 'danger',
                        null => 'gray',
                    }),

                IconColumn::make('deleted_at')
                    ->label('Удалён')
                    ->boolean()
                    ->getStateUsing(fn (Chat $record): bool => $record->trashed()),

                TextColumn::make('last_message_at')
                    ->label('Последнее сообщение')
                    ->dateTime('d.m.Y H:i')
                    ->placeholder('нет сообщений')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('user_id')
                    ->label('Пользователь')
                    ->relationship(name: 'user', titleAttribute: 'email')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('chat_model_id')
                    ->label('Модель')
                    ->relationship(name: 'chatModel', titleAttribute: 'model_code')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('last_answer_status')
                    ->label('Статус последнего ответа')
                    ->options(fn (): array => array_reduce(
                        array: ChatMessageStatus::cases(),
                        callback: static function (array $options, ChatMessageStatus $status): array {
                            $options[$status->value] = $status->label();

                            return $options;
                        },
                        initial: [],
                    ))
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        value: is_string($data['value'] ?? null) ? $data['value'] : null,
                        callback: fn (Builder $query, string $status): Builder => $query->whereHas(
                            relation: 'messages',
                            callback: fn (Builder $messages): Builder => $messages
                                ->where(column: 'role', operator: '=', value: ChatMessageRole::Assistant)
                                ->where(column: 'status', operator: '=', value: $status)
                                ->whereRaw(sql: 'chat_messages.id = (
                                    select max(id) from chat_messages as latest
                                    where latest.chat_id = chat_messages.chat_id and latest.role = ?
                                )', bindings: [ChatMessageRole::Assistant->value]),
                        ),
                    )),

                Filter::make('period')
                    ->label('Период')
                    ->schema([
                        DatePicker::make('from')->label('С'),
                        DatePicker::make('until')->label('По'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(
                            value: is_string($data['from'] ?? null) ? $data['from'] : null,
                            callback: fn (Builder $query, string $from): Builder => $query->whereDate(column: 'created_at', operator: '>=', value: $from),
                        )
                        ->when(
                            value: is_string($data['until'] ?? null) ? $data['until'] : null,
                            callback: fn (Builder $query, string $until): Builder => $query->whereDate(column: 'created_at', operator: '<=', value: $until),
                        )),
            ])
            ->defaultSort(column: 'last_message_at', direction: 'desc')
            ->recordActions([
                ViewAction::make()->icon('heroicon-o-eye')->iconButton()->tooltip('Просмотр'),
            ]);
    }

    /**
     * Состояние последнего ответа модели в чате.
     */
    private static function lastAnswerStatus(Chat $chat): ?ChatMessageStatus
    {
        $answer = $chat->messages()
            ->where(column: 'role', operator: '=', value: ChatMessageRole::Assistant)
            ->orderByDesc('id')
            ->first();

        return $answer instanceof ChatMessage ? $answer->status : null;
    }
}
