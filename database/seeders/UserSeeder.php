<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $requiredRoles = [
            'super_admin',
            User::ROLE_SUPERVISOR,
            User::ROLE_SALES,
            User::ROLE_TEAM,
            User::ROLE_PARTNER,
        ];

        foreach ($requiredRoles as $roleName) {
            Role::firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);
        }

        $defaultPassword = $this->envOrDefault('TEAM_DEFAULT_PASSWORD', 'DreamWorm@1405');

        $members = [
            [
                'match' => [
                    'phone' => $this->envOrDefault('TEAM_MEHRDAD_PHONE', '09191903665'),
                ],
                'attributes' => [
                    'name' => 'Mehrdad',
                    'persian_name' => 'مهرداد',
                    'email' => $this->envOrDefault('TEAM_MEHRDAD_EMAIL', 'mehrdad.dindar@live.com'),
                    'telegram_id' => $this->nullableInt(env('TEAM_MEHRDAD_TELEGRAM_ID')),
                    'telegram_username' => $this->nullableString(env('TEAM_MEHRDAD_TELEGRAM_USERNAME')),
                    'bale_id' => $this->nullableInt(env('TEAM_MEHRDAD_BALE_ID')),
                ],
                'roles' => [
                    'super_admin',
                    User::ROLE_SUPERVISOR,
                    User::ROLE_PARTNER,
                ],
            ],
            [
                'match' => [
                    'name' => 'Kasra',
                ],
                'attributes' => [
                    'persian_name' => 'کسرا',
                    'phone' => $this->nullableString(env('TEAM_KASRA_PHONE')),
                    'email' => $this->nullableString(env('TEAM_KASRA_EMAIL')),
                    'telegram_id' => $this->nullableInt(env('TEAM_KASRA_TELEGRAM_ID')),
                    'telegram_username' => $this->nullableString(env('TEAM_KASRA_TELEGRAM_USERNAME')),
                    'bale_id' => $this->nullableInt(env('TEAM_KASRA_BALE_ID')),
                ],
                'roles' => [
                    User::ROLE_TEAM,
                    User::ROLE_PARTNER,
                ],
            ],
            [
                'match' => [
                    'name' => 'Yousef',
                ],
                'attributes' => [
                    'persian_name' => 'یوسف',
                    'phone' => $this->nullableString(env('TEAM_YOUSEF_PHONE')),
                    'email' => $this->nullableString(env('TEAM_YOUSEF_EMAIL')),
                    'telegram_id' => $this->nullableInt(env('TEAM_YOUSEF_TELEGRAM_ID')),
                    'telegram_username' => $this->nullableString(env('TEAM_YOUSEF_TELEGRAM_USERNAME')),
                    'bale_id' => $this->nullableInt(env('TEAM_YOUSEF_BALE_ID')),
                ],
                'roles' => [
                    User::ROLE_SALES,
                    User::ROLE_TEAM,
                    User::ROLE_PARTNER,
                ],
            ],
        ];

        foreach ($members as $member) {
            $user = User::where($member['match'])->first();

            if (! $user && ! empty($member['attributes']['email'])) {
                $user = User::where('email', $member['attributes']['email'])->first();
            }

            $payload = array_merge($member['match'], array_filter(
                $member['attributes'],
                fn ($value) => ! is_null($value)
            ));

            if ($user) {
                $user->update($payload);
            } else {
                $payload['password'] = Hash::make($defaultPassword);
                $user = User::create($payload);
            }

            $user->syncRoles($member['roles']);
        }
    }

    private function envOrDefault(string $key, string $default): string
    {
        $value = env($key);

        return (is_null($value) || trim((string) $value) === '') ? $default : trim((string) $value);
    }

    private function nullableInt(mixed $value): ?int
    {
        if (is_null($value) || trim((string) $value) === '') {
            return null;
        }

        return (int) $value;
    }

    private function nullableString(mixed $value): ?string
    {
        if (is_null($value) || trim((string) $value) === '') {
            return null;
        }

        return ltrim(trim((string) $value), '@');
    }
}
