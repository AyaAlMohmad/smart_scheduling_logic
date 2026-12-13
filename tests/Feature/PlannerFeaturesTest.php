<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\StudyAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PlannerFeaturesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic feature test example.
     */
    public function test_manual_session_changes_create_a_notification_but_status_updates_do_not(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $subject = $user->subjects()->create(['name' => 'Math', 'difficulty_level' => 'medium']);
        $session = $user->studySessions()->create([
            'subject_id' => $subject->id, 'scheduled_date' => today()->addDay(),
            'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'scheduled',
        ]);
        $this->actingAs($user)->put(route('schedule.update', $session), ['status' => 'completed'])->assertRedirect();
        $this->assertSame(0, $user->appNotifications()->count());
        $this->put(route('schedule.update', $session), ['start_time' => '11:00', 'end_time' => '12:00'])->assertRedirect();
        $this->assertSame(1, $user->appNotifications()->count());
        $this->assertSame('11:00', substr($session->fresh()->start_time, 0, 5));
        $this->assertStringContainsString('11:00 AM', $user->appNotifications()->firstOrFail()->message);
    }

    public function test_reminders_are_deduplicated_and_skip_completed_and_past_items(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 9)->setTime(9, 0));
        $user = User::factory()->create();
        $subject = $user->subjects()->create(['name' => 'Physics', 'difficulty_level' => 'high']);
        foreach ([['Soon', now()->addHours(20), 'pending'], ['Done', now()->addHours(2), 'completed'], ['Past', now()->subHour(), 'pending']] as [$title, $date, $status]) {
            $user->assignmentsExams()->create(['subject_id' => $subject->id, 'title' => $title, 'type' => 'exam', 'due_date' => $date, 'status' => $status]);
        }
        $user->studySessions()->create([
            'subject_id' => $subject->id, 'scheduled_date' => today(), 'start_time' => '09:10', 'end_time' => '10:00', 'status' => 'scheduled',
        ]);
        $this->artisan('study:remind')->assertSuccessful();
        $this->artisan('study:remind')->assertSuccessful();
        $this->assertSame(2, $user->appNotifications()->count());
        $this->assertStringContainsString('2026-12-10 5:00 AM', $user->appNotifications()->where('target', 'tasks')->firstOrFail()->message);
        $this->assertStringContainsString('2026-12-09 9:10 AM', $user->appNotifications()->where('target', 'schedule')->firstOrFail()->message);
        $notification = $user->appNotifications()->firstOrFail();
        $this->actingAs($user)->delete(route('notifications.destroy', $notification))->assertRedirect();
        $this->artisan('study:remind')->assertSuccessful();
        $this->assertSame(1, $user->appNotifications()->count());
    }

    public function test_notification_feed_and_actions_are_scoped_to_the_current_user(): void
    {
        $user = User::factory()->create();
        $notification = $user->appNotifications()->create(['title' => 'My notice', 'message' => 'For me']);
        $foreign = User::factory()->create()->appNotifications()->create(['title' => 'Private notice', 'message' => 'Private']);
        $this->actingAs($user)->getJson(route('notifications.index'))
            ->assertOk()->assertJsonPath('data.0.title', 'My notice')->assertJsonPath('unreadCount', 1)
            ->assertJsonMissing(['title' => 'Private notice']);
        $this->patchJson(route('notifications.read', $foreign))->assertForbidden();
        $this->deleteJson(route('notifications.destroy', $foreign))->assertForbidden();
        $this->patch(route('notifications.read', $notification))->assertRedirect();
        $this->assertTrue($notification->fresh()->is_read);
    }

    public function test_subject_progress_includes_sessions_from_all_weeks_and_exams(): void
    {
        $user = User::factory()->create();
        $subject = $user->subjects()->create(['name' => 'Programming', 'difficulty_level' => 'medium']);
        $empty = $user->subjects()->create(['name' => 'Empty', 'difficulty_level' => 'low']);
        $user->assignmentsExams()->create([
            'subject_id' => $subject->id, 'title' => 'Exam', 'type' => 'exam',
            'due_date' => today(), 'status' => 'completed',
        ]);
        $sessions = collect([0, 14])->map(fn ($days) => $user->studySessions()->create([
            'subject_id' => $subject->id, 'scheduled_date' => today()->addDays($days),
            'start_time' => '09:00', 'end_time' => '10:00', 'status' => 'scheduled',
        ]));
        $this->actingAs($user)->getJson(route('dashboard'))->assertOk()
            ->assertJsonPath('subjects.0.id', (string) $empty->id)
            ->assertJsonPath('subjects.0.progress', 0)
            ->assertJsonPath('subjects.1.progress', 33.3);
        $this->put(route('schedule.update', $sessions[0]), ['status' => 'completed'])->assertRedirect();
        $this->getJson(route('dashboard'))->assertOk()->assertJsonPath('subjects.1.progress', 66.7);
        $this->put(route('schedule.update', $sessions[1]), ['status' => 'completed'])->assertRedirect();
        $this->getJson(route('dashboard'))->assertOk()->assertJsonPath('subjects.1.progress', 100);
        $this->put(route('schedule.update', $sessions[0]), ['status' => 'scheduled'])->assertRedirect();
        $this->getJson(route('dashboard'))->assertOk()->assertJsonPath('subjects.1.progress', 66.7);
    }

    public function test_dashboard_exposes_management_data_without_other_students_records(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $user->availabilitySlots()->create(['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '11:00']);
        User::factory()->create()->availabilitySlots()->create(['day_of_week' => 2, 'start_time' => '16:00', 'end_time' => '18:00']);
        $this->actingAs($user)->getJson(route('dashboard'))->assertOk()
            ->assertJsonPath('profile.email', $user->email);
    }

    public function test_push_subscription_rejects_private_endpoints_and_cannot_be_stolen(): void
    {
        $user = User::factory()->create();
        $payload = ['endpoint' => 'https://127.0.0.1/private', 'keys' => ['p256dh' => str_repeat('A', 87), 'auth' => str_repeat('B', 22)]];
        $this->actingAs($user)->postJson(route('push.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('endpoint');
        $payload['endpoint'] = 'https://fcm.googleapis.com/fcm/send/test-subscription';
        $this->postJson(route('push.store'), $payload)->assertSuccessful();
        $this->assertSame(1, $user->pushSubscriptions()->count());
        $this->actingAs(User::factory()->create())->postJson(route('push.store'), $payload)->assertConflict();
        $this->deleteJson(route('push.destroy'), ['endpoint' => $payload['endpoint']])->assertSuccessful();
        $this->assertSame(1, $user->pushSubscriptions()->count());
        $this->actingAs($user)->deleteJson(route('push.destroy'), ['endpoint' => $payload['endpoint']])->assertSuccessful();
        $this->assertSame(0, $user->pushSubscriptions()->count());
    }

    public function test_subject_color_can_be_optional_changed_and_cleared_without_losing_priority(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson(route('subjects.store'), ['name' => 'Design', 'difficulty_level' => 'medium'])->assertRedirect();
        $subject = $user->subjects()->firstOrFail();
        $this->assertNull($subject->color);
        $this->assertSame(3, $subject->priority);
        $this->getJson(route('dashboard'))->assertOk()->assertJsonPath('subjects.0.color', null);

        $this->patchJson(route('subjects.update', $subject), ['color' => '#8abc3f', 'priority' => 2])->assertRedirect();
        $this->getJson(route('dashboard'))->assertOk()
            ->assertJsonPath('subjects.0.color', '#8abc3f')->assertJsonPath('subjects.0.priority', 2);
        $this->patchJson(route('subjects.update', $subject), ['color' => null])->assertRedirect();
        $this->assertNull($subject->fresh()->color);
        $this->assertSame(2, $subject->fresh()->priority);
        $this->getJson(route('dashboard'))->assertOk()->assertJsonPath('subjects.0.color', null);
    }

    public function test_subject_colors_and_priorities_reject_unsafe_or_unsupported_values(): void
    {
        $user = User::factory()->create();
        $subject = $user->subjects()->create(['name' => 'Math', 'difficulty_level' => 'medium', 'color' => '#123456', 'priority' => 4]);

        $this->actingAs($user)->patchJson(route('subjects.update', $subject), [
            'color' => '#ffffff;background:url(https://example.test)', 'priority' => 6,
        ])->assertUnprocessable()->assertJsonValidationErrors(['color', 'priority']);

        $this->assertSame('#123456', $subject->fresh()->color);
        $this->assertSame(4, $subject->fresh()->priority);
    }

    public function test_study_year_settings_require_authentication(): void
    {
        $this->patchJson(route('profile.study-year'), ['study_year' => 'السنة الثالثة الجامعية'])->assertUnauthorized();
    }

    public function test_study_year_is_saved_for_the_authenticated_student_and_displayed_in_the_sidebar(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $year = 'الصف الثاني الثانوي';
        $originalName = $user->name;

        $this->actingAs($user)->patchJson(route('profile.study-year'), [
            'study_year' => $year, 'user_id' => $other->id, 'name' => 'Changed name',
        ])->assertOk()->assertJsonPath('studyYear', $year);

        $this->assertSame($year, $user->fresh()->study_year);
        $this->assertSame($originalName, $user->fresh()->name);
        $this->assertNull($other->fresh()->study_year);
        $this->getJson(route('dashboard'))->assertOk()->assertJsonPath('profile.studyYear', $year);
        $this->get(route('dashboard'))->assertOk()->assertSee('<small id="studyYearLabel">'.$year.'</small>', false)
            ->assertSee('id="studyYearForm"', false)->assertDontSee('id="enablePush"', false);
    }

    public function test_study_year_rejects_invalid_values_and_can_be_cleared(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->patchJson(route('profile.study-year'), ['study_year' => 'السنة الأولى الجامعية'])->assertOk();
        foreach ([[], ['study_year' => str_repeat('x', 101)], ['study_year' => ['invalid']]] as $payload) {
            $this->patchJson(route('profile.study-year'), $payload)->assertUnprocessable()->assertJsonValidationErrors('study_year');
            $this->assertSame('السنة الأولى الجامعية', $user->fresh()->study_year);
        }

        $this->patchJson(route('profile.study-year'), ['study_year' => null])->assertOk()->assertJsonPath('studyYear', null);
        $this->assertNull($user->fresh()->study_year);
        $this->get(route('dashboard'))->assertOk()->assertSee('<small id="studyYearLabel">مساحتك الدراسية</small>', false);
    }

    public function test_study_year_is_escaped_when_displayed(): void
    {
        $user = User::factory()->create();
        $value = '<script>alert(1)</script>';

        $this->actingAs($user)->patchJson(route('profile.study-year'), ['study_year' => $value])->assertOk();

        $this->get(route('dashboard'))->assertOk()->assertSee('<small id="studyYearLabel">'.e($value).'</small>', false)
            ->assertDontSee('<small id="studyYearLabel">'.$value.'</small>', false);
    }

    public function test_focus_history_displays_twelve_hour_times_with_am_and_pm(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 9)->setTime(0, 5));
        $user = User::factory()->create();
        foreach ([[0, 5, '12:05 AM'], [12, 5, '12:05 PM'], [23, 15, '11:15 PM']] as [$hour, $minute, $display]) {
            $this->travelTo(now()->setTime($hour, $minute));
            $user->pomodoroSessions()->create(['duration_minutes' => 25]);

            $this->actingAs($user)->getJson(route('pomodoro.index'))->assertOk()
                ->assertJsonPath('data.0.date', '2026-12-09 '.$display);
        }
    }

    public function test_new_notifications_dispatch_web_push_only_to_subscribed_users(): void
    {
        Notification::fake();
        config(['webpush.vapid.public_key' => 'public', 'webpush.vapid.private_key' => 'private']);
        $user = User::factory()->create();
        $user->pushSubscriptions()->create(['endpoint' => 'https://fcm.googleapis.com/fcm/send/test', 'public_key' => 'key', 'auth_token' => 'token', 'content_encoding' => 'aes128gcm']);
        $user->appNotifications()->create(['title' => 'Reminder', 'message' => 'Study time']);
        Notification::assertSentTo($user, StudyAlert::class);
    }
}
