<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Один аккаунт на номер телефона. Администратор — это пользователь, у которого есть календарь.
 *
 * @property int $id
 * @property string $first_name
 * @property string|null $last_name
 * @property string $phone
 * @property-read Calendar|null $calendar
 */
#[Fillable(['first_name', 'last_name', 'phone'])]
#[Hidden(['remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /** @return HasOne<Calendar, $this> */
    public function calendar(): HasOne
    {
        return $this->hasOne(Calendar::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'client_id');
    }

    /** Паролей в сервисе нет, а Laravel подмешивает хеш пароля в cookie «запомнить меня». */
    public function getAuthPassword(): string
    {
        return '';
    }

    public function isAdministrator(): bool
    {
        return $this->calendar !== null;
    }

    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }
}
