<?php

declare(strict_types=1);

namespace App\Livewire\Audio;

use App\Actions\Audio\CancelAudioGeneration;
use App\Actions\Audio\DeleteAudioGeneration;
use App\Actions\Audio\EstimateAudioGenerationPrice;
use App\Actions\Audio\FindAudioSourceMedia;
use App\Actions\Audio\ListAvailableAudioModels;
use App\Actions\Audio\ResolveAudioDuration;
use App\Actions\Audio\StartAudioGeneration;
use App\Data\Audio\AudioGenerationRequestData;
use App\Data\Audio\AudioGenerationStartResultData;
use App\Data\Audio\AudioModelOptionData;
use App\Data\Audio\AudioVoiceOptionData;
use App\Enums\AudioKind;
use App\Enums\AudioOperation;
use App\Enums\AudioRangeForm;
use App\Enums\AudioSourceFileKind;
use App\Enums\MediaGenerationRefusalReason;
use App\Enums\MediaGenerationStatus;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\User;
use App\Models\VideoGeneration;
use App\Support\AudioPricing;
use App\Support\Money;
use App\Support\Seo\Seo;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\MessageBag;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use TallStackUi\Traits\Interactions;

/**
 * Раздел аудио: форма генерации и история с деталями. Пользователь видит
 * только свои генерации, а результат доходит независимо от открытой вкладки —
 * страница опрашивает состояние, пока среди генераций есть незавершённые.
 *
 * Вид ограничивает список моделей, а форма показывает поля выбранной
 * модели: текст, текст песни, голос и длительность там, где модель
 * их принимает. У видов, начинающихся с готового файла, вместо них загрузка
 * файла или выбор из своей истории, и цена появляется, как только прочитана
 * его длительность.
 */
#[Layout('components.layouts.app')]
#[Title('Аудио')]
final class Audios extends Component
{
    use Interactions, WithFileUploads, WithPagination;

    /**
     * Сколько генераций показывает одна страница истории. Столько же
     * показывает страница истории транзакций: одна мера на всё приложение.
     */
    private const int GENERATIONS_PER_PAGE = 20;

    /** Предел размера загружаемого файла в килобайтах: тот же, что у роликов. */
    private const int MAX_SOURCE_KILOBYTES = 102_400;

    /**
     * Сколько готовых генераций своей истории предлагается источником.
     * Предел объявлен подписью списка: без неё пользователь искал бы
     * в нём запись, до которой список не достаёт.
     */
    private const int SOURCE_CANDIDATES_LIMIT = 30;

    /**
     * Предел пары чисел операции в секундах. Своих границ схема входа
     * для неё не объявляет, а колонка в базе — обычное четырёхбайтовое
     * целое: без предела число длиннее десяти цифр обрывало бы запуск
     * ошибкой СУБД вместо подписи под полем. Суток заведомо хватает
     * на любую запись, которая укладывается в предел размера загрузки.
     */
    private const int MAX_RANGE_SECONDS = 86_400;

    /** Открытая генерация; `null` — раздел без деталей. */
    public ?int $generationId = null;

    /**
     * Генерация, названная в адресе страницы. Её удаление уводит
     * пользователя в раздел: адрес остаётся в снимке компонента на весь
     * срок жизни страницы, и следующий же запрос Livewire разобрал бы
     * его заново и не нашёл удалённой записи. Значение заполняет только
     * сервер — менять его из браузера нельзя.
     */
    #[Locked]
    public ?int $pathGenerationId = null;

    public bool $showGeneration = false;

    /**
     * Выбранный вид: озвучка, музыка, эффекты, расшифровка, изменение, звук
     * к видео. Держится в адресе вместе с выбранным источником: иначе
     * перезагрузка страницы с готовым файлом из истории уводила бы
     * в вид по умолчанию, а номер выбранной записи искался бы в чужой
     * истории.
     */
    #[Url(as: 'kind')]
    public string $kind = AudioKind::Speech->value;

    /** Выбранная операция изменения аудио: она сужает перечень моделей. */
    public string $operation = AudioOperation::Rework->value;

    public ?int $audioModelId = null;

    public ?int $audioVoiceId = null;

    /** Язык, по которому отбираются голоса; пустая строка — все языки. */
    public string $language = '';

    /**
     * Основной текст. Имени в самом атрибуте у него нет: подпись поля
     * зависит от вида — «Текст для озвучки», «Описание звучания»,
     * «Подсказка к звуку», — и сообщение об отказе берёт её
     * из `validationAttributes()`.
     */
    #[Validate]
    public string $prompt = '';

    #[Validate(as: 'текст песни')]
    public string $lyrics = '';

    #[Validate(as: 'длительность')]
    public ?int $durationSeconds = null;

    /**
     * Первое число пары: достройка до начала либо начало участка. Имени
     * в самом атрибуте у него нет: подпись поля зависит от формы пары,
     * и сообщение об отказе берёт её из `validationAttributes()`.
     */
    #[Validate]
    public ?int $rangeStartSeconds = null;

    /** Второе число пары: достройка после конца либо конец участка. */
    #[Validate]
    public ?int $rangeEndSeconds = null;

    /** Файл, загруженный пользователем: запись или ролик. */
    #[Validate(as: 'исходный файл')]
    public ?TemporaryUploadedFile $sourceFile = null;

    /**
     * Готовая генерация своей истории, выбранная источником. Держится
     * в адресе: раздел видео отправляет сюда готовый ролик на озвучку,
     * и открытая ссылка обязана привести к той же форме.
     */
    #[Url(as: 'source', except: null)]
    public ?int $sourceGenerationId = null;

    /**
     * Исходный файл, с которого прочитана длительность: `upload:` с именем
     * временного файла у загрузки, `media:` с uuid у выбранного из истории.
     * `null` — чтения ещё не было.
     *
     * Держится полем компонента, а не приватным свойством: выбор источника
     * живёт в адресе и переживает запросы, а приватное свойство Livewire
     * между запросами не сохраняет. С ним форма выкачивала бы тот же файл
     * из объектного хранилища на каждый опрос страницы и на каждую паузу
     * в наборе текста. Значение заполняет только сервер — менять его
     * из браузера нельзя.
     */
    #[Locked]
    public ?string $resolvedSourceKey = null;

    /** Длительность файла из `resolvedSourceKey`; `null` — прочитать не удалось. */
    #[Locked]
    public ?int $resolvedSourceDurationSeconds = null;

    private Guard $guard;

    private ListAvailableAudioModels $listAvailableAudioModels;

    private EstimateAudioGenerationPrice $estimateAudioGenerationPrice;

    private ResolveAudioDuration $resolveAudioDuration;

    private FindAudioSourceMedia $findAudioSourceMedia;

    /**
     * Зависимости приходят на каждом запросе: у Livewire-компонента
     * конструктора нет, а вычисляемым свойствам контейнер аргументы
     * не передаёт.
     */
    public function boot(
        Guard $guard,
        ListAvailableAudioModels $listAvailableAudioModels,
        EstimateAudioGenerationPrice $estimateAudioGenerationPrice,
        ResolveAudioDuration $resolveAudioDuration,
        FindAudioSourceMedia $findAudioSourceMedia,
    ): void {
        $this->guard = $guard;
        $this->listAvailableAudioModels = $listAvailableAudioModels;
        $this->estimateAudioGenerationPrice = $estimateAudioGenerationPrice;
        $this->resolveAudioDuration = $resolveAudioDuration;
        $this->findAudioSourceMedia = $findAudioSourceMedia;
    }

    /**
     * Чужая генерация не открывается: для пользователя её не существует.
     *
     * Вид открытой генерации выставляется до подбора модели: модели
     * отбираются по виду, и подбор, сделанный раньше, оставил бы в форме
     * модель чужого вида — с её полями, её голосом и её ценой. По той же
     * причине вид приходит из адреса: раздел видео отправляет сюда готовый
     * ролик вместе с видом «Звук к видео», а собственный выбор источника
     * переживает перезагрузку страницы в своём виде. Неизвестный вид
     * в адресе равносилен его отсутствию.
     */
    public function mount(?AudioGeneration $generation = null): void
    {
        $this->kind = (AudioKind::tryFrom($this->kind) ?? AudioKind::Speech)->value;

        if ($generation instanceof AudioGeneration) {
            if (! $generation->belongsToUser($this->account())) {
                abort(404);
            }

            $this->generationId = $generation->id;
            $this->pathGenerationId = $generation->id;
            $this->showGeneration = true;
            $this->kind = $generation->kind->value;
        }

        $this->selectFirstModel();
    }

    /**
     * Правила зависят от выбранной модели: текст обязателен там, где модель
     * его принимает, текст песни — там, где без него провайдер отвечает
     * отказом, запись — там, где вид работает с загруженным файлом,
     * а длительность обязана лежать в границах модели.
     *
     * Границы длительности проверяет сервер, а не только разметка поля:
     * значение приходит с клиента, и атрибуты `min` и `max` его не держат.
     * Без проверки длительность вне границ модели дошла бы до запуска
     * и вернулась бы отказом «модель недоступна» — советом, который ошибку
     * в собственном поле не исправляет. Формат и размер записи проверяются
     * по той же причине: отказ провайдера на негодном файле объяснил бы
     * пользователю меньше, чем подпись под полем загрузки.
     *
     * @return array<string, string>
     */
    protected function rules(): array
    {
        $audioModel = $this->selectedModel();

        $requiresPrompt = ! $audioModel instanceof AudioModel || $audioModel->requiresPrompt();

        $requiresLyrics = $audioModel instanceof AudioModel && $audioModel->requiresLyrics();

        $rules = [
            'prompt' => $requiresPrompt ? 'required|string|min:1' : 'nullable|string',
            'lyrics' => ($requiresLyrics ? 'required|string|min:1' : 'nullable|string').'|max:5000',
        ];

        if ($audioModel instanceof AudioModel && $audioModel->requiresSourceFile()) {
            $rules['sourceFile'] = sprintf(
                '%s|file|mimes:%s|max:%d',
                $this->sourceGenerationId === null ? 'required' : 'nullable',
                $this->sourceFileKind($audioModel)->uploadExtensions(),
                self::MAX_SOURCE_KILOBYTES,
            );
        }

        if ($audioModel instanceof AudioModel && $audioModel->rangeForm() instanceof AudioRangeForm) {
            $rules = [...$rules, ...$this->rangeRules($audioModel)];
        }

        if ($audioModel instanceof AudioModel && $audioModel->offersDurationChoice()) {
            $rules['durationSeconds'] = sprintf(
                'required|integer|min:%d|max:%d',
                (int) $audioModel->duration_min,
                (int) $audioModel->duration_max,
            );
        }

        return $rules;
    }

    /**
     * Имена полей в сообщениях об отказе. Основной текст подписан в форме
     * по-разному у разных видов, а пара чисел — по-разному у достройки
     * и у участка, поэтому имя берётся оттуда же, откуда подпись поля:
     * отказ, называющий поле внутренним именем, не говорит пользователю,
     * что именно править.
     *
     * Остальным полям имя даёт атрибут `#[Validate(as: ...)]`: оно у них
     * одно на все модели. Заданное атрибутом имя этот метод не перебивает —
     * Livewire кладёт его поверх, — поэтому у полей, чьё имя зависит
     * от выбора, атрибут имени не несёт.
     *
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        $rangeForm = $this->selectedModel()?->rangeForm();

        return [
            'prompt' => $this->selectedKind()->promptName(),
            'rangeStartSeconds' => $rangeForm?->startName() ?? 'первое число',
            'rangeEndSeconds' => $rangeForm?->endName() ?? 'второе число',
        ];
    }

    /**
     * Правила пары чисел операции. Поля, которого модель не объявила, пара
     * не требует: часть моделей умеет достраивать только после конца записи.
     *
     * Пара обязана заказывать хотя бы секунду работы. Нулевая пара ничего
     * не достраивает и ничего не переделывает, но запуск с ней уходит
     * провайдеру и оплачивается — у модели с ценой за генерацию полной ценой
     * генерации, — поэтому правило не зависит от того, чем модель считает
     * единицы. У модели, которой их даёт сама пара, к этому добавляется
     * второе следствие: нулевую работу нечем ещё и оценить, и отказ запуска
     * назвал бы недоступной вполне доступную модель.
     *
     * Выражается требование по-разному у двух форм пары: у участка это
     * «конец позже начала» — так его и объявляет сама форма методом
     * `requiresOrder()`, — у достройки «хотя бы одно из чисел не ноль»,
     * и недостающая секунда спрашивается у второго числа: достраивают
     * чаще после конца.
     *
     * @return array<string, string>
     */
    private function rangeRules(AudioModel $audioModel): array
    {
        $requiresOrder = $audioModel->rangeForm()?->requiresOrder() ?? false;
        $hasStartField = $audioModel->range_start_field !== null;
        $hasEndField = $audioModel->range_end_field !== null;

        $needsNonZeroSum = ! $requiresOrder;
        $startMinimum = $needsNonZeroSum && ! $hasEndField ? 1 : 0;
        $endMinimum = $needsNonZeroSum && (! $hasStartField || ($this->rangeStartSeconds ?? 0) < 1) ? 1 : 0;

        return [
            'rangeStartSeconds' => $hasStartField
                ? sprintf('required|integer|min:%d|max:%d', $startMinimum, self::MAX_RANGE_SECONDS)
                : 'nullable|integer',
            'rangeEndSeconds' => $hasEndField
                ? sprintf(
                    'required|integer|min:%d|max:%d%s',
                    $endMinimum,
                    self::MAX_RANGE_SECONDS,
                    $requiresOrder && $hasStartField ? '|gt:rangeStartSeconds' : '',
                )
                : 'nullable|integer',
        ];
    }

    /**
     * Модели выбранного вида с примерной ценой.
     *
     * @return array<int, AudioModelOptionData>
     */
    #[Computed]
    public function models(): array
    {
        return $this->listAvailableAudioModels->handle(
            kind: $this->selectedKind(),
            operation: $this->selectedOperation(),
        );
    }

    /**
     * Выбранная операция изменения аудио. У остальных видов операции нет.
     */
    #[Computed]
    public function selectedOperation(): ?AudioOperation
    {
        return $this->selectedKind()->usesOperation()
            ? AudioOperation::tryFrom($this->operation) ?? AudioOperation::Rework
            : null;
    }

    /**
     * Выбранный вид генерации.
     */
    #[Computed]
    public function selectedKind(): AudioKind
    {
        return AudioKind::tryFrom($this->kind) ?? AudioKind::Speech;
    }

    #[Computed]
    public function selectedModel(): ?AudioModel
    {
        if ($this->audioModelId === null) {
            return null;
        }

        $audioModel = AudioModel::query()->find($this->audioModelId);

        return $audioModel instanceof AudioModel && $audioModel->isAvailableForNewRequests() ? $audioModel : null;
    }

    /**
     * Голоса выбранной модели, отобранные по языку.
     *
     * @return array<int, AudioVoiceOptionData>
     */
    #[Computed]
    public function voices(): array
    {
        $audioModel = $this->selectedModel();

        if (! $audioModel instanceof AudioModel) {
            return [];
        }

        return $this->listAvailableAudioModels->voices(
            audioModel: $audioModel,
            language: $this->language === '' ? null : $this->language,
        );
    }

    /**
     * Языки, на которых говорят голоса выбранной модели.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function languages(): array
    {
        $audioModel = $this->selectedModel();

        return $audioModel instanceof AudioModel ? $this->listAvailableAudioModels->languages($audioModel) : [];
    }

    /**
     * Файл прежней генерации, выбранный источником. Чужая, незавершённая
     * и оставшаяся без файлов генерация источником не служит: это решает
     * то же действие, которым проверяет её запуск.
     */
    #[Computed]
    public function sourceMedia(): ?Media
    {
        $audioModel = $this->selectedModel();

        if (! $audioModel instanceof AudioModel || $this->sourceFile !== null) {
            return null;
        }

        return $this->findAudioSourceMedia->handle(
            user: $this->account(),
            audioModel: $audioModel,
            sourceGenerationId: $this->sourceGenerationId,
        );
    }

    /**
     * Готовые генерации своей истории, годные источником для выбранной
     * модели: записи берутся из истории аудио, ролики — из истории видео.
     *
     * @return Collection<int, AudioGeneration|VideoGeneration>
     */
    #[Computed]
    public function sourceCandidates(): Collection
    {
        $audioModel = $this->selectedModel();

        if (! $audioModel instanceof AudioModel || ! $audioModel->requiresSourceFile()) {
            /** @var Collection<int, AudioGeneration|VideoGeneration> $empty */
            $empty = new Collection;

            return $empty;
        }

        if ($this->sourceFileKind($audioModel)->isVideo()) {
            /** @var Collection<int, AudioGeneration|VideoGeneration> $videos */
            $videos = $this->finishedGenerations(
                query: VideoGeneration::query(),
                collection: VideoGeneration::RESULT_COLLECTION,
            )->get();

            return $videos;
        }

        /** @var Collection<int, AudioGeneration|VideoGeneration> $records */
        $records = $this->finishedGenerations(
            query: AudioGeneration::query(),
            collection: AudioGeneration::RESULT_COLLECTION,
        )->get();

        return $records;
    }

    /**
     * Свежие готовые генерации пользователя, у которых остался файл
     * результата: из них выбирается исходный файл. Условия у истории аудио
     * и истории видео одни и те же, поэтому они задаются построителю,
     * а сам он возвращается вызывающему — так тип записи остаётся своим.
     *
     * Наличие файла проверяет сам запрос, а не отбор в памяти: у расшифровки
     * файла результата нет вовсе, а разделение складывает дорожки своей
     * коллекцией, и пачка таких генераций подряд съела бы предел выборки
     * целиком — годные записи истории до выбора не дошли бы.
     *
     * @template TGeneration of AudioGeneration|VideoGeneration
     *
     * @param  Builder<TGeneration>  $query
     * @return Builder<TGeneration>
     */
    private function finishedGenerations(Builder $query, string $collection): Builder
    {
        return $query->with('media')
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->where(column: 'status', operator: '=', value: MediaGenerationStatus::Succeeded)
            ->whereHas(relation: 'media', callback: static function (Builder $media) use ($collection): void {
                $media->where(column: 'collection_name', operator: '=', value: $collection);
            })
            ->orderByDesc('id')
            ->limit(self::SOURCE_CANDIDATES_LIMIT);
    }

    /**
     * Длительность, по которой считается цена: заказанная у моделей,
     * предлагающих её полем, и длительность исходного файла у видов,
     * которые с него начинаются. Тот же расчёт делает запуск — иначе
     * показанная и удержанная суммы разошлись бы.
     *
     * Прочитанное держится полями компонента и переживает запросы: файл
     * тот же, пока пользователь не выбрал другой, а каждое чтение — это
     * выкачивание файла до 100 МБ из объектного хранилища и разбор его
     * контейнера. Кэша вычисляемого свойства здесь мало вдвойне: он живёт
     * один запрос, а страница шлёт их и опросом состояния, и на каждую паузу
     * в наборе текста, — и помнит лишь не-`null` значение, тогда как негодная
     * запись даёт как раз `null`.
     */
    #[Computed]
    public function sourceDurationSeconds(): ?int
    {
        $audioModel = $this->selectedModel();

        if (! $audioModel instanceof AudioModel) {
            return null;
        }

        $sourceKey = $this->sourceKey($audioModel);

        if ($sourceKey !== null && $sourceKey === $this->resolvedSourceKey) {
            return $this->resolvedSourceDurationSeconds;
        }

        $seconds = $this->resolveAudioDuration->handle(
            audioModel: $audioModel,
            durationSeconds: $this->durationSeconds,
            sourceFile: $this->sourceFile,
            sourceMedia: $this->sourceMedia(),
        );

        if ($sourceKey !== null) {
            $this->resolvedSourceKey = $sourceKey;
            $this->resolvedSourceDurationSeconds = $seconds;
        }

        return $seconds;
    }

    /**
     * Чем сейчас задан исходный файл. `null` — длительность из файла
     * не читается либо файла ещё нет: запоминать нечего, а заказанная
     * длительность приходит полем формы и чтения не требует.
     */
    private function sourceKey(AudioModel $audioModel): ?string
    {
        if (! $audioModel->readsDurationFromSourceFile()) {
            return null;
        }

        if ($this->sourceFile !== null) {
            return 'upload:'.$this->sourceFile->getFilename();
        }

        $sourceMedia = $this->sourceMedia();

        return $sourceMedia instanceof Media ? 'media:'.$sourceMedia->uuid : null;
    }

    /**
     * Прочитана ли длительность исходного файла. Пока она не прочитана,
     * цену объявить нечем, и это единственный отказ, о котором виды
     * с готовым файлом сообщают до запуска.
     */
    #[Computed]
    public function isSourceUnreadable(): bool
    {
        $audioModel = $this->selectedModel();
        $errors = $this->getErrorBag();

        return $audioModel instanceof AudioModel
            && $audioModel->readsDurationFromSourceFile()
            && ($this->sourceFile !== null || $this->sourceMedia() instanceof Media)
            && ($errors instanceof MessageBag ? ! $errors->has('sourceFile') : true)
            && $this->sourceDurationSeconds() === null;
    }

    /**
     * Отказала ли проверка самому исходному файлу: негодный тип или размер
     * сверх предела. Длительность такого файла приложение иногда читает —
     * ролик в поле записи разбирается тем же способом, что и запись, —
     * но запуска не будет, и названная рядом с отказом сумма обещала бы
     * удержание, которого не случится.
     */
    private function isSourceFileRejected(): bool
    {
        $errors = $this->getErrorBag();

        return $errors instanceof MessageBag && $errors->has('sourceFile');
    }

    /**
     * Сколько записей показывает список готовых генераций своей истории:
     * подпись списка называет предел вслух.
     */
    #[Computed]
    public function sourceCandidatesLimit(): int
    {
        return self::SOURCE_CANDIDATES_LIMIT;
    }

    /**
     * Верхняя граница числовых полей пары: та же, что держит серверная
     * проверка. Браузер подсказывает её до отправки формы.
     */
    #[Computed]
    public function rangeMaxSeconds(): int
    {
        return self::MAX_RANGE_SECONDS;
    }

    /**
     * Имя выбранного исходного файла. Загруженный с устройства называется
     * своим именем, взятый из истории — описанием той генерации: поле
     * загрузки браузера после перерисовки формы своё имя показывать
     * перестаёт, и без этой подписи непонятно, остался ли файл на месте.
     */
    #[Computed]
    public function sourceFileName(): ?string
    {
        if ($this->sourceFile !== null) {
            return $this->sourceFile->getClientOriginalName();
        }

        return $this->sourceMedia() instanceof Media ? 'Готовое из своей истории' : null;
    }

    /**
     * Подпись поля исходного файла: запись или ролик.
     */
    #[Computed]
    public function sourceFileTitle(): string
    {
        $audioModel = $this->selectedModel();

        return $audioModel instanceof AudioModel ? $this->sourceFileKind($audioModel)->title() : 'Файл';
    }

    /**
     * Расширения, которые предлагает выбрать браузер.
     */
    #[Computed]
    public function sourceFileAccept(): string
    {
        $audioModel = $this->selectedModel();

        return $audioModel instanceof AudioModel ? $this->sourceFileKind($audioModel)->uploadAccept() : '';
    }

    /**
     * Подсказка под полем загрузки: форматы и предел размера.
     */
    #[Computed]
    public function sourceFileHint(): string
    {
        $audioModel = $this->selectedModel();

        if (! $audioModel instanceof AudioModel) {
            return '';
        }

        return sprintf(
            '%s, не больше %d МБ.%s',
            $this->sourceFileKind($audioModel)->uploadFormats(),
            intdiv(num1: self::MAX_SOURCE_KILOBYTES, num2: 1024),
            $audioModel->kind === AudioKind::Transcription ? ' Язык определит сама модель.' : '',
        );
    }

    /**
     * Длиннее ли исходный файл того, что модель берёт за один запуск.
     * Предел виден пользователю до запуска: отказ провайдера объяснил бы
     * ему меньше.
     */
    #[Computed]
    public function isSourceTooLong(): bool
    {
        $audioModel = $this->selectedModel();
        $seconds = $this->sourceDurationSeconds();

        return $audioModel instanceof AudioModel
            && $seconds !== null
            && ! $audioModel->acceptsSourceDuration($seconds);
    }

    /**
     * Примерная цена генерации при введённых данных. Файл, который приложение
     * не прочитало, который отвергла проверка поля или который длиннее того,
     * что берёт модель, цены не имеет: такую генерацию запуск не примет,
     * и названная рядом с отказом сумма обещала бы удержание, которого
     * не будет.
     */
    #[Computed]
    public function estimatedPrice(): ?int
    {
        $audioModel = $this->selectedModel();

        if (! $audioModel instanceof AudioModel
            || $this->isSourceUnreadable()
            || $this->isSourceFileRejected()
            || $this->isSourceTooLong()
        ) {
            return null;
        }

        return $this->estimateAudioGenerationPrice->handle(
            audioModel: $audioModel,
            promptCharacters: $audioModel->acceptsPrompt() ? mb_strlen($this->prompt) : 0,
            durationSeconds: AudioPricing::billedSeconds(
                audioModel: $audioModel,
                durationSeconds: $this->sourceDurationSeconds(),
                rangeStartSeconds: $this->rangeStartSeconds,
                rangeEndSeconds: $this->rangeEndSeconds,
            ),
        );
    }

    /**
     * История генераций пользователя: свежие сверху, страницами. Показываются
     * все генерации, а не последние несколько десятков: собственный адрес
     * прежней генерации пользователю взять неоткуда, и без перехода
     * по страницам она пропадала бы из приложения совсем.
     *
     * @return LengthAwarePaginator<int, AudioGeneration>
     */
    #[Computed]
    public function generations(): LengthAwarePaginator
    {
        return AudioGeneration::query()
            ->with(['audioModel', 'audioVoice', 'media'])
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->orderByDesc('id')
            ->paginate(self::GENERATIONS_PER_PAGE);
    }

    #[Computed]
    public function selectedGeneration(): ?AudioGeneration
    {
        if ($this->generationId === null) {
            return null;
        }

        return AudioGeneration::query()
            ->with(['audioModel', 'audioVoice', 'media'])
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->find($this->generationId);
    }

    /**
     * Есть ли незавершённые генерации: пока они есть, страница опрашивает
     * их состояние.
     */
    #[Computed]
    public function hasPendingGenerations(): bool
    {
        return AudioGeneration::query()
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->whereIn(column: 'status', values: MediaGenerationStatus::pending())
            ->exists();
    }

    /**
     * Смена вида начинает форму заново: у видов разные модели и разные поля.
     */
    public function setKind(string $kind): void
    {
        $this->kind = (AudioKind::tryFrom($kind) ?? AudioKind::Speech)->value;
        $this->operation = AudioOperation::Rework->value;
        $this->audioModelId = null;
        $this->audioVoiceId = null;
        $this->language = '';
        $this->prompt = '';
        $this->lyrics = '';
        $this->durationSeconds = null;
        $this->rangeStartSeconds = null;
        $this->rangeEndSeconds = null;
        $this->sourceFile = null;
        $this->sourceGenerationId = null;
        $this->resetErrorBag();

        unset(
            $this->models,
            $this->selectedKind,
            $this->selectedOperation,
            $this->selectedModel,
            $this->voices,
            $this->languages,
        );

        $this->forgetSourceDuration();

        $this->selectFirstModel();
    }

    /**
     * Смена операции начинает выбор модели заново: у операций свои модели
     * и свои поля.
     */
    public function setOperation(string $operation): void
    {
        $this->operation = (AudioOperation::tryFrom($operation) ?? AudioOperation::Rework)->value;
        $this->audioModelId = null;
        $this->prompt = '';
        $this->rangeStartSeconds = null;
        $this->rangeEndSeconds = null;
        $this->resetErrorBag();

        unset($this->models, $this->selectedOperation, $this->selectedModel);

        $this->selectFirstModel();
    }

    /**
     * Выбор модели подставляет её длительность по умолчанию и первый голос.
     *
     * Ошибка длительности снимается вместе с подстановкой: сообщение называет
     * границу прежней модели, а подставленное значение заведомо верное.
     * Само присваивание проверку не запускает — она идёт только на правку
     * поля пользователем, — поэтому чужое сообщение висело бы над верным
     * значением до следующего ввода.
     *
     * Модели, которая исходного файла не принимает, он не достаётся вовсе:
     * форма загрузки у неё с экрана пропадает, и оставленный файл ушёл бы
     * к провайдеру полем чужого назначения и был бы прикреплён к генерации,
     * которой он не нужен. Модель, которая файл принимает, получает его
     * вместе с уже прочитанной длительностью: она относится к файлу,
     * а не к модели, и перечитывать его при переборе моделей незачем.
     */
    public function selectModel(int $audioModelId): void
    {
        $this->audioModelId = $audioModelId;
        $this->audioVoiceId = null;
        $this->language = '';
        $this->lyrics = '';
        unset($this->selectedModel, $this->voices, $this->languages);

        $audioModel = $this->selectedModel();

        $this->durationSeconds = $audioModel instanceof AudioModel
            ? $this->listAvailableAudioModels->defaultDurationSeconds($audioModel)
            : null;
        $this->rangeStartSeconds = null;
        $this->rangeEndSeconds = null;

        $this->resetErrorBag(['durationSeconds', 'rangeStartSeconds', 'rangeEndSeconds']);

        $this->selectFirstVoice();

        if ($audioModel instanceof AudioModel && ! $audioModel->requiresSourceFile()) {
            $this->clearSourceFile();

            return;
        }

        $this->forgetSourceComputations();
    }

    /**
     * Смена языка отбирает голоса заново: выбранный голос мог выпасть
     * из списка.
     */
    public function updatedLanguage(): void
    {
        unset($this->voices);

        $this->selectFirstVoice();
    }

    public function updatedDurationSeconds(): void
    {
        $this->forgetSourceDuration();
    }

    /**
     * Правка пары чисел меняет цену там, где провайдер выставляет счёт
     * за заказанную ею работу, а не за длину записи.
     */
    public function updatedRangeStartSeconds(): void
    {
        unset($this->estimatedPrice);
    }

    public function updatedRangeEndSeconds(): void
    {
        unset($this->estimatedPrice);
    }

    public function updatedPrompt(): void
    {
        unset($this->estimatedPrice);
    }

    /**
     * Загруженный файл сразу читается: его длительность и есть число
     * единиц тарификации, поэтому цена появляется вместе с файлом.
     * Выбранный прежде файл истории при этом снимается: источник один.
     */
    public function updatedSourceFile(): void
    {
        $this->sourceGenerationId = null;

        $this->forgetSourceDuration();
    }

    /**
     * Выбор готового файла своей истории источником. Загруженный файл
     * при этом снимается: источник один.
     */
    public function selectSource(int $generationId): void
    {
        $this->sourceGenerationId = $generationId;
        $this->sourceFile = null;
        $this->resetErrorBag(['sourceFile', 'sourceGenerationId']);

        $this->forgetSourceDuration();
    }

    /**
     * Убрать исходный файл, откуда бы он ни был взят: цена вместе с ним
     * исчезает.
     */
    public function clearSourceFile(): void
    {
        $this->sourceFile = null;
        $this->sourceGenerationId = null;
        $this->resetErrorBag(['sourceFile', 'sourceGenerationId']);

        $this->forgetSourceDuration();
    }

    /**
     * Запуск генерации. Отказ показывается формулировкой причины с её мерой.
     */
    public function startGeneration(StartAudioGeneration $startAudioGeneration): void
    {
        $audioModel = $this->selectedModel();

        if (! $audioModel instanceof AudioModel) {
            $this->addError(name: 'audioModelId', message: 'Выберите доступную модель.');

            return;
        }

        $this->validate();

        $result = $startAudioGeneration->handle(
            user: $this->account(),
            request: new AudioGenerationRequestData(
                audioModelId: $audioModel->id,
                prompt: $audioModel->acceptsPrompt() ? $this->prompt : '',
                lyrics: $this->lyrics === '' ? null : $this->lyrics,
                audioVoiceId: $this->audioVoiceId,
                durationSeconds: $audioModel->offersDurationChoice() ? $this->durationSeconds : null,
                sourceFile: $audioModel->requiresSourceFile() ? $this->sourceFile : null,
                sourceGenerationId: $audioModel->requiresSourceFile() && $this->sourceFile === null
                    ? $this->sourceGenerationId
                    : null,
                rangeStartSeconds: $audioModel->range_start_field === null ? null : $this->rangeStartSeconds,
                rangeEndSeconds: $audioModel->range_end_field === null ? null : $this->rangeEndSeconds,
            ),
        );

        if (! $result->isStarted) {
            $message = $this->refusalMessage(result: $result, audioModel: $audioModel);

            if ($message !== null) {
                $this->addError(
                    name: $audioModel->requiresSourceFile() ? 'sourceFile' : 'prompt',
                    message: $message,
                );
            }

            return;
        }

        $this->prompt = '';
        $this->lyrics = '';
        $this->sourceFile = null;
        $this->sourceGenerationId = null;
        $this->dispatch('account-updated');
        $this->dispatch('audio-generation-started', generationId: $result->generationId);
        $this->toast()->success('Генерация запущена')->send();

        $this->resetPage();

        unset($this->generations, $this->hasPendingGenerations);

        $this->forgetSourceDuration();
    }

    /**
     * Отмена генерации, ещё не ушедшей к провайдеру.
     */
    public function cancelGeneration(int $generationId, CancelAudioGeneration $cancelAudioGeneration): void
    {
        $generation = $this->requireGeneration($generationId);

        $cancelAudioGeneration->handle($generation->id);

        $this->dispatch('account-updated');

        unset($this->generations, $this->selectedGeneration, $this->hasPendingGenerations);
    }

    /**
     * Удаление генерации: из истории она исчезает вместе с файлом,
     * а списание в журнале остаётся.
     *
     * Удалённая генерация, названная в адресе страницы, уводит пользователя
     * в раздел. Адрес страницы лежит в снимке компонента и уходит с каждым
     * запросом Livewire: тот разбирает его заново, а привязка не находит
     * удалённой записи — и на любое следующее действие страница получала бы
     * «не найдено» вместо ответа компонента.
     */
    public function deleteGeneration(int $generationId, DeleteAudioGeneration $deleteAudioGeneration): void
    {
        $deleteAudioGeneration->handle($this->requireGeneration($generationId));

        if ($this->generationId === $generationId) {
            $this->generationId = null;
            $this->showGeneration = false;
        }

        unset($this->generations, $this->selectedGeneration, $this->hasPendingGenerations);

        if ($this->pathGenerationId === $generationId) {
            $this->redirect(url: route('audio.index'), navigate: true);
        }
    }

    /**
     * Открыть детали генерации.
     */
    public function openGeneration(int $generationId): void
    {
        $this->generationId = $this->requireGeneration($generationId)->id;
        $this->showGeneration = true;

        unset($this->selectedGeneration);
    }

    /**
     * Закрыть детали генерации.
     */
    public function closeGeneration(): void
    {
        $this->generationId = null;
        $this->showGeneration = false;

        unset($this->selectedGeneration);
    }

    public function render(Seo $seo): View
    {
        $seo->make(
            title: 'Аудио — ИИмба',
            description: 'Создание аудио в кабинете ИИмбы.',
            keywords: 'аудио ИИмбы',
            robots: 'noindex,follow',
            canonical: null,
            og: null,
            twitter: null,
        );

        return view('livewire.audio.audios');
    }

    /**
     * Забыть прочитанную длительность и всё, что из неё следует: цену
     * и признак негодной записи. Зовётся там, где меняется сам исходный
     * файл: прочитанное относится к нему, и с другим файлом оно неверно.
     */
    private function forgetSourceDuration(): void
    {
        $this->resolvedSourceKey = null;
        $this->resolvedSourceDurationSeconds = null;

        $this->forgetSourceComputations();
    }

    /**
     * Забыть посчитанное по исходному файлу и выбранной модели: цену,
     * показанную длительность, признаки негодной записи и подписи поля
     * загрузки. Сама прочитанная длительность остаётся: файл не менялся,
     * а каждое чтение — это выкачивание файла до 100 МБ из объектного
     * хранилища и разбор его контейнера внутри запроса пользователя.
     */
    private function forgetSourceComputations(): void
    {
        unset(
            $this->estimatedPrice,
            $this->sourceDurationSeconds,
            $this->isSourceUnreadable,
            $this->isSourceTooLong,
            $this->sourceMedia,
            $this->sourceCandidates,
            $this->sourceFileTitle,
            $this->sourceFileAccept,
            $this->sourceFileHint,
            $this->sourceFileName,
        );
    }

    /**
     * Что модель принимает исходным файлом. Без объявленного вида берётся
     * запись: ролик принимает только звук к видео, и его вид объявлен всегда.
     */
    private function sourceFileKind(AudioModel $audioModel): AudioSourceFileKind
    {
        return $audioModel->source_file_kind ?? AudioSourceFileKind::Audio;
    }

    private function selectFirstModel(): void
    {
        $firstModel = $this->models()[0] ?? null;

        if ($firstModel !== null) {
            $this->selectModel($firstModel->id);
        }
    }

    /**
     * Первый голос отобранного списка: без выбранного голоса озвучка
     * не запускается.
     */
    private function selectFirstVoice(): void
    {
        $voices = $this->voices();
        $selected = null;

        foreach ($voices as $voice) {
            if ($voice->id === $this->audioVoiceId) {
                $selected = $voice->id;
            }
        }

        $this->audioVoiceId = $selected ?? ($voices[0]->id ?? null);
    }

    /**
     * Причина отказа словами пользователя: что произошло и что с этим делать.
     *
     * `null` — форма уже сказала это сама: нечитаемый файл и файл длиннее
     * предела модели названы подписью под полем загрузки сразу, как только
     * файл получен, и второе сообщение теми же словами рядом с кнопкой
     * запуска ничего не добавляет.
     */
    private function refusalMessage(AudioGenerationStartResultData $result, AudioModel $audioModel): ?string
    {
        return match ($result->refusalReason) {
            MediaGenerationRefusalReason::ModelUnavailable => 'Модель больше не принимает запросы. Выберите другую.',
            MediaGenerationRefusalReason::ConcurrencyLimit => sprintf(
                'Одновременно выполняется %d генерации. Дождитесь окончания хотя бы одной.',
                $result->pendingCount,
            ),
            MediaGenerationRefusalReason::InsufficientFunds => sprintf(
                'Не хватает %s на балансе. Пополните баланс и повторите запуск.',
                Money::format($result->shortfallAmount),
            ),
            MediaGenerationRefusalReason::VoiceUnavailable => 'Выберите голос: этот больше не доступен.',
            MediaGenerationRefusalReason::PromptTooLong => sprintf(
                'Текст длиннее, чем принимает модель: не больше %d знаков.',
                $audioModel->max_prompt_characters ?? 0,
            ),
            MediaGenerationRefusalReason::SourceFileMissing => sprintf(
                'Загрузите %s или выберите готовую из своей истории.',
                $this->sourceFileKind($audioModel)->isVideo() ? 'ролик' : 'запись',
            ),
            MediaGenerationRefusalReason::SourceAudioUnreadable,
            MediaGenerationRefusalReason::SourceFileTooLong => null,
            null => 'Генерация не запущена. Попробуйте ещё раз.',
        };
    }

    /**
     * Генерация пользователя или отказ: действие над чужой и несуществующей
     * генерацией одинаково недоступно.
     */
    private function requireGeneration(int $generationId): AudioGeneration
    {
        $generation = AudioGeneration::query()
            ->where(column: 'user_id', operator: '=', value: $this->account()->id)
            ->find($generationId);

        if (! $generation instanceof AudioGeneration) {
            abort(404);
        }

        return $generation;
    }

    /**
     * Аккаунт, от имени которого идёт работа с разделом.
     */
    private function account(): User
    {
        $user = $this->guard->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
