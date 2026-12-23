<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Calendar;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    /** Вторник, 10:00 в Москве. */
    private const string SLOT = '2027-02-02T07:00:00Z';

    private const string NEXT_SLOT = '2027-02-02T08:00:00Z';

    public function test_guest_books_with_code_and_gets_an_account(): void
    {
        $calendar = Calendar::factory()->openDaily()->create();

        $this->bookAsGuest($calendar, self::SLOT)
            ->assertRedirect("/c/{$calendar->slug}")
            ->assertSessionHas('booked', fn (array $booked) => $booked['date'] === '2027-02-02' && $booked['time'] === '10:00');

        $booking = Booking::query()->sole();
        $this->assertSame('+79000000001', $booking->phone);
        $this->assertSame(60, (int) $booking->starts_at->diffInMinutes($booking->ends_at));
        $this->assertAuthenticatedAs($booking->client);

        $this->get("/c/{$calendar->slug}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('days.1.slots.0.free', 0)
            ->where('mine', [['starts_at' => self::SLOT, 'date' => '2027-02-02', 'time' => '10:00']]));
    }

    public function test_wrong_code_does_not_create_a_booking(): void
    {
        $calendar = Calendar::factory()->openDaily()->create();

        $this->bookAsGuest($calendar, self::SLOT, overrides: ['code' => '1234'])->assertSessionHasErrors('code');

        $this->assertDatabaseEmpty('bookings');
        $this->assertGuest();
    }

    public function test_logged_in_client_books_without_code(): void
    {
        $calendar = Calendar::factory()->openDaily()->create();
        $client = User::factory()->create();

        $this->actingAs($client)->post("/c/{$calendar->slug}/bookings", [
            'starts_at' => self::SLOT, 'first_name' => 'Маша', 'last_name' => 'К', 'phone' => '+79999999999',
        ])->assertSessionHasNoErrors();

        $booking = Booking::query()->sole();
        $this->assertSame($client->id, $booking->client_id);
        $this->assertSame($client->phone, $booking->phone, 'Чужой номер из формы не используется');
        $this->assertSame('Маша', $booking->first_name);
        $this->assertSame($client->first_name, $client->fresh()->first_name, 'Профиль не меняется');
    }

    public function test_code_from_another_tab_books_the_confirmed_phone(): void
    {
        $calendar = Calendar::factory()->openDaily()->create();
        $form = ['starts_at' => self::SLOT, 'first_name' => 'Мария', 'last_name' => 'К', 'phone' => '+79000000001'];
        $this->post("/c/{$calendar->slug}/code", $form);

        $this->actingAs(User::factory()->create())->post("/c/{$calendar->slug}/bookings", [...$form, 'code' => '0000']);

        $this->assertSame('+79000000001', Booking::query()->sole()->client->phone);
    }

    public function test_group_accepts_exactly_its_capacity(): void
    {
        $calendar = Calendar::factory()->openDaily(capacity: 3)->create();

        foreach ([1, 2, 3] as $n) {
            $this->bookAsGuest($calendar, self::SLOT, "+7900000000{$n}")->assertSessionHasNoErrors();
        }
        $this->bookAsGuest($calendar, self::SLOT, '+79000000004')->assertSessionHasErrors('slot');

        $this->assertDatabaseCount('bookings', 3);

        // Клиент уже подтвердил номер: на другое время он записывается без нового кода.
        $this->assertAuthenticated();
        $this->post("/c/{$calendar->slug}/bookings", ['starts_at' => self::NEXT_SLOT, 'first_name' => 'А', 'last_name' => 'Б'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('bookings', 4);
    }

    public function test_client_cannot_book_the_same_time_twice(): void
    {
        $calendar = Calendar::factory()->openDaily(capacity: 5)->create();

        $this->bookAsGuest($calendar, self::SLOT);
        $this->bookAsGuest($calendar, self::SLOT)->assertSessionHasErrors(['slot' => 'Вы уже записаны на это время.']);

        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_time_outside_the_schedule_is_rejected(): void
    {
        $calendar = Calendar::factory()->openDaily()->create();
        $calendar->closedDates()->create(['date' => '2027-02-03']);
        $this->actingAs(User::factory()->create());

        foreach ([
            'не по сетке' => '2027-02-02T07:30:00Z',
            'нерабочее время' => '2027-02-02T20:00:00Z',
            'уже началось' => '2027-02-01T07:00:00Z',
            'прошло' => '2027-01-31T07:00:00Z',
            'дальше 30 дней' => '2027-03-03T07:00:00Z',
            'закрытая дата' => '2027-02-03T07:00:00Z',
        ] as $case => $time) {
            $this->post("/c/{$calendar->slug}/bookings", ['starts_at' => $time, 'first_name' => 'А', 'last_name' => 'Б'])
                ->assertSessionHasErrors('slot');
            $this->assertDatabaseEmpty('bookings', null);
        }

        $this->post("/c/{$calendar->slug}/bookings", ['starts_at' => 'завтра', 'first_name' => 'А', 'last_name' => 'Б'])
            ->assertSessionHasErrors('starts_at');
    }

    public function test_client_cannot_occupy_the_whole_calendar(): void
    {
        config(['booking.max_active_per_client' => 2]);
        $calendar = Calendar::factory()->openDaily()->create();
        $this->actingAs(User::factory()->create());

        foreach (['07', '08', '09'] as $hour) {
            $this->post("/c/{$calendar->slug}/bookings", ['starts_at' => "2027-02-02T{$hour}:00:00Z", 'first_name' => 'А', 'last_name' => 'Б']);
        }

        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_public_calendar_does_not_expose_clients(): void
    {
        $calendar = Calendar::factory()->openDaily(capacity: 5)->create();
        Booking::factory()->for($calendar)->create(['first_name' => 'Секретное', 'phone' => '+79005550055', 'starts_at' => self::SLOT]);

        $response = $this->get("/c/{$calendar->slug}")->assertOk();

        $content = json_encode($response->viewData('page'), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Секретное', $content);
        $this->assertStringNotContainsString('9005550055', $content);
        $this->assertStringNotContainsString($calendar->user->phone, $content);
    }

    public function test_unknown_link_shows_404(): void
    {
        $this->get('/c/unknown')->assertNotFound();
    }

    public function test_cabinet_shows_bookings_from_all_administrators(): void
    {
        $client = User::factory()->create();
        foreach (['Первый', 'Второй'] as $name) {
            Booking::factory()->for($client, 'client')->for(Calendar::factory()->create(['business_name' => $name]))->create();
        }
        Booking::factory()->for($client, 'client')->create(['starts_at' => now()->subDay()]);
        Booking::factory()->create();

        $this->actingAs($client)->get('/my')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('upcoming', 2)
            ->has('history.data', 1));
    }

    public function test_cancellation_frees_the_place_and_allows_booking_again(): void
    {
        $calendar = Calendar::factory()->openDaily()->create();
        $this->bookAsGuest($calendar, self::SLOT);
        $booking = Booking::query()->sole();

        $this->delete("/my/bookings/{$booking->id}")->assertSessionHas('success');
        $this->assertFalse($booking->fresh()->isActive());

        $this->bookAsGuest($calendar, self::SLOT, '+79000000002')->assertSessionHasNoErrors();
        $this->delete('/my/bookings/'.Booking::query()->where('phone', '+79000000002')->sole()->id);
        $this->bookAsGuest($calendar, self::SLOT)->assertSessionHasNoErrors();

        $this->assertSame(1, Booking::query()->active()->count());
    }

    public function test_client_sees_that_the_administrator_cancelled(): void
    {
        $calendar = Calendar::factory()->openDaily()->create(['slug' => 'yoga', 'business_name' => 'Йога']);
        $this->bookAsGuest($calendar, self::SLOT, overrides: ['last_name' => '']);
        $booking = Booking::query()->sole();
        $this->assertSame('Мария', $booking->clientName());

        $this->actingAs($calendar->user)->delete("/admin/bookings/{$booking->id}");

        $this->actingAs($booking->client)->get('/my')->assertInertia(fn ($page) => $page
            ->has('upcoming', 0)->has('dropped', 1)->has('history.data', 0)
            ->where('places', [['slug' => 'yoga', 'title' => 'Йога']]));

        // Когда время записи прошло, она остаётся только в истории.
        $this->travelTo(CarbonImmutable::parse('2027-02-03T07:00:00Z'));
        $this->get('/my')->assertInertia(fn ($page) => $page->has('dropped', 0)->has('history.data', 1));
    }

    public function test_reminder_about_cancellation_disappears_after_a_new_booking(): void
    {
        $calendar = Calendar::factory()->openDaily()->create();
        $client = User::factory()->create();
        $booking = Booking::factory()->for($calendar)->for($client, 'client')->create(['starts_at' => self::SLOT]);
        $this->actingAs($calendar->user)->delete("/admin/bookings/{$booking->id}");

        $this->travel(1)->minute();
        $this->actingAs($client)->post("/c/{$calendar->slug}/bookings", ['starts_at' => self::SLOT, 'first_name' => 'Мария'])->assertSessionHasNoErrors();

        $this->get('/my')->assertInertia(fn ($page) => $page->has('upcoming', 1)->has('dropped', 0)->has('history.data', 1));
    }

    public function test_late_cancellation_tells_who_was_first(): void
    {
        $calendar = Calendar::factory()->create();
        $booking = Booking::factory()->for($calendar)->create(['starts_at' => self::SLOT]);

        $this->actingAs($booking->client)->delete("/my/bookings/{$booking->id}");
        $this->actingAs($calendar->user)->delete("/admin/bookings/{$booking->id}")->assertSessionHas('success', 'Клиент уже отменил эту запись сам.');
        $this->actingAs($booking->client)->delete("/my/bookings/{$booking->id}")->assertSessionHas('success', 'Эта запись уже отменена.');
    }

    public function test_booking_is_not_made_for_another_person_from_a_stale_tab(): void
    {
        $calendar = Calendar::factory()->openDaily()->create();
        [$shown, $actual] = User::factory()->count(2)->create();
        $form = ['starts_at' => self::SLOT, 'first_name' => 'Павел'];

        $this->actingAs($actual)->post("/c/{$calendar->slug}/bookings", [...$form, 'account' => $shown->phone])->assertSessionHasErrors('slot');
        $this->assertDatabaseEmpty('bookings');

        $this->post("/c/{$calendar->slug}/bookings", [...$form, 'account' => $actual->phone])->assertSessionHasNoErrors();
    }

    public function test_phone_confirmed_at_login_needs_no_second_code_for_booking(): void
    {
        $calendar = Calendar::factory()->openDaily()->create();
        $form = ['starts_at' => self::SLOT, 'first_name' => 'Мария'];
        $this->post('/login/code', ['phone' => '+79000000009']);
        $this->post('/login', ['phone' => '+79000000009', 'code' => '0000']);
        $this->get("/c/{$calendar->slug}")->assertInertia(fn ($page) => $page->where('verified_phone', '+7 900 000-00-09'));

        // Подтверждён только этот номер, чужой без кода не пройдёт.
        $this->post("/c/{$calendar->slug}/bookings", [...$form, 'phone' => '+79000000008'])->assertSessionHasErrors('code');
        $this->post("/c/{$calendar->slug}/bookings", [...$form, 'phone' => '+79000000009'])->assertSessionHasNoErrors();
        $this->assertSame('+79000000009', Booking::query()->sole()->phone);
    }

    public function test_shared_link_has_a_title_without_javascript(): void
    {
        $calendar = Calendar::factory()->openDaily()->create(['business_name' => 'Йога & <b>танцы</b>']);

        $this->get("/c/{$calendar->slug}")
            ->assertSee('<title>Запись: Йога &amp; &lt;b&gt;танцы&lt;/b&gt;</title>', false)
            ->assertSee('property="og:title"', false);
        $this->get('/')->assertSee('<title>Окошко — онлайн-запись клиентов</title>', false);
    }

    public function test_calendar_tells_about_bookings_elsewhere(): void
    {
        $booking = Booking::factory()->for(Calendar::factory()->create(['business_name' => 'Вокал']))->create(['starts_at' => self::SLOT]);
        $calendar = Calendar::factory()->openDaily()->create();

        $this->get("/c/{$calendar->slug}")->assertInertia(fn ($page) => $page->has('elsewhere', 0));
        $this->actingAs($booking->client)->get("/c/{$calendar->slug}")->assertInertia(fn ($page) => $page->where('elsewhere.0.title', 'Вокал'));
    }

    public function test_started_booking_cannot_be_cancelled(): void
    {
        $booking = Booking::factory()->create(['starts_at' => now()->subMinute()]);

        $this->actingAs($booking->client)->delete("/my/bookings/{$booking->id}")->assertSessionHas('error');
        $this->assertTrue($booking->fresh()->isActive());
    }

    public function test_only_the_client_and_the_calendar_owner_can_cancel(): void
    {
        $calendar = Calendar::factory()->openDaily()->create();
        $booking = Booking::factory()->for($calendar)->create();
        $stranger = $this->administrator();

        $this->actingAs($stranger)->delete("/my/bookings/{$booking->id}")->assertForbidden();
        $this->actingAs($stranger)->delete("/admin/bookings/{$booking->id}")->assertForbidden();
        $this->actingAs($calendar->user)->delete("/my/bookings/{$booking->id}")->assertForbidden();
        $this->assertTrue($booking->fresh()->isActive());

        $this->actingAs($calendar->user)->delete("/admin/bookings/{$booking->id}")->assertSessionHas('success');
        $this->assertSame('admin', $booking->fresh()->cancelled_by->value);
    }

    public function test_administrator_sees_own_bookings_grouped_by_time(): void
    {
        $calendar = Calendar::factory()->openDaily(capacity: 4)->create();
        Booking::factory()->for($calendar)->count(2)->create(['starts_at' => self::SLOT, 'format' => 'group']);
        Booking::factory()->for($calendar)->create(['starts_at' => self::NEXT_SLOT, 'format' => 'group']);
        Booking::factory()->create();

        $this->actingAs($calendar->user)->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('slots', 2)
            ->has('slots.0.bookings', 2)
            ->where('slots.0.time', '10:00')
            ->where('slots.0.taken', 2)
            ->where('slots.0.capacity', 4));

        foreach (['past', 'cancelled'] as $tab) {
            $this->get("/admin?tab={$tab}")->assertInertia(fn (AssertableInertia $page) => $page->has('slots', 0));
        }
    }
}
