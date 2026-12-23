export type BookingFormat = 'individual' | 'group';

/** На странице ошибки общих данных нет: запрос мог прерваться до сессии. */
export interface Shared {
    user?: { first_name: string; last_name: string; phone: string; phone_label: string; is_admin: boolean } | null;
    otp: { length: number; test_code: string | null };
    notice?: { success: string | null; error: string | null };
    [key: string]: unknown;
}

export interface Slot {
    starts_at: string;
    time: string;
    end_time: string;
    format: BookingFormat;
    capacity: number;
    free: number;
}

export interface Day {
    date: string;
    slots: Slot[];
}

export interface Interval {
    weekday: number;
    starts_at: string;
    ends_at: string;
    format: BookingFormat;
    capacity: number;
}

export interface MyBooking {
    id: string;
    starts_at: string;
    title: string;
    slug: string;
    date: string;
    time: string;
    end_time: string;
    timezone: string;
    timezone_label: string;
    format: BookingFormat;
    status: 'active' | 'cancelled';
    cancelled_by: 'client' | 'admin' | null;
    cancellable: boolean;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
}
