---
date: 2026-09-27 15:44
status: done
---

# Just do it: «Ваша студия. Ваши правила.»

## Запрос
Заменить блок «Одна идея — три шага» на витрину мультимедийной студии. После обсуждения пользователь выбрал концепт «Что создадим сегодня?» — конкретные задачи с выразительными примерами.

Итоговое решение после сравнения: использовать только второй концепт «Ваша студия. Ваши правила.» в первом экране рядом с основным заголовком. Ниже сохранена история выполненных вариантов.

## Учтённый контекст
- `docs/rules.md`, `docs/arch.md` — правила и архитектура проекта.
- `docs/references.md`, `docs/deploy.md`, стартовый бриф — обязательный проектный контекст.
- `docs/business/about.md`, `docs/business/audio.md` — действующие возможности продукта.
- `resources/views/livewire/home.blade.php`, `routes/web.php` — расположение блока и существующие маршруты инструментов.

## Что сделано
| # | Действие или файл | Результат |
|---|-------------------|-----------|
| 1 | `resources/views/components/landing-demo.blade.php` | Полностью заменена концепция: пять плиток — обложка трека, иллюстрация, видеоролик, озвучка и пост для соцсетей. |
| 2 | Визуальные примеры | Добавлены векторная обложка, цветочная иллюстрация и звуковая волна; существующий горный кадр использован для видеоролика. |
| 3 | Переходы | Плитки ведут в редактор изображений, генерацию изображений, видео, аудио и чаты. Гостя встречает существующий экран входа. |
| 4 | `resources/js/app.js` | Убрано подключение прежней автоматической демонстрации. |
| 5 | `resources/views/components/landing-workspace.blade.php` | По дополнительному запросу добавлен второй концепт «Ваша студия. Ваши правила.»: коллаж сценария, обложки, видеокадра и звуковой дорожки. |
| 6 | `resources/views/livewire/home.blade.php` | Второй концепт размещён непосредственно под первым в той же колонке. Первый вариант сохранён. |
| 7 | Итоговый выбор | Рабочий стол перенесён на место единственного блока в первом экране. Плитки задач и неиспользуемый `landing-demo.blade.php` удалены. |

## Проверки
| Команда или сценарий | Результат | Заметки |
|----------------------|-----------|---------|
| `make npm ARGS='exec vp build'` | ✓ | Сборка приложения завершена. Предупреждения об optional fontaine и размере пакета редактора. |
| Браузер: 1280 × 900 и 375 × 850 | ✓ | Проверены десктопная колонка, мобильная сетка, читаемость подписей. Временный размер окна сброшен. |
| Нажатие «Обложку для трека» гостем | ✓ | Открылся экран входа. Затем возвращена главная страница. |
| `git diff --check` | ✓ | Ошибок форматирования нет. |
| Новые автоматические тесты | Не требуются | Изменены оформление, тексты и ссылки на существующие маршруты. |
| Второй концепт: браузер 1280 × 900 и 375 × 900 | ✓ | Оба блока присутствуют; проверены композиция, перекрытия и читаемость текста на мобильном экране. |
| Итоговый первый экран: браузер 1280 × 900 | ✓ | Рабочий стол рядом с заголовком; проверено наличие одного заголовка выбранного концепта и отсутствие заголовка прежнего. Размер окна восстановлен. Новых стилей при перестановке не добавлено. |

Предыдущая версия блока была проверена сборкой и 8 тестами старой демонстрации. Проверка `view:cache` тогда не завершилась: запуск через make остановился из-за MinIO, прямой запуск был прерван после долгого ожидания. Для текущей версии шаблон успешно отрисован в браузере.

## Осталось
Ничего. Сборка `make npm ARGS='exec vp build'` и `git diff --check` прошли. В браузере подтверждены работа анимации `landing-photo-float`, пауза при наведении, выпрямление и увеличение фотографии до 1.08, возобновление движения после ухода указателя. Уменьшение движения учтено CSS-медиазапросом; отдельно настройка системы не переключалась.

## Расстояния и анимация фотографий

По последнему комментарию удалена подпись под фотографиями «Создано с помощью ИИ. Вдохновляйтесь и пробуйте своё.». Отсутствие текста подтверждено в браузере после обновления, `git diff --check` пройден.

Следующее дополнение: под фотографиями добавлен `resources/views/components/landing-media-tools.blade.php` — три наклонённые карточки чатов, видео и аудио с визуальными примерами диалога, видеокадра и звуковой волны. Карточки используют существующую анимацию и ведут в соответствующие разделы. Добавлены доступные названия ссылок и видимый клавиатурный фокус.

Проверки дополнения: `make npm ARGS='exec vp build'` и `git diff --check` прошли. В браузере проверены карточки при ширине 1405 и 375 пикселей, названия и адреса всех трёх ссылок, клавиатурный фокус. Мини-диалог сокращён для мобильной ширины; текст не перекрывает подпись. Размер окна восстановлен. Ничего не осталось.

Последний выбор пользователя: оставлен один ряд — портрет, медуза, космонавт на прежнем месте машины. Нижний ряд убран, высота коллажа сокращена до одного ряда. Анимации сохранены, неиспользуемые задержки для карточек 4–6 удалены. Сборка прошла, итог проверен в браузере. Файлы ранее созданных изображений сохранены для возможного повторного использования.

- По уточнению пользователя ширина каждой фотографии уменьшена с 33% до 28%, между карточками появились промежутки, наклоны ограничены 3°, тени смягчены. Раскладка проверена в браузере и на мобильной ширине 375 пикселей.
- Добавлена CSS-анимация лёгкого плавания со сдвинутыми фазами для шести фотографий. При наведении на коллаж плавание приостанавливается, выбранная фотография выпрямляется, увеличивается на 8% и поднимается над соседями.
- Hover-эффекты ограничены устройствами с точным указателем, все движения отключены при `prefers-reduced-motion: reduce`.

Дополнительная правка: по выбору пользователя главный заголовок заменён на «Творческая студия с силой ИИ». Абзац ниже сохранён без изменений. Новый заголовок подтверждён в браузере; `git diff --check` пройден. Стили не менялись, повторная сборка не требуется.

## Фотоколлаж под текстом

По запросу пользователя левая колонка выровнена по верхнему краю правого блока. Под кнопкой входа добавлен AI-фотоколлаж.

Уточнение пользователя: единый растровый триптих не подходит. Он заменён шестью отдельными квадратными WebP 512 × 512 в `resources/views/components/landing-photo-collage.blade.php`. Каждая карточка имеет собственный наклон и положение, соседние карточки слегка перекрываются. Три исходных сюжета вырезаны из оригинала по прямому запросу пользователя; три новых созданы отдельными вызовами встроенного image_gen. Старый объединённый WebP удалён, оригинал генерации сохранён.

Итоговые файлы в `public/landing-assets/landing/`: `photo-portrait.webp`, `photo-jellyfish.webp`, `photo-car.webp`, `photo-tiger.webp`, `photo-perfume.webp`, `photo-astronaut.webp`.

- Способ генерации: встроенный `image_gen`.
- Первоначальный объединённый файл `creative-photo-collage.webp` (1200 × 600) удалён при замене на шесть карточек. Исходный PNG сохранён в каталоге generated_images.

## Промпты трёх дополнительных фотографий

### tiger

Use case: ads-marketing. Single square photograph, NOT a collage. Create a breathtaking premium wildlife editorial close-up of a white tiger facing camera, luminous blue eyes, detailed white fur with black stripes, wet whiskers, deep emerald jungle leaves framing its face, hard cinematic rim light, rich teal shadows, a few warm sunlit highlights. Photorealistic luxury magazine quality, powerful contrast, striking at thumbnail size, subject centered with room around head for a square crop, no text, no frame, no watermark.

### perfume

Use case: product-mockup. Single square photograph, NOT a collage. Spectacular luxury product campaign: an unbranded sculptural translucent amber perfume bottle sitting on wet glossy black volcanic stone, a fresh cut blood orange beside it, sharp dramatic light refracting through the glass and illuminating orange juice and fine water droplets, deep almost black backdrop with a touch of green leaf. Premium macro studio photography, rich amber-orange against deep black and emerald, crisp beautiful reflections, elegant high contrast, centered bottle fully visible, no labels, no letters, no logos, no watermark.

### astronaut

Use case: ads-marketing. Single square photograph, NOT a collage. Cinematic surreal fashion photograph of a lone astronaut in a beautifully detailed pearlescent white spacesuit, reflective golden visor, standing waist deep in a field of vivid magenta and violet flowers beneath a vast turquoise sky, a distant pink planet above pale mountains. Medium close portrait composition, astronaut centered large and helmet fully visible, realistic photography with tactile fabric, glossy metal and delicate petals. Premium science fiction film still, sophisticated saturated color, strong lighting and contrast, editorial finish, no text, no logos, no watermark.

### Финальный промпт
Ниже — исходный промпт триптиха, из которого извлечены первые три квадратных изображения.

Use case: ads-marketing. Asset type: a single wide photographic triptych collage for an AI multimedia creative studio landing page. Create a spectacular highly polished high contrast premium editorial photography collage, wide 2:1 landscape aspect ratio. Three adjacent photographic panels, no gutters, no borders, no text, no logos, no watermark. Left panel occupies 40%: close-up fashion beauty portrait of an adult woman with a sleek short black bob, oversized translucent electric-blue glasses, dramatic cobalt blue light and warm orange rim lighting, real beautiful skin texture, glossy editorial magazine finish, direct confident gaze, black background. Middle panel occupies 30%: mesmerizing translucent iridescent jellyfish floating in deep black teal ocean, vivid luminous cyan tendrils and hot pink lavender bell, macro underwater photography, gorgeous fine detail. Right panel occupies 30%: unbranded bright tangerine-orange futuristic sports car on a pink salt flat with violet mountains and a huge pale moon, cinematic low camera angle, dramatic sunlight, premium automotive campaign photograph. All three panels must read as expensive photographic art, not vector illustration or generic CGI; lush but controlled color, strong contrast, crisp focal subjects, visual sophistication. Carefully balance the three subjects for a thumbnail display around 580x290 CSS pixels. Crop intentional and compelling.

## Единое оформление карточек изображений

Запрос: добавить фотографиям нижние плашки со стрелками, как у чатов, видео и аудио.

Добавлены нижние плашки «Изображения» со стрелками у всех трёх фотографий. Карточки ведут в images.index, используют сетку и оформление нижнего ряда; квадратные фотографии, наклоны и анимация сохранены.

Проверено: сборка `make npm ARGS="exec vp build"` успешна; `git diff --check` без ошибок; в браузере видны три плашки и корректные ссылки /images, проверен фокус с клавиатуры.

## Узнаваемая карточка видео

Запрос: показать Play и таймлайн вместо абстрактного эскиза.

Карточка видео получила центральный значок Play, метку «ИИ-ВИДЕО», таймкоды 00:03 / 00:08 и шкалу прогресса с бегунком. Это визуальное превью; карточка сохраняет переход в раздел видео. Удалены текст «Добавьте движение» и декоративные прямоугольники.

Проверено: сборка ассетов, `git diff --check`, внешний вид в браузере и фокус карточки с клавиатуры.
