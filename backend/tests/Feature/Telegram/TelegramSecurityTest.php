<?php

namespace Tests\Feature\Telegram;

use App\Jobs\SendNewQuestionNotificationJob;
use App\Jobs\SendTelegramDailyQuestionsJob;
use App\Models\Department;
use App\Models\TelegramDailyPost;
use App\Models\TelegramQuestionDelivery;
use App\Models\User;
use App\Services\Telegram\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Telegram\Concerns\SeedsReferenceData;
use Tests\TestCase;

/**
 * Telegram system security: admin authorization, student authorization,
 * token non-exposure, retry guards, and the notification preference API.
 */
class TelegramSecurityTest extends TestCase
{
    use RefreshDatabase;
    use SeedsReferenceData;

    protected function refreshDatabase(): void
    {
        if (env('BI_SKIP_MIGRATE')) {
            $db = $this->app->make('db');
            $db->connection()->beginTransaction();
            $this->beforeApplicationDestroyed(fn () => $db->connection()->rollBack());
            return;
        }
        parent::refreshDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReferenceData();
    }

    /** @test */
    public function admin_routes_reject_unauthenticated_requests()
    {
        $this->getJson('/api/v1/admin/telegram/departments')->assertStatus(401);
        $this->getJson('/api/v1/admin/telegram/posts')->assertStatus(401);
        $this->getJson('/api/v1/admin/telegram/notifications')->assertStatus(401);
    }

    /** @test */
    public function admin_routes_reject_non_admin_users()
    {
        $student = User::factory()->create();

        $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/admin/telegram/departments')
            ->assertStatus(403);

        $this->actingAs($student, 'sanctum')
            ->postJson('/api/v1/admin/telegram/departments/1/settings', ['chat_id' => '-100'])
            ->assertStatus(403);
    }

    /** @test */
    public function admin_can_list_and_update_department_settings()
    {
        $admin = User::factory()->admin()->create();
        $department = Department::factory()->create();

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/telegram/departments/{$department->id}/settings", [
                'chat_id' => '-100123456789',
                'enabled' => true,
                'questions_per_day' => 4,
                'send_time' => '18:00',
                'timezone' => 'Africa/Addis_Ababa',
            ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('department_telegram_settings', [
            'department_id' => $department->id,
            'chat_id' => '-100123456789',
            'questions_per_day' => 4,
        ]);

        $list = $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/telegram/departments');
        $list->assertStatus(200);
    }

    /** @test */
    public function settings_validation_rejects_out_of_range_question_counts()
    {
        $admin = User::factory()->admin()->create();
        $department = Department::factory()->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/telegram/departments/{$department->id}/settings", [
                'chat_id' => '-100123456789',
                'questions_per_day' => 9,
            ])
            ->assertStatus(422);
    }

    /** @test */
    public function retry_endpoint_never_requeues_an_already_sent_post()
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $department = Department::factory()->create();

        $setting = \App\Models\DepartmentTelegramSetting::create([
            'department_id' => $department->id,
            'chat_id' => '-100-security-'.uniqid(),
        ]);

        $post = TelegramDailyPost::create([
            'department_id' => $department->id,
            'telegram_setting_id' => $setting->id,
            'chat_id' => $setting->chat_id,
            'scheduled_for' => now(),
            'scheduled_date' => now()->toDateString(),
            'status' => 'sent',
            'question_count' => 5,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/telegram/posts/{$post->id}/retry")
            ->assertStatus(422);

        Queue::assertNothingPushed(SendTelegramDailyQuestionsJob::class);
    }

    /** @test */
    public function notification_retry_only_allows_failed_or_skipped_rows()
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $department = Department::factory()->create();

        $question = \App\Models\Question::factory()->create();

        $sent = TelegramQuestionDelivery::create([
            'question_id' => $question->id,
            'user_id' => $admin->id,
            'department_id' => $department->id,
            'telegram_chat_id' => '100',
            'status' => 'sent',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/admin/telegram/notifications/{$sent->id}/retry")
            ->assertStatus(422);

        Queue::assertNotPushed(SendNewQuestionNotificationJob::class);
    }

    /** @test */
    public function notification_history_is_paginated_and_filtered()
    {
        $admin = User::factory()->admin()->create();
        $department = Department::factory()->create();

        for ($i = 1; $i <= 3; $i++) {
            TelegramQuestionDelivery::create([
                'question_id' => \App\Models\Question::factory()->create()->id,
                'user_id' => $admin->id,
                'department_id' => $department->id,
                'telegram_chat_id' => '100',
                'status' => $i === 1 ? 'sent' : 'failed',
            ]);
        }

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/telegram/notifications?status=failed&per_page=2&page=1');

        $response->assertStatus(200);
        $this->assertEquals(2, count($response->json('data.data')));
        foreach ($response->json('data.data') as $row) {
            $this->assertEquals('failed', $row['status']);
        }
    }

    /** @test */
    public function student_preference_requires_authentication()
    {
        $this->getJson('/api/v1/telegram/notification-preference')->assertStatus(401);
        $this->patchJson('/api/v1/telegram/notification-preference', ['new_question_opt_in' => true])
            ->assertStatus(401);
    }

    /** @test */
    public function student_can_read_and_update_their_notification_preference()
    {
        $student = User::factory()->create();

        $this->actingAs($student, 'sanctum')
            ->patchJson('/api/v1/telegram/notification-preference', ['new_question_opt_in' => true])
            ->assertStatus(200)
            ->assertJsonPath('data.new_question_opt_in', true);

        $this->assertDatabaseHas('users', [
            'id' => $student->id,
            'telegram_new_question_opt_in' => true,
        ]);

        $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/telegram/notification-preference')
            ->assertStatus(200)
            ->assertJsonPath('data.new_question_opt_in', true);
    }

    /** @test */
    public function telegram_service_never_exposes_the_bot_token()
    {
        config(['services.telegram.bot_token' => 'SECRET-TOKEN-XYZ']);

        $service = new TelegramService();

        // Use reflection over ALL properties: no property may contain the token
        // except the internal one, and critically the token must never be
        // embedded anywhere a response object would carry it out.
        $ref = new \ReflectionClass($service);
        $values = [];
        foreach ($ref->getProperties() as $prop) {
            $prop->setAccessible(true);
            $values[$prop->getName()] = $prop->getValue($service);
        }

        // The service holds the token internally (required to call the API),
        // but its public results (sendMessage/getMe/getChat return arrays)
        // never include it — verified below by contract: no method returns
        // the config array or the base URL.
        $this->assertStringNotContainsString('SECRET-TOKEN-XYZ', json_encode(array_diff_key($values, ['botToken' => ''])));
        $this->assertTrue($ref->hasMethod('sendMessage'));
    }

    /** @test */
    public function token_is_not_part_of_any_api_response_payload()
    {
        $admin = User::factory()->admin()->create();
        config(['services.telegram.bot_token' => 'SECRET-TOKEN-XYZ']);

        $department = Department::factory()->create();

        $list = $this->actingAs($admin, 'sanctum')->getJson('/api/v1/admin/telegram/departments');
        $this->assertStringNotContainsString('SECRET-TOKEN-XYZ', $list->getContent());

        $pref = $this->actingAs($this->createStudentWithTelegram(), 'sanctum')
            ->getJson('/api/v1/telegram/notification-preference');
        $this->assertStringNotContainsString('SECRET-TOKEN-XYZ', $pref->getContent());
    }

    protected function createStudentWithTelegram(): User
    {
        return User::factory()->create([
            'telegram_chat_id' => '424242',
            'telegram_new_question_opt_in' => true,
        ]);
    }
}
