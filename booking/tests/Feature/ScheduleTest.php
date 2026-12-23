<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Calendar;
use App\Services\Schedule\Availability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private static function interval(int $weekday, string $from, string $to, string $format = 'individual', int $capacity = 1): array
    {
        return ['weekday' => $weekday, 'starts_at' => $from, 'ends_at' => $to, 'format' => $format, 'capacity' => $capacity];
    }

    /** @return array<string, list<array<string, mixed>>> время => слот, по датам */
    private function slots(Calendar $calendar): array
    {
        return collect(app(Availability::class)->days($calendar->fresh()))
            ->mapWithKeys(fn (array $day) => [$day['date'] => $day['slots']])
            ->all();
    }

    public function test_link_appears_after_first_save_and_never_changes(): void
    {
        $calendar = Calendar::factory()->create(['slug' => null, 'business_name' => 'Студия «Ритм»']);
        $this->actingAs($calendar->user);

        $this->get('/admin')->assertRedirect('/admin/schedule');
        $this->put('/admin/schedule', ['intervals' => [], 'closed_dates' => []])->assertSessionHasErrors('intervals');

        $this->put('/admin/schedule', ['intervals' => [self::interval(1, '10:00', '12:00')], 'closed_dates' => []])->assertSessionHasNoErrors();
        $slug = $calendar->fresh()->slug;
        $this->assertMatchesRegularExpression('/^studiya-ritm-[a-z0-9]{8}$/', $slug);

        $this->put('/admin/schedule', ['intervals' => [self::interval(2, '10:00', '12:00')], 'closed_dates' => []]);
        $this->assertSame($slug, $calendar->fresh()->slug);
        $this->get("/c/{$slug}")->assertOk();
    }

    public function test_each_interval_has_its_own_format(): void
    {
        $calendar = Calendar::factory()->create();

        $this->actingAs($calendar->user)->put('/admin/schedule', [
            'intervals' => [
                self::interval(2, '10:00', '12:00'),
                self::interval(2, '18:00', '19:30', 'group', 12),
            ],
            'closed_dates' => [],
        ])->assertSessionHasNoErrors();

        $slots = $this->slots($calendar)['2027-02-02'];
        $this->assertSame(['10:00', '11:00', '18:00'], array_column($slots, 'time'));
        $this->assertSame(['individual', 'individual', 'group'], array_column($slots, 'format'));
        $this->assertSame([1, 1, 12], array_column($slots, 'free'));
    }

    public function test_individual_interval_always_has_one_place(): void
    {
        $calendar = Calendar::factory()->create();

        $this->actingAs($calendar->user)->put('/admin/schedule', [
            'intervals' => [self::interval(1, '10:00', '12:00', 'individual', 50)], 'closed_dates' => [],
        ]);

        $this->assertSame(1, $calendar->intervals()->sole()->capacity);
    }

    /** @param list<array<string, mixed>> $intervals */
    #[DataProvider('invalidIntervals')]
    public function test_invalid_intervals_are_rejected(array $intervals, string $error): void
    {
        $calendar = Calendar::factory()->openDaily()->create();

        $this->actingAs($calendar->user)
            ->put('/admin/schedule', ['intervals' => $intervals, 'closed_dates' => []])
            ->assertSessionHasErrors($error);

        $this->assertSame(7, $calendar->intervals()->count());
    }

    /** @return array<string, array{list<array<string, mixed>>, string}> */
    public static function invalidIntervals(): array
    {
        return [
            'короче часа' => [[self::interval(1, '10:00', '10:59')], 'intervals.0.ends_at'],
            'конец раньше начала' => [[self::interval(1, '18:00', '10:00')], 'intervals.0.ends_at'],
            'пересечение' => [[self::interval(1, '10:00', '13:00'), self::interval(1, '12:00', '15:00')], 'intervals.1.starts_at'],
            'несуществующее время' => [[self::interval(1, '10:00', '25:00')], 'intervals.0.ends_at'],
            'несуществующий день' => [[self::interval(8, '10:00', '12:00')], 'intervals.0.weekday'],
            'группа из одного' => [[self::interval(1, '10:00', '12:00', 'group', 1)], 'intervals.0.capacity'],
            'слишком большая группа' => [[self::interval(1, '10:00', '12:00', 'group', 101)], 'intervals.0.capacity'],
        ];
    }

    public function test_adjacent_intervals_and_end_of_day_are_allowed(): void
    {
        $calendar = Calendar::factory()->create();

        $this->actingAs($calendar->user)->put('/admin/schedule', [
            'intervals' => [self::interval(2, '20:00', '22:00'), self::interval(2, '22:00', '24:00', 'group', 5)],
            'closed_dates' => [],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['20:00', '21:00', '22:00', '23:00'], array_column($this->slots($calendar)['2027-02-02'], 'time'));
    }

    public function test_closed_date_hides_slots_but_keeps_the_week(): void
    {
        $calendar = Calendar::factory()->openDaily()->create();
        $intervals = $calendar->intervals->map->toForm()->all();

        $this->actingAs($calendar->user)->put('/admin/schedule', ['intervals' => $intervals, 'closed_dates' => ['2027-02-02', '2027-02-02']])
            ->assertSessionHasNoErrors();

        $slots = $this->slots($calendar);
        $this->assertSame([], $slots['2027-02-02']);
        $this->assertCount(8, $slots['2027-02-03']);
    }

    public function test_calendar_shows_30_days_and_hides_started_slots(): void
    {
        $this->travelTo('2027-02-01 07:30:00'); // 10:30 в Москве
        $calendar = Calendar::factory()->openDaily()->create();

        $slots = $this->slots($calendar);

        $this->assertCount(30, $slots);
        $this->assertSame('11:00', $slots['2027-02-01'][0]['time']);
        $this->assertSame('2027-03-02', array_key_last($slots));
    }

    public function test_fewer_places_than_booked_is_reported(): void
    {
        $calendar = Calendar::factory()->create(['slug' => 'ritm']);
        $start = $calendar->today()->addDay()->setTime(10, 0);
        Booking::factory()->count(3)->for($calendar)->create(['starts_at' => $start->utc()]);

        $this->actingAs($calendar->user)->put('/admin/schedule', [
            'intervals' => [['weekday' => $start->dayOfWeekIso, 'starts_at' => '10:00', 'ends_at' => '12:00', 'format' => 'group', 'capacity' => 2]],
            'closed_dates' => [],
        ])->assertSessionHas('success', 'Расписание сохранено. Записано больше людей, чем мест: 1. Проверьте список записей.');
    }

    public function test_calendar_with_many_bookings_does_not_load_them_all(): void
    {
        $calendar = Calendar::factory()->openDaily()->create();
        Booking::factory()->count(30)->for($calendar)->create(['starts_at' => now()->addDay()->setTime(7, 0)]);

        $loaded = 0;
        Booking::retrieved(function () use (&$loaded) {
            $loaded++;
        });

        $this->get("/c/{$calendar->slug}")->assertOk();
        $this->assertSame(0, $loaded);

        // Для проверки расписания хватает одной строки на каждое время.
        $this->actingAs($calendar->user)->get('/admin/schedule')->assertOk();
        $this->assertLessThanOrEqual(1, $loaded);
    }

    public function test_time_is_calculated_in_the_calendar_timezone(): void
    {
        // В UTC ещё 31 января, во Владивостоке уже 1 февраля.
        $this->travelTo('2027-01-31 15:00:00');
        $calendar = Calendar::factory()->openDaily()->create(['timezone' => 'Asia/Vladivostok']);

        $slots = $this->slots($calendar);

        $this->assertSame('2027-02-01', array_key_first($slots));
        $this->assertSame('2027-02-01T00:00:00Z', $slots['2027-02-01'][0]['starts_at']);
        $this->assertSame('10:00', $slots['2027-02-01'][0]['time']);
    }

    public function test_nonexistent_hour_is_skipped_when_clocks_change(): void
    {
        // 28 марта 2027 в Берлине после 01:59 сразу наступает 03:00.
        $this->travelTo('2027-03-20 12:00:00');
        $calendar = Calendar::factory()->openDaily(from: 60, to: 300)->create(['timezone' => 'Europe/Berlin']);

        $this->assertSame(['01:00', '03:00', '04:00'], array_column($this->slots($calendar)['2027-03-28'], 'time'));
    }

    public function test_changing_schedule_keeps_bookings_and_reports_them(): void
    {
        $calendar = Calendar::factory()->openDaily()->create();
        $booking = Booking::factory()->for($calendar)->create(['starts_at' => '2027-02-02 07:00:00']);

        $this->actingAs($calendar->user)->put('/admin/schedule', [
            'intervals' => [self::interval(2, '10:30', '13:30')], 'closed_dates' => [],
        ])->assertSessionHasNoErrors();

        $this->assertTrue($booking->fresh()->isActive());
        $this->get('/admin/schedule')->assertInertia(fn (AssertableInertia $page) => $page->where('outside_count', 1));

        // Старая запись 10:00–11:00 занимает и новый слот 10:30–11:30.
        $this->assertSame([0, 1, 1], array_column($this->slots($calendar)['2027-02-02'], 'free'));
    }

    public function test_settings_are_updated(): void
    {
        $calendar = Calendar::factory()->create();

        $this->actingAs($calendar->user)->get('/admin/settings')->assertOk();
        $this->put('/admin/settings', ['first_name' => 'Анна', 'last_name' => 'Смирнова', 'business_name' => 'Новое', 'timezone' => 'Asia/Omsk'])
            ->assertSessionHasNoErrors();
        $this->put('/admin/settings', ['first_name' => 'Анна', 'last_name' => 'Смирнова', 'timezone' => 'Mars/Base'])
            ->assertSessionHasErrors('timezone');

        $this->assertSame(['Новое', 'Asia/Omsk'], [$calendar->fresh()->business_name, $calendar->fresh()->timezone]);
    }
}
