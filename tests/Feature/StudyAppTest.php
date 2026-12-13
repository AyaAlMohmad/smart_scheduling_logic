<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudyAppTest extends TestCase
{
    use RefreshDatabase;

    private function userWithSubject(): array
    {
        $user = User::factory()->create();
        $subject = $user->subjects()->create([
            'name' => 'Math',
            'difficulty_level' => 'high',
        ]);

        return [$user, $subject];
    }

    public function test_focus_tracks_session_progress_and_completes_without_counting_breaks(): void
    {
        [$user, $subject] = $this->userWithSubject();
        $session = $user->studySessions()->create([
            'subject_id' => $subject->id, 'scheduled_date' => today(),
            'start_time' => '10:00', 'end_time' => '10:30', 'status' => 'scheduled',
        ]);
        $this->actingAs($user)->postJson(route('pomodoro.store'), [
            'study_session_id' => $session->id, 'action' => 'start',
        ])->assertSuccessful();
        $this->assertSame('in_progress', $session->fresh()->status);
        $payload = ['study_session_id' => $session->id, 'duration_minutes' => 25, 'cycle_id' => (string) Str::uuid()];
        $this->postJson(route('pomodoro.store'), $payload)->assertSuccessful();
        $this->postJson(route('pomodoro.store'), $payload)->assertSuccessful();
        $this->assertEquals(25, $session->fresh()->focus_minutes);
        $this->assertSame('in_progress', $session->fresh()->status);
        $this->assertSame(1, $user->pomodoroSessions()->count());
        $this->postJson(route('pomodoro.store'), [
            ...$payload, 'duration_minutes' => 5, 'cycle_id' => (string) Str::uuid(),
        ])->assertSuccessful();
        $this->assertEquals(30, $session->fresh()->focus_minutes);
        $this->assertSame('completed', $session->fresh()->status);
        $this->assertEquals(30, $user->pomodoroSessions()->sum('duration_minutes'));
    }

    public function test_focus_cannot_update_another_users_session(): void
    {
        [$owner, $subject] = $this->userWithSubject();
        $session = $owner->studySessions()->create([
            'subject_id' => $subject->id, 'scheduled_date' => today(),
            'start_time' => '10:00', 'end_time' => '10:30', 'status' => 'scheduled',
        ]);
        $this->actingAs(User::factory()->create())->postJson(route('pomodoro.store'), [
            'study_session_id' => $session->id, 'action' => 'start',
        ])->assertUnprocessable()->assertJsonValidationErrors('study_session_id');
        $this->assertSame('scheduled', $session->fresh()->status);
    }

    public function test_subject_crud(): void
    {
        [$user] = [User::factory()->create()];

        $this->actingAs($user)->post(route('subjects.store'), [
            'name' => 'Physics',
            'difficulty_level' => 'medium',
        ])->assertRedirect(route('subjects.index'));

        $subject = $user->subjects()->firstOrFail();
        $this->assertDatabaseHas('subjects', ['name' => 'Physics', 'user_id' => $user->id]);

        $this->actingAs($user)->get(route('subjects.index'))->assertOk()->assertSee('Physics');
        $this->actingAs($user)->put(route('subjects.update', $subject), [
            'difficulty_level' => 'high',
        ])->assertRedirect(route('subjects.index'));
        $this->assertEquals('high', $subject->fresh()->difficulty_level);

        $this->actingAs($user)->delete(route('subjects.destroy', $subject));
        $this->assertDatabaseMissing('subjects', ['id' => $subject->id]);
    }

    public function test_subject_validation_rejects_bad_difficulty(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('subjects.store'), [
            'name' => 'X',
            'difficulty_level' => 'impossible',
        ])->assertSessionHasErrors('difficulty_level');
    }

    public function test_assignment_crud_and_complete(): void
    {
        [$user, $subject] = $this->userWithSubject();

        $this->actingAs($user)->post(route('assignments.store'), [
            'subject_id' => $subject->id,
            'title' => 'Homework 1',
            'type' => 'assignment',
            'due_date' => now()->addDays(3)->format('Y-m-d H:i'),
        ])->assertRedirect(route('assignments.index'));

        $assignment = $user->assignmentsExams()->firstOrFail();
        $this->actingAs($user)->patch(route('assignments.complete', $assignment));
        $this->assertEquals('completed', $assignment->fresh()->status);
    }

    public function test_cannot_assign_task_to_other_users_subject(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $foreignSubject = $other->subjects()->create(['name' => 'Secret', 'difficulty_level' => 'low']);

        $this->actingAs($user)->post(route('assignments.store'), [
            'subject_id' => $foreignSubject->id,
            'title' => 'Hack',
            'type' => 'exam',
            'due_date' => now()->addDay(),
        ])->assertSessionHasErrors('subject_id');
    }

    public function test_manual_study_session_crud(): void
    {
        [$user, $subject] = $this->userWithSubject();

        $this->actingAs($user)->post(route('schedule.store'), [
            'subject_id' => $subject->id,
            'scheduled_date' => today()->toDateString(),
            'start_time' => '16:00',
            'end_time' => '17:00',
        ])->assertRedirect(route('schedule.index'));

        $this->actingAs($user)->get(route('schedule.index'))->assertOk()->assertSee('Math');
    }

    public function test_smart_schedule_generation(): void
    {
        [$user, $subject] = $this->userWithSubject();

        $physics = $user->subjects()->create(['name' => 'Physics', 'difficulty_level' => 'medium']);
        $monday = now()->startOfWeek(0);
        $this->travelTo($monday->setTime(8, 0));
        $u = $user;
        $u->energyLogs()->create(['date' => $monday->toDateString(), 'energy_level' => 'high']);
        // Two existing sessions crammed at 07:00 on a different day get relocated.
        $u->studySessions()->create(['subject_id' => $subject->id, 'scheduled_date' => $monday->copy()->addDay()->toDateString(), 'start_time' => '07:00', 'end_time' => '07:45', 'status' => 'scheduled', 'notes' => 'إنشاء مشروع']);
        $u->studySessions()->create(['subject_id' => $physics->id, 'scheduled_date' => $monday->copy()->addDay()->toDateString(), 'start_time' => '07:00', 'end_time' => '07:30', 'status' => 'scheduled', 'notes' => 'مراجعة']);
        $u->assignmentsExams()->create([
            'subject_id' => $subject->id,
            'title' => 'Exam',
            'type' => 'exam',
            'due_date' => now()->addDays(4),
        ]);

        $this->actingAs($user)->post(route('schedule.generate'))
            ->assertRedirect(route('schedule.index'));

        // Existing sessions were moved into the day's free hours, not duplicated.
        $this->assertEquals(2, $user->studySessions()->count());
        $this->assertEquals($monday->toDateString(), $user->studySessions()->first()->scheduled_date->toDateString());
        $this->assertTrue($user->studySessions()->first()->start_time >= '08:00');
        $this->assertSame('إنشاء مشروع', $user->studySessions()->where('subject_id', $subject->id)->first()->notes);
    }

    public function test_reschedule_moves_session_and_notifies(): void
    {
        [$user, $subject] = $this->userWithSubject();
        $weekEnd = now()->startOfWeek(0)->addDays(6)->toDateString();

        $session = $user->studySessions()->create([
            'subject_id' => $subject->id,
            'scheduled_date' => today(),
            'start_time' => '08:00',
            'end_time' => '09:00',
            'status' => 'scheduled',
        ]);

        $this->actingAs($user)->post(route('schedule.reschedule', $session));
        $moved = $session->fresh();
        $this->assertEquals('rescheduled', $moved->status);
        $this->assertGreaterThanOrEqual(today()->toDateString(), $moved->scheduled_date->toDateString());
        $this->assertLessThanOrEqual($weekEnd, $moved->scheduled_date->toDateString());
        $this->assertEquals(1, $user->appNotifications()->count());
    }

    public function test_availability_upsert(): void
    {
        [$user] = [User::factory()->create()];

        $this->actingAs($user)->post(route('schedule.availability'), [
            'slots' => [
                ['day_of_week' => 1, 'start_time' => '16:00', 'end_time' => '19:00'],
                ['day_of_week' => 3, 'start_time' => '16:00', 'end_time' => '18:00'],
            ],
        ]);
        $this->assertEquals(2, $user->availabilitySlots()->count());
    }

    public function test_energy_log_upsert(): void
    {
        [$user] = [User::factory()->create()];

        $this->actingAs($user)->post(route('energy.store'), [
            'date' => today()->toDateString(),
            'energy_level' => 'high',
        ]);
        $response = $this->actingAs($user)->post(route('energy.store'), [
            'date' => today()->toDateString(),
            'energy_level' => 'low',
        ]);
        $response->assertSessionHasNoErrors();

        $this->assertEquals(1, $user->energyLogs()->count());
        $this->assertEquals('low', $user->energyLogs()->first()->energy_level);
    }

    public function test_pomodoro_log(): void
    {
        [$user, $subject] = $this->userWithSubject();

        $this->actingAs($user)->post(route('pomodoro.store'), [
            'subject_id' => $subject->id,
            'duration_minutes' => 25,
        ]);

        $this->assertEquals(1, $user->pomodoroSessions()->count());
        $this->actingAs($user)->get(route('pomodoro.index'))->assertOk();
    }

    public function test_notifications_mark_all_read(): void
    {
        $user = User::factory()->create();
        $user->appNotifications()->create(['title' => 'Hi', 'message' => 'msg']);
        $user->appNotifications()->create(['title' => 'Hi2', 'message' => 'msg2']);

        $this->actingAs($user)->post(route('notifications.read-all'));
        $this->assertEquals(0, $user->appNotifications()->unread()->count());
    }

    public function test_dashboard_loads_with_stats(): void
    {
        [$user, $subject] = $this->userWithSubject();
        $user->assignmentsExams()->create([
            'subject_id' => $subject->id, 'title' => 'T1', 'type' => 'assignment',
            'due_date' => now()->addDays(2), 'status' => 'completed',
        ]);
        $user->assignmentsExams()->create([
            'subject_id' => $subject->id, 'title' => 'T2', 'type' => 'exam',
            'due_date' => now()->addDays(5),
        ]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('T2')
            ->assertSee('50'); // 1 of 2 completed = 50% progress rate
    }

    public function test_planner_data_contains_only_the_authenticated_students_records(): void
    {
        [$user, $subject] = $this->userWithSubject();
        $user->assignmentsExams()->create([
            'subject_id' => $subject->id, 'title' => 'My homework', 'type' => 'assignment',
            'due_date' => today()->addDay(), 'status' => 'completed',
        ]);
        $other = User::factory()->create();
        $other->subjects()->create(['name' => 'Private subject', 'difficulty_level' => 'low']);

        $this->actingAs($user)->getJson(route('dashboard'))
            ->assertOk()
            ->assertJsonPath('tasks.0.title', 'My homework')
            ->assertJsonPath('tasks.0.done', true)
            ->assertJsonCount(1, 'subjects')
            ->assertJsonMissing(['name' => 'Private subject']);
    }

    public function test_planner_analytics_include_the_entire_month_and_exclude_other_students(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 31)->setTime(12, 0));
        $user = User::factory()->create();
        $user->pomodoroSessions()->create(['duration_minutes' => 45])
            ->forceFill(['created_at' => '2026-12-01 10:00:00'])->save();
        $user->pomodoroSessions()->create(['duration_minutes' => 25]);
        User::factory()->create()->pomodoroSessions()->create(['duration_minutes' => 90]);

        $this->actingAs($user)->getJson(route('dashboard'))
            ->assertOk()
            ->assertJsonPath('focusMinutesToday', 25)
            ->assertJsonPath('focusMinutesWeek', 25)
            ->assertJsonPath('focusDays.2026-12-01', 45)
            ->assertJsonPath('focusDays.2026-12-31', 25);
    }

    public function test_task_priority_is_saved_and_invalid_priority_is_rejected(): void
    {
        [$user, $subject] = $this->userWithSubject();
        $payload = [
            'subject_id' => $subject->id, 'title' => 'Important task', 'type' => 'assignment',
            'due_date' => today()->addDay()->toDateString(), 'priority' => 'high',
        ];
        $this->actingAs($user)->postJson(route('assignments.store'), $payload)->assertRedirect();
        $task = $user->assignmentsExams()->firstOrFail();
        $this->assertSame('high', $task->priority);
        $this->patchJson(route('assignments.update', $task), ['priority' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('priority');
        $this->assertSame('high', $task->fresh()->priority);
    }

    public function test_planner_does_not_allow_updating_another_students_task(): void
    {
        [$owner, $subject] = $this->userWithSubject();
        $task = $owner->assignmentsExams()->create([
            'subject_id' => $subject->id, 'title' => 'Private task', 'type' => 'assignment',
            'due_date' => today()->addDay(),
        ]);
        $this->actingAs(User::factory()->create())
            ->patchJson(route('assignments.update', $task), ['status' => 'completed'])
            ->assertForbidden();
        $this->assertSame('pending', $task->fresh()->status);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('subjects.index'))->assertRedirect(route('login'));
        $this->get(route('schedule.index'))->assertRedirect(route('login'));
    }
}
