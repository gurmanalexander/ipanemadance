/** Даты приходят строкой YYYY-MM-DD без пояса. Считаем их в UTC, чтобы день не сдвигался. */
export const parseDate = (date: string) => new Date(`${date}T00:00:00Z`);

const format = (date: string, options: Intl.DateTimeFormatOptions) =>
    new Intl.DateTimeFormat('ru-RU', { timeZone: 'UTC', ...options }).format(parseDate(date));

/** «29 декабря» */
export const dayMonth = (date: string) => format(date, { day: 'numeric', month: 'long' });

/** «вторник, 29 декабря» */
export const fullDay = (date: string) => format(date, { weekday: 'long', day: 'numeric', month: 'long' });

export const monthName = (date: string) => format(date, { month: 'long' });

export const shortMonth = (date: string) => format(date, { month: 'short' }).replace('.', '');

/** ISO: понедельник — 1, воскресенье — 7. */
export const isoWeekday = (date: string) => parseDate(date).getUTCDay() || 7;

export const addDays = (date: string, days: number) => {
    const result = parseDate(date);
    result.setUTCDate(result.getUTCDate() + days);

    return result.toISOString().slice(0, 10);
};

/** Момент времени в поясе браузера: «29 дек., 14:05». */
export const moment = (iso: string) =>
    new Intl.DateTimeFormat('ru-RU', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(new Date(iso));

export const capitalize = (text: string) => text.charAt(0).toUpperCase() + text.slice(1);

export const plural = (count: number, one: string, few: string, many: string) => {
    const form = new Intl.PluralRules('ru').select(count);

    return form === 'one' ? one : form === 'few' ? few : many;
};

/** Отличается ли время на часах у клиента от времени бизнеса в этот момент. */
export const differsFromLocal = (iso: string, timezone: string) => {
    const time = (timeZone?: string) => new Date(iso).toLocaleString('ru-RU', { timeZone });

    return time() !== time(timezone);
};
