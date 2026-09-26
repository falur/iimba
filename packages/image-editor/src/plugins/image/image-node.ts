import Konva from 'konva';
import type { ImageObjectData } from './image-object';
import { applyImageColors, parseImageAppearance } from './appearance';
import { crossOriginSource } from './cross-origin';
import { imageMaskPath } from './masks';

export class ImageNode extends Konva.Image {
    private source: HTMLImageElement | null = null;
    private sourceKey = '';
    private renderKey = '';
    private colorRenderKey = '';
    private colored: HTMLCanvasElement | null = null;
    private disposed = false;
    private data: ImageObjectData;
    constructor(
        data: ImageObjectData,
        private readonly notify: (message: string) => void,
        private readonly previewSize?: number,
    ) {
        super({ image: undefined });
        this.data = data;
    }
    public render(data: ImageObjectData, width: number, height: number): void {
        this.data = data;
        this.size({ width, height });
        const key = `${data.src}|${data.isCrossOrigin}`;
        if (key !== this.sourceKey) {
            this.sourceKey = key;
            this.source = null;
            this.image(undefined);
            this.colorRenderKey = '';
            this.renderKey = '';
            const element = new Image();
            if (data.isCrossOrigin) element.crossOrigin = 'anonymous';
            element.onload = () => {
                if (this.disposed || this.sourceKey !== key) return;
                this.source = element;
                this.paint();
            };
            element.onerror = () => {
                if (!this.disposed && this.sourceKey === key)
                    this.notify(
                        'Изображение не загрузилось. Проверьте ссылку или выберите другой файл.',
                    );
            };
            element.src = crossOriginSource(data.src, data.isCrossOrigin);
        } else this.paint();
    }
    private paint(): void {
        const source = this.source;
        if (!source || this.disposed) return;
        const a = parseImageAppearance(this.data.appearance);
        this.setAttrs({
            image: this.image(),
            shadowEnabled: a.shadowEnabled,
            shadowColor: a.shadowColor,
            shadowBlur: a.shadowBlur,
            shadowOffsetX: a.shadowX,
            shadowOffsetY: a.shadowY,
            shadowOpacity: a.shadowOpacity,
        });
        // Тень рисует Konva: её настройки не меняют пиксели изображения и маски.
        const key = JSON.stringify([
            a.filter,
            a.intensity,
            a.brightness,
            a.contrast,
            a.temperature,
            a.saturation,
            a.vibrance,
            a.shadows,
            a.whites,
            a.blacks,
            a.blur,
            a.borderWidth,
            a.borderColor,
            a.radius,
            a.mask,
            this.width(),
            this.height(),
        ]);
        if (key === this.renderKey) return;
        this.renderKey = key;
        const ratio = this.previewSize
            ? Math.min(1, this.previewSize / Math.max(source.naturalWidth, source.naturalHeight))
            : 1;
        const width = Math.max(1, Math.round(source.naturalWidth * ratio)),
            height = Math.max(1, Math.round(source.naturalHeight * ratio));
        try {
            const colorRenderKey = JSON.stringify([
                width,
                height,
                a.filter,
                a.intensity,
                a.brightness,
                a.contrast,
                a.temperature,
                a.saturation,
                a.vibrance,
                a.shadows,
                a.whites,
                a.blacks,
            ]);
            if (colorRenderKey !== this.colorRenderKey || !this.colored) {
                const canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = height;
                const ctx = canvas.getContext('2d', { willReadFrequently: true });
                if (!ctx) throw new Error('canvas');
                ctx.drawImage(source, 0, 0, width, height);
                if (
                    a.filter !== 'none' ||
                    [
                        a.brightness,
                        a.contrast,
                        a.temperature,
                        a.saturation,
                        a.vibrance,
                        a.shadows,
                        a.whites,
                        a.blacks,
                    ].some((v) => v !== 0)
                ) {
                    const pixels = ctx.getImageData(0, 0, width, height);
                    applyImageColors(pixels.data, a);
                    ctx.putImageData(pixels, 0, 0);
                }
                this.colored = canvas;
                this.colorRenderKey = colorRenderKey;
            }
            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            const ctx = canvas.getContext('2d');
            if (!ctx) throw new Error('canvas');
            const path = imageMaskPath(a.mask, width, height, a.radius);
            ctx.save();
            ctx.clip(path);
            const scale = width / Math.max(1, this.width());
            ctx.filter = a.blur > 0 ? `blur(${a.blur * scale}px)` : 'none';
            ctx.drawImage(this.colored, 0, 0);
            ctx.filter = 'none';
            if (a.borderWidth > 0) {
                ctx.strokeStyle = a.borderColor;
                ctx.lineWidth = a.borderWidth * scale * 2;
                ctx.stroke(path);
            }
            ctx.restore();
            this.image(canvas);
        } catch {
            this.image(source);
            this.notify(
                'Не удалось применить оформление изображения. Проверьте доступ к исходному файлу.',
            );
        }
        this.getLayer()?.batchDraw();
    }
    public override destroy(): this {
        this.disposed = true;
        this.source = null;
        this.colored = null;
        return super.destroy();
    }
}
