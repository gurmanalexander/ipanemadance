import type { Interval } from './types';

export const WEEKDAYS = ['Понедельник', 'Вторник', 'Среда', 'Четверг', 'Пятница', 'Суббота', 'Воскресенье'];
export const SLOT_MINUTES = 60;

export const toMinutes = (time: string) => {
    const [hours = 0, minutes = 0] = time.split(':').map(Number);

    return hours * 60 + minutes;
};

export const toTime = (minutes: number) =>
    `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;

/** Время начала записей, которые получатся из интервала. */
export const slotTimes = (interval: Interval) => {
    const times: string[] = [];

    for (let start = toMinutes(interval.starts_at); start + SLOT_MINUTES <= toMinutes(interval.ends_at); start += SLOT_MINUTES) {
        times.push(toTime(start));
    }

    return times;
};

/** Варианты для списка с шагом 30 минут. Сохранённое нестандартное время остаётся в списке. */
export const timeOptions = (from: number, to: number, current: string) => {
    const options = [];

    for (let minutes = Math.ceil(from / 30) * 30; minutes <= to; minutes += 30) {
        options.push(toTime(minutes));
    }

    return options.includes(current) ? options : [...options, current].sort();
};
