<?php

namespace Database\Seeders;

use App\Actions\BookSlot;
use App\Enums\WebhookMode;
use App\Models\Calendar;
use App\Models\User;
use App\Services\Schedule\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Демо-данные: два администратора и клиенты. Записи создаются тем же кодом, что и в приложении. */
class DatabaseSeeder extends Seeder
{
    private const int GROUP = 8;

    public function run(BookSlot $bookSlot, Availability $availability): void
    {
        $studio = $this->administrator('Анна', 'Смирнова', '+79000000001', 'Студия танца «Ритм»', 'ritm-demo', [
            ...$this->weekly([1, 3, 5], '10:00', '14:00', 1),
            ...$this->weekly([1, 3, 5], '18:00', '21:00', self::GROUP),
            ...$this->weekly([2, 4], '12:00', '16:00', 1),
            ...$this->weekly([6], '11:00', '15:00', self::GROUP),
        ]);

        $coach = $this->administrator('Игорь', 'Лебедев', '+79000000002', null, 'lebedev-demo', [
            ...$this->weekly([1, 2, 3, 4, 5], '09:00', '13:00', 1),
            ...$this->weekly([1, 2, 3, 4, 5], '14:00', '18:00', 1),
        ]);

        $clients = array_map(fn (array $client) => User::query()->create([
            'first_name' => $client[0], 'last_name' => $client[1], 'phone' => $client[2],
        ]), [
            ['Мария', 'Кузнецова', '+79000000011'],
            ['Дмитрий', 'Орлов', '+79000000012'],
            ['Елена', 'Новикова', '+79000000013'],
            ['Павел', 'Зайцев', '+79000000014'],
            ['Ольга', 'Белова', '+79000000015'],
            ['Артём', 'Громов', '+79000000016'],
            ['Софья', 'Миронова', '+79000000017'],
            ['Никита', 'Фролов', '+79000000018'],
        ]);

        $slots = collect($availability->days($studio))->flatMap(fn (array $day) => $day['slots']);
        $groups = $slots->where('format', 'group')->values();
        $individual = $slots->where('format', 'individual')->values();

        // Первая группа заполнена целиком, вторая и третья — частично.
        foreach ([self::GROUP, 5, 2] as $index => $count) {
            foreach (array_slice($clients, 0, $count) as $client) {
                $this->book($bookSlot, $studio, $client, $groups[$index]['starts_at']);
            }
        }

        foreach ([0 => 3, 2 => 1, 5 => 4] as $slot => $client) {
            $this->book($bookSlot, $studio, $clients[$client], $individual[$slot]['starts_at']);
        }

        $coachSlots = collect($availability->days($coach))->flatMap(fn (array $day) => $day['slots'])->values();
        $this->book($bookSlot, $coach, $clients[0], $coachSlots[9]['starts_at']);
    }

    /** @param list<array<string, mixed>> $intervals */
    private function administrator(string $firstName, string $lastName, string $phone, ?string $business, string $slug, array $intervals): Calendar
    {
        $user = User::query()->create(['first_name' => $firstName, 'last_name' => $lastName, 'phone' => $phone]);

        $calendar = $user->calendar()->create([
            'business_name' => $business,
            'slug' => $slug,
            'timezone' => 'Europe/Moscow',
            'webhook_mode' => config('booking.webhooks.sink_enabled') ? WebhookMode::Test : WebhookMode::Off,
            'webhook_secret' => Str::random(40),
        ]);
        $calendar->intervals()->createMany($intervals);

        return $calendar;
    }

    /**
     * @param  list<int>  $weekdays
     * @return list<array<string, mixed>>
     */
    private function weekly(array $weekdays, string $from, string $to, int $capacity): array
    {
        return array_map(fn (int $weekday) => [
            'weekday' => $weekday,
            'starts_at' => (int) $from * 60,
            'ends_at' => (int) $to * 60,
            'format' => $capacity === 1 ? 'individual' : 'group',
            'capacity' => $capacity,
        ], $weekdays);
    }

    private function book(BookSlot $bookSlot, Calendar $calendar, User $client, string $startsAt): void
    {
        $bookSlot->handle($calendar, $client, CarbonImmutable::parse($startsAt), $client->first_name, $client->last_name);
    }
}
