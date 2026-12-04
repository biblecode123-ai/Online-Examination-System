<?php

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Schema;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition()
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', // password
            'role_id' => $this->roleIdFor('student'),
            'telegram_username' => null,
            'telegram_chat_id' => null,
            'email_verified' => true,
        ];
    }

    /**
     * Indicate that the user is an admin.
     *
     * @return static
     */
    public function admin()
    {
        return $this->state(fn (array $attributes) => [
            'role_id' => $this->roleIdFor('admin'),
        ]);
    }

    /**
     * Indicate that the user is an encoder.
     *
     * @return static
     */
    public function encoder()
    {
        return $this->state(fn (array $attributes) => [
            'role_id' => $this->roleIdFor('encoder'),
        ]);
    }

    /**
     * Indicate that the user is a student.
     *
     * @return static
     */
    public function student()
    {
        return $this->state(fn (array $attributes) => [
            'role_id' => $this->roleIdFor('student'),
        ]);
    }

    /**
     * Resolve a role id by slug from the roles table when it exists.
     * On a fresh schema the roles table is empty, so create the canonical
     * role on demand — the hardcoded fallback ids below cannot satisfy
     * users_role_id_foreign on MySQL (SQLite ignores the FK, which is why
     * this only surfaced under MySQL).
     */
    private function roleIdFor(string $slug): int
    {
        if (Schema::hasTable('roles')) {
            $id = Role::where('slug', $slug)->value('id');
            if ($id !== null) {
                return (int) $id;
            }

            $role = Role::firstOrCreate(
                ['slug' => $slug],
                ['name' => ucfirst($slug), 'description' => ucfirst($slug)]
            );

            return (int) $role->id;
        }

        return ['admin' => 1, 'teacher' => 3, 'encoder' => 4][$slug] ?? 2;
    }
}
