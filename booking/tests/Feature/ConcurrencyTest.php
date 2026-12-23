<?php

namespace Tests\Feature;

use App\Actions\BookSlot;
use App\Exceptions\BookingRejected;
use App\Models\Booking;
use App\Models\Calendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

/**
 * Настоящая параллельность: отдельные процессы с собственными соединениями к PostgreSQL.
 * RefreshDatabase здесь не подходит — его транзакцию не видно из других процессов.
 */
#[RequiresPhpExtension('pcntl')]
class ConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    protected function tearDown(): void
    {
        // Данные сохранены по-настоящему: убираем их, чтобы не мешать остальным тестам.
        $this->truncateDatabaseTables();

        parent::tearDown();
    }

    public function test_last_places_are_never_oversold(): void
    {
        $calendar = Calendar::factory()->openDaily(capacity: 5)->create();
        $clients = User::factory()->count(20)->create();

        $results = $this->race($clients->map(fn (User $client) => fn () => $this->book($calendar, $client))->all());

        $this->assertSame(5, array_count_values($results)['booked'] ?? 0);
        $this->assertSame(15, array_count_values($results)['rejected'] ?? 0);
        $this->assertSame(5, Booking::query()->active()->count());
    }

    public function test_double_click_creates_one_booking(): void
    {
        $calendar = Calendar::factory()->openDaily(capacity: 5)->create();
        $client = User::factory()->create();

        $results = $this->race(array_fill(0, 8, fn () => $this->book($calendar, $client)));

        $this->assertSame(1, array_count_values($results)['booked'] ?? 0);
        $this->assertSame(1, Booking::query()->count());
    }

    private function book(Calendar $calendar, User $client): string
    {
        try {
            app(BookSlot::class)->handle($calendar, $client, CarbonImmutable::parse('2027-02-02T07:00:00Z'), 'Имя', 'Фамилия');

            return 'booked';
        } catch (BookingRejected) {
            return 'rejected';
        }
    }

    /**
     * Запускает задачи в отдельных процессах и отпускает их одновременно.
     *
     * @param  array<int, callable(): string>  $tasks
     * @return list<string>
     */
    private function race(array $tasks): array
    {
        DB::disconnect();
        $directory = sys_get_temp_dir().'/race-'.bin2hex(random_bytes(6));
        mkdir($directory);
        $start = microtime(true) + 0.5;
        $children = [];

        foreach ($tasks as $index => $task) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid);

            if ($pid === 0) {
                try {
                    DB::connection()->getPdo();
                    usleep(max(0, (int) (($start - microtime(true)) * 1_000_000)));
                    $result = $task();
                } catch (\Throwable $e) {
                    $result = $e::class.': '.$e->getMessage();
                }
                file_put_contents("{$directory}/{$index}", $result);
                // Жёсткое завершение: дочерний процесс не должен выполнять завершение PHPUnit.
                posix_kill(posix_getpid(), SIGKILL);
            }

            $children[] = $pid;
        }

        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $results = array_map(file_get_contents(...), glob("{$directory}/*") ?: []);
        array_map(unlink(...), glob("{$directory}/*") ?: []);
        rmdir($directory);

        $this->assertCount(count($tasks), $results);

        return array_values(array_filter($results, is_string(...)));
    }
}
