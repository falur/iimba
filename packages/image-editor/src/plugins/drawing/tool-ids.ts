/**
 * Имена инструментов холста в реестре. Они живут отдельно от самих
 * инструментов: набор настроек выбирается по имени, а инструмент выбирает
 * настройки — ссылаться друг на друга им было бы не на чем.
 */
export const BRUSH_TOOL_ID = 'brush';
export const ERASER_TOOL_ID = 'eraser';
export const EYEDROPPER_TOOL_ID = 'eyedropper';
export const SHAPE_TOOL_ID = 'shape';
