---
title: Перечень видео-моделей fal и их цены по режимам
date: 2026-09-07 20:45
mode: normal
decision_mode: recommend_and_ask
status: superseded
reviewer: none
sources:
  rules: docs/rules.md
  arch: docs/arch.md
  business: [docs/business/models.md, docs/business/video.md, docs/business/billing.md]
  references: []
---

# Перечень видео-моделей fal и их цены по режимам

> **Заменён.** Цены здесь разошлись с фактическими: живой замер
> `2026-09-07_22-16_fal-video-prices-live.md` от 2026-09-07 снял их запросами к платформенному
> API fal и со страниц моделей. Перечень кодов остался верным, цены — нет.

## Суть

Перечень кодов эндпоинтов fal для раздела видео, подтверждённый пользователем по фактическим
данным платформенного каталога fal. Источник для ключа `fal.video_models` и формул
`fal.video_pricing` в `config/fal.php`; план реализации —
`docs/artifacts/plans/2026-09-07_20-34_video-generation-fal.md`.

Всего 40 кодов: 17 создания по тексту, 17 оживления изображения, 6 изменения видео.

## Как читать цены

Все перечисленные модели тарифицируются за секунду ролика: вид формулы — `per_second`.
Цена указана в долларах за секунду и приведена ради сверки: расчёт всегда идёт по цене,
пришедшей от провайдера синхронизацией (`docs/business/models.md`).

Запись «$A → $B» означает разброс цены по значению параметра генерации: `A` — базовое значение,
`B` — максимальное. Множитель количества единиц для значения параметра равен отношению его цены
к базовой цене модели. Где значение параметра названо явно — оно указано в скобках. Где приложение
знает цену не для всех значений, пользователю предлагаются только значения с известной ценой.

Пометка ⬇ — модель дешёвого сегмента.

## Создание по тексту — 17

| Код эндпоинта | Модель | Цена провайдера |
|---|---|---|
| `fal-ai/veo3.1` | Veo 3.1 | $0.20/с без звука, $0.40 со звуком |
| `fal-ai/veo3.1/fast` | Veo 3.1 Fast | $0.10 → $0.15/с |
| `fal-ai/veo3.1/lite` | Veo 3.1 Lite | $0.03 → $0.08/с |
| `fal-ai/kling-video/v3/pro/text-to-video` | Kling v3 Pro | $0.112 → $0.168/с |
| `fal-ai/kling-video/v3/standard/text-to-video` | Kling v3 Standard | $0.084 → $0.126/с |
| `fal-ai/kling-video/v2.5-turbo/pro/text-to-video` | Kling 2.5 Turbo Pro | $0.07/с |
| `bytedance/seedance-2.0/text-to-video` | Seedance 2.0 | $0.3034 (720p) → $0.682 (1080p)/с |
| `bytedance/seedance-2.0/mini/text-to-video` | Seedance 2.0 Mini | $0.0721 → $0.1547/с |
| `alibaba/wan-3.0/text-to-video` | Wan 3.0 | $0.05 → $0.10/с |
| `fal-ai/wan/v2.7/text-to-video` | Wan 2.7 | $0.10 → $0.15/с |
| `fal-ai/wan/v2.2-a14b/text-to-video` | Wan 2.2 A14B | $0.04 → $0.08/с ⬇ |
| `xai/grok-imagine-video/text-to-video` | Grok Imagine | $0.05 → $0.07/с ⬇ |
| `google/gemini-omni-flash/v1.1/text-to-video` | Gemini Omni Flash 1.1 | $0.03 (360p) → $0.10 (720p)/с ⬇ |
| `fal-ai/minimax/hailuo-02/standard/text-to-video` | Hailuo 02 Standard | $0.045/с ⬇ |
| `minimax/h3-max/text-to-video` | MiniMax H3 Max | $0.0125 → $0.02/с ⬇ |
| `minimax/h3-max-turbo/text-to-video` | H3 Max Turbo | $0.00625 → $0.01/с ⬇ самая дешёвая |
| `fal-ai/pixverse/v6/text-to-video` | PixVerse V6 | $0.025 → $0.115/с ⬇ |

## Оживление изображения — 17

Те же линейки с путём `/image-to-video`:

| Код эндпоинта | Модель | Цена провайдера |
|---|---|---|
| `fal-ai/veo3.1/image-to-video` | Veo 3.1 | как у создания по тексту |
| `fal-ai/veo3.1/fast/image-to-video` | Veo 3.1 Fast | как у создания по тексту |
| `fal-ai/veo3.1/lite/image-to-video` | Veo 3.1 Lite | как у создания по тексту |
| `fal-ai/kling-video/v3/pro/image-to-video` | Kling v3 Pro | как у создания по тексту |
| `fal-ai/kling-video/v3/standard/image-to-video` | Kling v3 Standard | как у создания по тексту |
| `fal-ai/kling-video/v2.5-turbo/pro/image-to-video` | Kling 2.5 Turbo Pro | как у создания по тексту |
| `bytedance/seedance-2.0/image-to-video` | Seedance 2.0 | как у создания по тексту |
| `bytedance/seedance-2.0/mini/image-to-video` | Seedance 2.0 Mini | как у создания по тексту |
| `alibaba/wan-3.0/image-to-video` | Wan 3.0 | как у создания по тексту |
| `fal-ai/wan/v2.7/image-to-video` | Wan 2.7 | как у создания по тексту |
| `fal-ai/wan/v2.2-a14b/image-to-video` | Wan 2.2 A14B | как у создания по тексту ⬇ |
| `xai/grok-imagine-video/image-to-video` | Grok Imagine | как у создания по тексту ⬇ |
| `google/gemini-omni-flash/v1.1/image-to-video` | Gemini Omni Flash 1.1 | как у создания по тексту ⬇ |
| `fal-ai/minimax/hailuo-02/standard/image-to-video` | Hailuo 02 Standard | $0.017/с на 512p ⬇ |
| `minimax/h3-max/image-to-video` | MiniMax H3 Max | как у создания по тексту ⬇ |
| `minimax/h3-max-turbo/image-to-video` | H3 Max Turbo | как у создания по тексту ⬇ |
| `fal-ai/pixverse/v6/image-to-video` | PixVerse V6 | как у создания по тексту ⬇ |

## Изменение видео — 6

| Код эндпоинта | Модель | Цена провайдера |
|---|---|---|
| `fal-ai/kling-video/o3/pro/video-to-video/edit` | Kling O3 Edit Pro | $0.168/с |
| `fal-ai/kling-video/o3/standard/video-to-video/edit` | Kling O3 Edit Standard | $0.126/с |
| `fal-ai/wan/v2.7/edit-video` | Wan 2.7 Edit | $0.10 → $0.15/с |
| `alibaba/happy-horse/video-edit` | Happy Horse Edit | $0.28 → $0.56/с |
| `xai/grok-imagine-video/edit-video` | Grok Imagine Edit | $0.05 → $0.08/с ⬇ |
| `google/gemini-omni-flash/v1.1/edit` | Gemini Omni Flash Edit | $0.03 → $0.30/с ⬇ |
