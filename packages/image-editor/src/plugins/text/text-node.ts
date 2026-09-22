import Konva from 'konva';
import { loadTextFont } from './fonts';
import { textEffectLayers, foregroundTextPaint } from './effect-layers';
import {
    displayText,
    textCurvePath,
    textDecoration,
    textFontStyle,
    resizeTextData,
    type TextObjectData,
} from './text-data';

/** Одна надпись остаётся одним объектом сцены, даже когда содержит фон и дугу. */
export class TextNode extends Konva.Group {
    private currentData: TextObjectData;
    private fontKey = '';
    private disposed = false;

    public constructor(
        data: TextObjectData,
        private readonly notify: (message: string) => void,
    ) {
        super();
        this.currentData = data;
    }

    public get data(): TextObjectData {
        return this.currentData;
    }

    public render(data: TextObjectData, width: number): void {
        this.currentData = data;
        this.width(width);
        this.clearCache();
        this.destroyChildren();

        const e = data.effects;
        const style = {
            fontFamily: data.fontFamily,
            fontSize: data.fontSize,
            fontStyle: textFontStyle(data),
            textDecoration: textDecoration(data),
            ...foregroundTextPaint(data),
            align: data.align,
            lineJoin: e.strokeJoin,
            fillAfterStrokeEnabled: true,
            shadowEnabled: e.shadowEnabled,
            shadowColor: e.shadowColor,
            shadowBlur: e.shadowBlur,
            shadowOffsetX: e.shadowOffsetX,
            shadowOffsetY: e.shadowOffsetY,
            shadowOpacity: e.shadowOpacity,
        };
        const straight = new Konva.Text({
            ...style,
            text: displayText(data),
            width,
            lineHeight: 1.2,
        });
        const glyphs = new Konva.Group();
        let height = straight.height();

        if (e.curveEnabled && e.curveAmount !== 0) {
            const lineHeight = data.fontSize * 1.2;
            let rowY = 0;
            straight.textArr.forEach((line) => {
                const length = Math.max(
                    1,
                    Array.from(line.text).reduce(
                        (sum, letter) => sum + straight.measureSize(letter).width,
                        0,
                    ),
                );
                const offset =
                    data.align === 'center'
                        ? (width - length) / 2
                        : data.align === 'right'
                          ? width - length
                          : 0;
                const path = new Konva.TextPath({
                    ...style,
                    text: line.text,
                    data: textCurvePath(length + 0.5, e.curveAmount, data.fontSize),
                    x: offset,
                    align: 'center',
                });
                const lineBounds = path.getClientRect({ skipShadow: true, skipStroke: true });
                path.y(rowY - lineBounds.y);
                glyphs.add(path);
                rowY += Math.max(lineHeight, lineBounds.height + data.fontSize * 0.2);
            });
            const bounds = glyphs.getClientRect({ skipShadow: true, skipStroke: true });
            glyphs.y(-bounds.y);
            height = Math.max(lineHeight, bounds.height);
            straight.destroy();
        } else {
            glyphs.add(straight);
        }

        // Прозрачная рамка удерживает заданную ширину и позволяет выбирать пробелы.
        this.add(
            new Konva.Rect({
                width,
                height,
                fill: 'rgba(0,0,0,0)',
            }),
        );

        if (e.backgroundEnabled) {
            const bounds = glyphs.getClientRect({ skipShadow: true });
            const left = Math.min(0, bounds.x);
            const right = Math.max(width, bounds.x + bounds.width);
            this.add(
                new Konva.Rect({
                    x: left - e.backgroundPadding,
                    y: -e.backgroundPadding,
                    width: right - left + e.backgroundPadding * 2,
                    height: height + e.backgroundPadding * 2,
                    cornerRadius: e.backgroundRadius,
                    fill: e.backgroundColor,
                    opacity: e.backgroundOpacity,
                }),
            );
        }
        const artwork = new Konva.Group();
        for (const paint of textEffectLayers(data)) {
            const copy = glyphs.clone({ listening: false });
            copy.x(glyphs.x() + paint.x);
            copy.y(glyphs.y() + paint.y);
            copy.opacity(paint.opacity);
            const { x: _x, y: _y, opacity: _opacity, ...shapePaint } = paint;
            for (const shape of copy.getChildren()) {
                shape.setAttrs(shapePaint);
            }
            artwork.add(copy);
        }
        if (e.hollowEnabled || e.spliceEnabled) {
            // strokeText обводит и внутренние стыки составных глифов.
            // Вырезаем заливку внутри отдельного кеша, не затрагивая нижние слои.
            const cutout = glyphs.clone({
                x: 0,
                y: 0,
                listening: false,
                globalCompositeOperation: 'destination-out',
            });
            for (const shape of cutout.getChildren()) {
                shape.setAttrs({
                    fill: '#000000',
                    fillEnabled: true,
                    strokeWidth: 0,
                    shadowEnabled: false,
                });
            }
            glyphs.add(cutout);
            glyphs.cache({
                pixelRatio: 2,
                offset: Math.ceil(Math.max(e.hollowWidth, e.spliceWidth)),
            });
        }
        artwork.add(glyphs);
        this.add(artwork);
        this.height(height);

        if (e.blurEnabled && e.blurRadius > 0 && displayText(data).length > 0) {
            artwork.cache({ pixelRatio: 2, offset: Math.ceil(e.blurRadius * 3 + e.strokeWidth) });
            artwork.filters([Konva.Filters.Blur]);
            artwork.blurRadius(e.blurRadius);
        }

        this.getLayer()?.batchDraw();

        const fontKey = `${data.fontFamily}|${data.weight}|${data.italic}`;
        if (fontKey !== this.fontKey) {
            this.fontKey = fontKey;
            void loadTextFont(data)
                .then(() => {
                    if (!this.disposed && this.fontKey === fontKey) {
                        this.render(this.currentData, this.width());
                    }
                })
                .catch(() => {
                    if (!this.disposed) {
                        this.notify('Не удалось загрузить шрифт. Попробуйте выбрать его повторно.');
                    }
                });
        }
    }

    public previewResize(mode: 'width' | 'scale'): void {
        const factor = Math.abs(this.scaleX());
        const data = mode === 'scale' ? resizeTextData(this.currentData, factor) : this.currentData;
        const width = Math.max(1, this.width() * factor);
        this.scale({ x: 1, y: 1 });
        this.render(data, width);
    }

    public override destroy(): this {
        this.disposed = true;
        return super.destroy();
    }
}
