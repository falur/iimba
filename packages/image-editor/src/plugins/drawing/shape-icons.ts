import {
    ArrowRight,
    Check,
    Circle,
    Grid3x3,
    Heart,
    MessageCircle,
    Minus,
    Pentagon,
    Plus,
    Spline,
    Square,
    Star,
    Triangle,
} from '@lucide/vue';
import type { Component } from 'vue';
import type { ShapeKind } from './shape-data';

/** Иконка вида фигуры в сетке вкладки: по ней вид узнаётся без подписи. */
export const SHAPE_KIND_ICONS: Readonly<Record<ShapeKind, Component>> = {
    line: Minus,
    arrow: ArrowRight,
    rectangle: Square,
    ellipse: Circle,
    triangle: Triangle,
    polygon: Pentagon,
    star: Star,
    curve: Spline,
    grid: Grid3x3,
    callout: MessageCircle,
    cross: Plus,
    check: Check,
    heart: Heart,
};
