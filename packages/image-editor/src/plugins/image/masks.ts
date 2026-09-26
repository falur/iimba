/** Единый контур для маски и её границы; координаты относительны к рамке слоя. */
export function imageMaskPath(mask: string, width: number, height: number, radius: number): Path2D {
    const path = new Path2D();
    const polygon = (points: number[][]) => {
        points.forEach(([x, y], i) => {
            if (i === 0) path.moveTo(x! * width, y! * height);
            else path.lineTo(x! * width, y! * height);
        });
        path.closePath();
    };
    if (mask === 'ellipse')
        path.ellipse(width / 2, height / 2, width / 2, height / 2, 0, 0, Math.PI * 2);
    else if (mask === 'triangle')
        polygon([
            [0.5, 0],
            [1, 1],
            [0, 1],
        ]);
    else if (mask === 'diamond')
        polygon([
            [0.5, 0],
            [1, 0.5],
            [0.5, 1],
            [0, 0.5],
        ]);
    else if (['pentagon', 'hexagon', 'star'].includes(mask)) {
        const count = mask === 'pentagon' ? 5 : mask === 'hexagon' ? 6 : 10;
        polygon(
            Array.from({ length: count }, (_, i) => {
                const angle = -Math.PI / 2 + (i * Math.PI * 2) / count;
                const r = mask === 'star' && i % 2 === 1 ? 0.23 : 0.5;
                return [0.5 + Math.cos(angle) * r, 0.5 + Math.sin(angle) * r];
            }),
        );
    } else if (mask === 'heart') {
        path.moveTo(width * 0.5, height * 0.95);
        path.bezierCurveTo(
            -width * 0.25,
            height * 0.45,
            0,
            -height * 0.15,
            width * 0.5,
            height * 0.22,
        );
        path.bezierCurveTo(
            width,
            -height * 0.15,
            width * 1.25,
            height * 0.45,
            width * 0.5,
            height * 0.95,
        );
        path.closePath();
    } else if (mask === 'blob') {
        path.moveTo(width * 0.18, height * 0.03);
        path.bezierCurveTo(
            width * 0.48,
            -height * 0.06,
            width * 1.04,
            height * 0.02,
            width * 0.98,
            height * 0.33,
        );
        path.bezierCurveTo(
            width * 0.9,
            height * 0.62,
            width * 0.56,
            height * 1.07,
            width * 0.25,
            height * 0.97,
        );
        path.bezierCurveTo(
            -width * 0.07,
            height * 0.88,
            -width * 0.03,
            height * 0.15,
            width * 0.18,
            height * 0.03,
        );
        path.closePath();
    } else if (mask === 'wave') {
        path.moveTo(0, height * 0.08);
        path.bezierCurveTo(
            width * 0.35,
            -height * 0.15,
            width * 0.65,
            height * 0.25,
            width,
            height * 0.08,
        );
        path.lineTo(width, height * 0.92);
        path.bezierCurveTo(
            width * 0.65,
            height * 1.15,
            width * 0.35,
            height * 0.75,
            0,
            height * 0.92,
        );
        path.closePath();
    } else if (mask === 'arch') {
        path.moveTo(0, height);
        path.lineTo(0, height * 0.5);
        path.bezierCurveTo(0, -height * 0.16, width, -height * 0.16, width, height * 0.5);
        path.lineTo(width, height);
        path.closePath();
    } else
        path.roundRect(
            0,
            0,
            width,
            height,
            ((Math.min(width, height) / 2) * (mask === 'rounded' ? Math.max(25, radius) : radius)) /
                100,
        );
    return path;
}
