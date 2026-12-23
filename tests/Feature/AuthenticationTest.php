<?php

namespace Tests\Feature;

use App\Models\Calendar;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const array FORM = [
        'first_name' => 'Анна', 'last_name' => 'Смирнова', 'phone' => '8 (900) 000-00-01',
        'business_name' => 'Ритм', 'timezone' => 'Asia/Yekaterinburg',
    ];

    public function test_administrator_registers_and_starts_with_schedule(): void
    {
        $this->post('/register/code', self::FORM)->assertSessionHasNoErrors();
        $this->post('/register', [...self::FORM, 'code' => '0000'])->assertRedirect('/admin/schedule');

        $user = User::query()->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('+79000000001', $user->phone);
        $this->assertSame('Ритм', $user->calendar->business_name);
        $this->assertSame('Asia/Yekaterinburg', $user->calendar->timezone);
        $this->assertNull($user->calendar->slug);
    }

    public function test_business_name_is_optional(): void
    {
        $form = [...self::FORM, 'business_name' => ''];
        $this->post('/register/code', $form)->assertSessionHasNoErrors();
        $this->post('/register', [...$form, 'code' => '0000'])->assertSessionHasNoErrors();

        $this->assertSame('Анна Смирнова', Calendar::query()->sole()->title());
    }

    public function test_first_name_is_enough(): void
    {
        $form = ['first_name' => 'Анна', 'phone' => '+79000000001'];
        $this->post('/register/code', $form)->assertSessionHasNoErrors();
        $this->post('/register', [...$form, 'code' => '0000'])->assertRedirect('/admin/schedule');

        $this->assertNull(User::query()->sole()->last_name);
        $this->assertSame('Анна', Calendar::query()->sole()->title());
        $this->put('/admin/settings', ['first_name' => 'Аня', 'last_name' => '', 'timezone' => 'Europe/Moscow'])->assertSessionHasNoErrors();
    }

    public function test_test_code_is_not_revealed_to_the_browser(): void
    {
        $this->get('/login')->assertInertia(fn ($page) => $page->where('code_length', 4)->missing('otp'))->assertDontSee('0000');
    }

    public function test_registration_requires_valid_fields(): void
    {
        $this->post('/register/code', ['phone' => '123'])->assertSessionHasErrors(['first_name', 'phone'])->assertSessionDoesntHaveErrors('last_name');
        $this->assertDatabaseEmpty('otp_codes');
    }

    public function test_existing_client_becomes_administrator_with_the_same_account(): void
    {
        $client = User::factory()->create(['phone' => '+79000000001', 'first_name' => 'Аня']);

        $this->post('/register/code', self::FORM);
        $this->post('/register', [...self::FORM, 'code' => '0000']);

        $this->assertDatabaseCount('users', 1);
        $this->assertTrue($client->fresh()->isAdministrator());
        // Имя становится названием календаря, поэтому берём то, что человек ввёл сейчас.
        $this->assertSame('Анна', $client->fresh()->first_name);
    }

    public function test_repeated_registration_does_not_overwrite_the_calendar(): void
    {
        $calendar = Calendar::factory()->for(User::factory()->create(['phone' => '+79000000001']))->create(['business_name' => 'Старое']);

        $this->post('/register/code', self::FORM);
        $this->post('/register', [...self::FORM, 'code' => '0000'])->assertRedirect('/admin');

        $this->assertSame('Старое', $calendar->fresh()->business_name);
    }

    public function test_login_sends_administrator_and_client_to_their_pages(): void
    {
        $calendar = Calendar::factory()->create();
        $client = User::factory()->create();

        foreach ([[$calendar->user, '/admin'], [$client, '/my']] as [$user, $page]) {
            $this->post('/login/code', ['phone' => $user->phone]);
            $this->post('/login', ['phone' => $user->phone, 'code' => '0000'])->assertRedirect($page);
            $this->post('/logout')->assertRedirect('/');
            $this->assertGuest();
        }
    }

    public function test_unknown_phone_is_revealed_only_after_the_code(): void
    {
        $this->post('/login/code', ['phone' => '+79000000009'])->assertSessionHasNoErrors();
        $this->post('/login', ['phone' => '+79000000009', 'code' => '1111'])->assertSessionHasErrors('code');
        $this->post('/login', ['phone' => '+79000000009', 'code' => '0000'])->assertRedirect('/register');
        $this->assertGuest();
    }

    public function test_phone_confirmed_at_login_is_not_confirmed_again(): void
    {
        $this->post('/login/code', ['phone' => '+79000000009']);
        $this->post('/login', ['phone' => '+79000000009', 'code' => '0000']);
        $this->get('/register')->assertInertia(fn ($page) => $page->where('verified_phone', '+7 900 000-00-09'));

        // Подтверждение действует только для этого номера.
        $this->post('/register', ['first_name' => 'Анна', 'phone' => '+79000000008'])->assertSessionHasErrors('code');
        $this->assertDatabaseEmpty('users');

        $this->post('/register', ['first_name' => 'Анна', 'phone' => '+7 900 000-00-09'])->assertRedirect('/admin/schedule');
        $this->assertSame('+79000000009', User::query()->sole()->phone);
        $this->post('/logout');
        $this->get('/register')->assertInertia(fn ($page) => $page->where('verified_phone', null));
    }

    public function test_phone_confirmation_expires(): void
    {
        $this->post('/login/code', ['phone' => '+79000000009']);
        $this->post('/login', ['phone' => '+79000000009', 'code' => '0000']);
        $this->travel(31)->minutes();

        $this->post('/register', ['first_name' => 'Анна', 'phone' => '+79000000009'])->assertSessionHasErrors('code');
    }

    public function test_logged_in_client_opens_a_calendar_without_a_code(): void
    {
        $client = User::factory()->create();

        $this->actingAs($client)->post('/register', ['first_name' => 'Анна', 'phone' => $client->phone])->assertRedirect('/admin/schedule');
        $this->assertTrue($client->fresh()->isAdministrator());
    }

    public function test_wrong_code_is_rejected_and_attempts_are_limited(): void
    {
        $user = User::factory()->create();
        $this->post('/login/code', ['phone' => $user->phone]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['phone' => $user->phone, 'code' => '1111'])->assertSessionHasErrors('code');
        }

        // Попытки кончились: не помогает даже верный код.
        $this->post('/login', ['phone' => $user->phone, 'code' => '0000'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_code_works_once_and_expires(): void
    {
        $user = User::factory()->create();

        $this->post('/login/code', ['phone' => $user->phone]);
        $this->post('/login', ['phone' => $user->phone, 'code' => '0000']);
        $this->post('/logout');
        $this->post('/login', ['phone' => $user->phone, 'code' => '0000'])->assertSessionHasErrors('code');

        $this->post('/login/code', ['phone' => $user->phone]);
        $this->travel(11)->minutes();
        $this->post('/login', ['phone' => $user->phone, 'code' => '0000'])->assertSessionHasErrors('code');
    }

    public function test_code_requests_are_throttled_per_phone(): void
    {
        config(['booking.otp.max_sends_per_10_minutes' => 2]);

        $this->post('/login/code', ['phone' => '+79000000001'])->assertSessionHasNoErrors();
        $this->post('/login/code', ['phone' => '8 900 000 00 01'])->assertSessionHasNoErrors();
        $this->post('/login/code', ['phone' => '+79000000001'])->assertSessionHasErrors('phone');
        $this->post('/login/code', ['phone' => '+79000000002'])->assertSessionHasNoErrors();
    }

    public function test_real_mode_sends_a_random_code_and_rejects_the_test_one(): void
    {
        $sender = new class implements SmsSender
        {
            public string $code = '';

            public function send(string $phone, string $text): void
            {
                $this->code = (string) preg_replace('/\D/', '', $text);
            }
        };
        $this->app->instance(SmsSender::class, $sender);
        $user = User::factory()->create();

        $this->post('/login/code', ['phone' => $user->phone]);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $sender->code);

        $this->post('/login', ['phone' => $user->phone, 'code' => '0000'])->assertSessionHasErrors('code');
        $this->post('/login', ['phone' => $user->phone, 'code' => $sender->code])->assertRedirect('/my');
    }

    public function test_sms_gateway_receives_the_code_and_its_failure_is_explained(): void
    {
        config(['booking.otp.driver' => 'http', 'booking.otp.http.url' => 'https://sms.example/send', 'booking.otp.http.token' => 'token']);
        $this->app->forgetInstance(SmsSender::class);
        Http::fake(['*' => Http::sequence()->push(['ok' => true])->push(status: 500)->pushFailedConnection()]);

        $this->post('/login/code', ['phone' => '+79000000001'])->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $request) => $request->url() === 'https://sms.example/send'
            && $request->hasHeader('Authorization', 'Bearer token')
            && $request['phone'] === '+79000000001'
            && preg_match('/\b\d{6}\b/', $request['text']) === 1);

        foreach (['+79000000002', '+79000000003'] as $phone) {
            $this->post('/login/code', ['phone' => $phone])->assertRedirect()->assertSessionHasErrors('phone');
        }
    }

    public function test_sms_ru_errors_are_noticed_although_the_status_is_200(): void
    {
        config(['booking.otp.driver' => 'smsru', 'booking.otp.smsru.api_id' => 'key']);
        Http::fake(['https://sms.ru/sms/send' => Http::sequence()
            ->push(['status' => 'OK', 'status_code' => 100, 'sms' => ['79000000001' => ['status' => 'OK', 'status_code' => 100, 'sms_id' => '1']]])
            ->push(['status' => 'OK', 'status_code' => 100, 'sms' => ['79000000001' => ['status' => 'ERROR', 'status_code' => 207, 'status_text' => 'Нет маршрута']]])
            ->push(['status' => 'ERROR', 'status_code' => 201, 'status_text' => 'Не хватает средств'])]);

        $this->post('/login/code', ['phone' => '+79000000001'])->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $request) => $request['to'] === '79000000001' && $request['api_id'] === 'key' && preg_match('/\b\d{6}\b/', $request['msg']) === 1);

        $this->post('/login/code', ['phone' => '+79000000001'])->assertSessionHasErrors('phone');
        $this->post('/login/code', ['phone' => '+79000000001'])->assertSessionHasErrors('phone');
    }

    public function test_daily_limit_protects_the_sms_budget(): void
    {
        config(['booking.otp.max_sends_total_per_day' => 1]);

        $this->post('/login/code', ['phone' => '+79000000001'])->assertSessionHasNoErrors();
        $this->post('/login/code', ['phone' => '+79000000002'])->assertSessionHasErrors('phone');
        $this->assertDatabaseCount('otp_codes', 1);
    }

    public function test_test_code_cannot_be_enabled_in_production_by_accident(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->app->forgetInstance(SmsSender::class);

        $this->expectException(RuntimeException::class);
        $this->app->make(SmsSender::class);
    }

    #[DataProvider('protectedPages')]
    public function test_guests_and_clients_do_not_see_admin_pages(string $page): void
    {
        $this->get($page)->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get($page)->assertRedirect('/register');
    }

    /** @return list<list<string>> */
    public static function protectedPages(): array
    {
        return [['/admin'], ['/admin/schedule'], ['/admin/webhook'], ['/admin/settings']];
    }
}
