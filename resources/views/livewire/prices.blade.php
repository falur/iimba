@use('App\Support\Money')

<div class="space-y-8 py-6 sm:py-10">
<div class="space-y-5">
    <x-badge text="Прозрачная стоимость" color="indigo" light round />
    <h1 class="text-4xl font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-6xl">Цены</h1>
</div>
<div class="rounded-3xl border border-white/70 bg-white/65 p-6 leading-relaxed text-slate-700 shadow-xl shadow-indigo-950/5 backdrop-blur-2xl dark:border-white/20 dark:bg-slate-950/45 dark:text-zinc-300 sm:p-9">

    <p class="my-3">
        Расчёты ведутся в рублях с внутреннего баланса: пополняете его на любую сумму
        от {{ Money::format($this->minimumTopUp) }} и платите только за то,
        что использовали. Подписки нет, неиспользованный остаток не сгорает.
    </p>

    <p class="my-3">
        Цены ниже — итоговые, вознаграждение сервиса уже включено. Стоимость конкретного запроса
        сервис показывает до его отправки, а фактическая сумма зависит от объёма обработки:
        для переписок — от длины запроса и ответа, для изображений и видео — от выбранных
        параметров. Порядок расчётов описан в разделе 4
        <a href="{{ route('legal.terms') }}" wire:navigate class="text-zinc-900 dark:text-zinc-100 underline underline-offset-2 hover:no-underline">условий использования</a>.
    </p>

    <h2 class="mt-10 mb-3 text-lg font-semibold text-zinc-900 dark:text-zinc-100">Переписки с языковыми моделями</h2>

    @if ($this->chatModels === [])
        <p class="my-3">Модели временно недоступны.</p>
    @else
        <div class="my-4 overflow-x-auto rounded-xl">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="bg-indigo-50/70 dark:bg-indigo-400/10">
                        <th class="border border-zinc-200 px-3 py-2 text-left font-semibold dark:border-zinc-700">Модель</th>
                        <th class="border border-zinc-200 px-3 py-2 text-left font-semibold dark:border-zinc-700">Запрос, за 1000 токенов</th>
                        <th class="border border-zinc-200 px-3 py-2 text-left font-semibold dark:border-zinc-700">Ответ, за 1000 токенов</th>
                        <th class="border border-zinc-200 px-3 py-2 text-left font-semibold dark:border-zinc-700">Контекст</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($this->chatModels as $model)
                        <tr>
                            <td class="border border-zinc-200 px-3 py-2 align-top dark:border-zinc-700">
                                <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $model->name }}</span>
                                @if ($model->description !== null)
                                    <span class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">{{ $model->description }}</span>
                                @endif
                            </td>
                            <td class="border border-zinc-200 px-3 py-2 align-top whitespace-nowrap dark:border-zinc-700">
                                @if ($model->inputPricePer1000Tokens === 0)
                                    менее 0,01 ₽
                                @else
                                    {{ Money::format($model->inputPricePer1000Tokens) }}
                                @endif
                            </td>
                            <td class="border border-zinc-200 px-3 py-2 align-top whitespace-nowrap dark:border-zinc-700">
                                @if ($model->outputPricePer1000Tokens === 0)
                                    менее 0,01 ₽
                                @else
                                    {{ Money::format($model->outputPricePer1000Tokens) }}
                                @endif
                            </td>
                            <td class="border border-zinc-200 px-3 py-2 align-top whitespace-nowrap dark:border-zinc-700">
                                {{ number_format($model->contextLength, 0, ',', ' ') }} токенов
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2 class="mt-10 mb-3 text-lg font-semibold text-zinc-900 dark:text-zinc-100">Изображения</h2>

    <p class="my-3">
        Указана примерная цена одной генерации при параметрах по умолчанию. Размер, качество
        и число изображений меняют её — точную сумму видно до отправки запроса.
    </p>

    @foreach ([\App\Enums\ImageGenerationMode::TextToImage, \App\Enums\ImageGenerationMode::ImageEdit] as $mode)
        @php($models = $mode === \App\Enums\ImageGenerationMode::TextToImage ? $this->textToImageModels : $this->imageEditModels)

        <h3 class="mt-6 mb-2 text-base font-semibold text-zinc-900 dark:text-zinc-100">{{ $mode->label() }}</h3>

        @if ($models === [])
            <p class="my-3">Модели временно недоступны.</p>
        @else
            <div class="my-4 overflow-x-auto rounded-xl">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="bg-indigo-50/70 dark:bg-indigo-400/10">
                            <th class="border border-zinc-200 px-3 py-2 text-left font-semibold dark:border-zinc-700">Модель</th>
                            <th class="border border-zinc-200 px-3 py-2 text-left font-semibold dark:border-zinc-700">Цена генерации</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($models as $model)
                            <tr>
                                <td class="border border-zinc-200 px-3 py-2 align-top dark:border-zinc-700">
                                    <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $model->name }}</span>
                                    @if ($model->description !== null)
                                        <span class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">{{ $model->description }}</span>
                                    @endif
                                </td>
                                <td class="border border-zinc-200 px-3 py-2 align-top whitespace-nowrap dark:border-zinc-700">
                                    от {{ Money::format($model->estimatedPrice) }} за изображение
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endforeach

    <h2 class="mt-10 mb-3 text-lg font-semibold text-zinc-900 dark:text-zinc-100">Видео</h2>

    <p class="my-3">
        Указана примерная цена при параметрах по умолчанию. Длительность и качество меняют её —
        точную сумму видно до отправки запроса.
    </p>

    @foreach ([\App\Enums\VideoGenerationMode::TextToVideo, \App\Enums\VideoGenerationMode::ImageToVideo, \App\Enums\VideoGenerationMode::VideoToVideo] as $mode)
        @php($models = match ($mode) {
            \App\Enums\VideoGenerationMode::TextToVideo => $this->textToVideoModels,
            \App\Enums\VideoGenerationMode::ImageToVideo => $this->imageToVideoModels,
            \App\Enums\VideoGenerationMode::VideoToVideo => $this->videoToVideoModels,
        })

        <h3 class="mt-6 mb-2 text-base font-semibold text-zinc-900 dark:text-zinc-100">{{ $mode->label() }}</h3>

        @if ($models === [])
            <p class="my-3">Модели временно недоступны.</p>
        @else
            <div class="my-4 overflow-x-auto rounded-xl">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="bg-indigo-50/70 dark:bg-indigo-400/10">
                            <th class="border border-zinc-200 px-3 py-2 text-left font-semibold dark:border-zinc-700">Модель</th>
                            <th class="border border-zinc-200 px-3 py-2 text-left font-semibold dark:border-zinc-700">Цена генерации</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($models as $model)
                            <tr>
                                <td class="border border-zinc-200 px-3 py-2 align-top dark:border-zinc-700">
                                    <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $model->name }}</span>
                                    @if ($model->description !== null)
                                        <span class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">{{ $model->description }}</span>
                                    @endif
                                </td>
                                <td class="border border-zinc-200 px-3 py-2 align-top whitespace-nowrap dark:border-zinc-700">
                                    @if ($model->offersDuration)
                                        от {{ Money::format($model->estimatedPrice) }} за ролик {{ $model->estimatedDurationSeconds }} с
                                    @else
                                        от {{ Money::format($model->estimatedPrice) }} за секунду
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endforeach

    <h2 class="mt-10 mb-3 text-lg font-semibold text-zinc-900 dark:text-zinc-100">Аудио</h2>

    <p class="my-3">
        Указана примерная цена при значениях по умолчанию. У озвучки она зависит от длины текста,
        у музыки и эффектов — от длительности, а у расшифровки, изменения аудио и звука к видео —
        от длительности загруженного файла: точную сумму видно до отправки запроса.
    </p>

    @foreach (\App\Enums\AudioKind::cases() as $audioKind)
        @php($audioModels = match ($audioKind) {
            \App\Enums\AudioKind::Speech => $this->speechModels,
            \App\Enums\AudioKind::Music => $this->musicModels,
            \App\Enums\AudioKind::SoundEffect => $this->soundEffectModels,
            \App\Enums\AudioKind::Transcription => $this->transcriptionModels,
            \App\Enums\AudioKind::AudioEdit => $this->audioEditModels,
            \App\Enums\AudioKind::VideoSound => $this->videoSoundModels,
        })

        <h3 class="mt-6 mb-2 text-base font-semibold text-zinc-900 dark:text-zinc-100">{{ $audioKind->label() }}</h3>

        @if ($audioModels === [])
            <p class="my-3">Модели временно недоступны.</p>
        @else
            <div class="my-4 overflow-x-auto rounded-xl">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="bg-indigo-50/70 dark:bg-indigo-400/10">
                            <th class="border border-zinc-200 px-3 py-2 text-left font-semibold dark:border-zinc-700">Модель</th>
                            <th class="border border-zinc-200 px-3 py-2 text-left font-semibold dark:border-zinc-700">Цена генерации</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($audioModels as $audioModel)
                            <tr>
                                <td class="border border-zinc-200 px-3 py-2 align-top dark:border-zinc-700">
                                    <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $audioModel->name }}</span>
                                    @if ($audioModel->operation !== null)
                                        <span class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">{{ $audioModel->operation->label() }}</span>
                                    @endif
                                    @if ($audioModel->description !== null)
                                        <span class="mt-1 block text-xs text-zinc-500 dark:text-zinc-400">{{ $audioModel->description }}</span>
                                    @endif
                                </td>
                                <td class="border border-zinc-200 px-3 py-2 align-top whitespace-nowrap dark:border-zinc-700">
                                    от {{ Money::format($audioModel->estimatedPrice) }} {{ $audioModel->priceBasisLabel }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endforeach

    <p class="mt-10 text-sm text-zinc-500 dark:text-zinc-400">
        Состав моделей и цены меняются вслед за поставщиками вычислений. Изменённая цена
        применяется к запросам, отправленным после её публикации; стоимость уже выполненных
        запросов не пересчитывается.
    </p>
    </div>
</div>
