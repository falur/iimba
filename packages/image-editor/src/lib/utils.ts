import { type ClassValue, clsx } from 'clsx';
import { twMerge } from 'tailwind-merge';

/**
 * Склеить классы Tailwind так, чтобы поздний класс побеждал ранний
 * в той же группе утилит. Этим помощником пользуются компоненты shadcn-vue.
 */
export function cn(...inputs: ClassValue[]): string {
    return twMerge(clsx(inputs));
}
