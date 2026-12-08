<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasMedia, HasAvatar
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasRoles, HasApiTokens, InteractsWithMedia;

    public const ROLE_SUPERVISOR = 'supervisor';
    public const ROLE_SALES = 'sales';
    public const ROLE_TEAM = 'team';
    public const ROLE_PARTNER = 'partner';

    protected $fillable = [
        'name',
        'persian_name',
        'id_name',
        'phone',
        'woo_id',
        'telegram_id',
        'telegram_username',
        'bale_id',
        'bale_username',
        'email',
        'password',
        'avatar_url',
        'custom_fields',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'telegram_id' => 'integer',
            'bale_id' => 'integer',
            'custom_fields' => 'array',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasAnyRole([
            'super_admin',
            'panel_user',
            self::ROLE_SUPERVISOR,
            self::ROLE_SALES,
            self::ROLE_TEAM,
            self::ROLE_PARTNER,
        ]);
    }

    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn ($word) => Str::substr($word, 0, 1))
            ->implode('');
    }

    protected static function boot(): void
    {
        parent::boot();

        static::saving(function ($model) {
            $model->id_name = $model->generateIdName($model->phone, $model->name);
        });
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->getMedia('avatars')->first()?->getFullUrl();
    }

    private function generateIdName(?string $phone, ?string $name): string
    {
        return trim(($phone ?? '') . ' ' . ($name ?? ''));
    }

    public static function findByMessengerId(string $platform, int $externalId): ?self
    {
        $column = $platform === 'bale' ? 'bale_id' : 'telegram_id';

        return static::where($column, $externalId)->first();
    }

    public function respectfulName(): string
    {
        return $this->persian_name ?: $this->name;
    }

    public function isFarmMember(): bool
    {
        return $this->hasAnyRole([
            self::ROLE_SUPERVISOR,
            self::ROLE_SALES,
            self::ROLE_TEAM,
            self::ROLE_PARTNER,
            'super_admin',
        ]);
    }

    public function canRecordFinance(): bool
    {
        return $this->hasAnyRole([
            self::ROLE_SUPERVISOR,
            self::ROLE_SALES,
            'super_admin',
        ]);
    }

    public function canAssignTasks(): bool
    {
        return $this->hasAnyRole([
            self::ROLE_SUPERVISOR,
            'super_admin',
        ]);
    }

    public function canManageBatches(): bool
    {
        return $this->hasAnyRole([
            self::ROLE_SUPERVISOR,
            self::ROLE_TEAM,
            'super_admin',
        ]);
    }

    public function address(): HasOne
    {
        return $this->hasOne(Address::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'customer_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function workSession(): HasMany
    {
        return $this->hasMany(WorkSession::class);
    }

    public function workShifts(): HasMany
    {
        return $this->hasMany(WorkShift::class);
    }

    public function dailyReports(): HasMany
    {
        return $this->hasMany(DailyReport::class);
    }

    public function assignedTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assignee_id');
    }

    public function createdTasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assigned_by');
    }

    public function chatMemories(): HasMany
    {
        return $this->hasMany(ChatMemory::class);
    }

    public function partnerProfile(): HasOne
    {
        return $this->hasOne(PartnerProfile::class);
    }

    public function canManageBankSmsCallbacks(): bool
    {
        return $this->hasAnyRole([
            self::ROLE_SUPERVISOR,
            self::ROLE_SALES,
            self::ROLE_PARTNER,
            'super_admin',
        ]);
    }
}
