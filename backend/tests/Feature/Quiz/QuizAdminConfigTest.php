<?php

namespace Tests\Feature\Quiz;

use App\Models\League;
use App\Models\Role;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

class QuizAdminConfigTest extends QuizTestCase
{
    private function admin(): User
    {
        $role = Role::firstOrCreate(
            ['slug' => 'admin'],
            ['name' => 'Admin', 'description' => 'Administrator']
        );

        return User::factory()->create(['role_id' => $role->id]);
    }

    public function test_admin_can_create_update_and_delete_leagues(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin, ['*']);

        $this->postJson('/api/v1/admin/leagues', [
            'name' => 'Science League',
            'description' => 'Physics, chemistry, biology',
            'is_active' => true,
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Science League');

        $league = League::where('slug', 'science-league')->firstOrFail();

        $this->putJson("/api/v1/admin/leagues/{$league->id}", ['name' => 'Science League 2026'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Science League 2026');

        $this->getJson('/api/v1/admin/leagues')->assertOk();

        $this->deleteJson("/api/v1/admin/leagues/{$league->id}")->assertOk();
        $this->assertDatabaseMissing('leagues', ['id' => $league->id]);
    }

    public function test_admin_can_manage_streak_milestones(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin, ['*']);

        $this->postJson('/api/v1/admin/streak-milestones', [
            'required_days' => 5,
            'reward_xp' => 50,
            'name' => '5 Day Streak',
        ])->assertCreated();

        $this->assertDatabaseHas('streak_milestones', ['required_days' => 5, 'reward_xp' => 50]);

        $milestone = \App\Models\StreakMilestone::where('required_days', 5)->firstOrFail();

        $this->putJson("/api/v1/admin/streak-milestones/{$milestone->id}", [
            'reward_xp' => 100,
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.reward_xp', 100)
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/v1/admin/streak-milestones')->assertOk();
    }

    public function test_students_cannot_access_admin_endpoints(): void
    {
        $student = $this->makeStudent();
        $this->asUser($student);

        $this->getJson('/api/v1/admin/leagues')->assertForbidden();
        $this->postJson('/api/v1/admin/streak-milestones', [
            'required_days' => 5,
            'reward_xp' => 50,
            'name' => 'x',
        ])->assertForbidden();
    }

    public function test_student_can_join_a_league(): void
    {
        $category = $this->quizCategory();
        $league = League::create(['name' => 'Science League', 'slug' => 'science', 'is_active' => true]);
        $student = $this->makeStudent();

        $this->asUser($student)->postJson("/api/v1/leagues/{$league->id}/join")
            ->assertOk()
            ->assertJsonPath('message', 'Joined Science League.');

        $this->assertDatabaseHas('league_memberships', [
            'user_id' => $student->id,
            'league_id' => $league->id,
            'is_active' => true,
        ]);
    }
}
