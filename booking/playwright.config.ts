import { defineConfig, devices } from '@playwright/test';

const port = 8100;
const url = `http://localhost:${port}`;

export default defineConfig({
    testDir: 'e2e',
    fullyParallel: true,
    workers: 4,
    timeout: 30_000,
    forbidOnly: Boolean(process.env.CI),
    retries: process.env.CI ? 1 : 0,
    reporter: [['list']],
    use: {
        baseURL: url,
        locale: 'ru-RU',
        timezoneId: 'Europe/Moscow',
        trace: 'retain-on-failure',
        // Позволяет использовать уже установленный браузер вместо скачивания.
        launchOptions: { executablePath: process.env.PW_CHROMIUM || undefined },
    },
    projects: [
        { name: 'desktop', use: { ...devices['Desktop Chrome'] } },
        { name: 'mobile', use: { ...devices['Pixel 7'] }, grep: /@mobile/ },
    ],
    // Отдельная база: тесты не трогают данные разработчика. Сервер PHP запускаем напрямую:
    // artisan serve оставляет дочерние процессы после остановки.
    webServer: {
        command: `php artisan migrate:fresh --seed --force && (php artisan queue:work --sleep=0.3 & cd public && exec php -S localhost:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php)`,
        url: `${url}/up`,
        reuseExistingServer: false,
        env: { DB_DATABASE: 'booking_e2e', APP_URL: url, PHP_CLI_SERVER_WORKERS: '8', OTP_DRIVER: 'test', OTP_MAX_SENDS_PER_IP: '1000', WEBHOOK_SINK_ENABLED: 'true' },
    },
});
