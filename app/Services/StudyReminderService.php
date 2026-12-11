<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\AssignmentExam;
use App\Models\StudySession;
use App\Models\User;
use Carbon\CarbonImmutable;

class StudyReminderService
{
    /**
     * Create a new class instance.
     */
    public function generate(?User $user = null): int
    {
        //
        $created = 0;
        AssignmentExam::query()->pending()->with('subject')
            ->when($user, fn ($query) => $query->where('user_id', $user->id))
            ->whereBetween('due_date', [now(), now()->addDay()])
            ->chunkById(100, function ($tasks) use (&$created): void {
                foreach ($tasks as $task) {
                    $lead = $task->due_date->lte(now()->addHour()) ? 'hour' : 'day';
                    $notice = AppNotification::withTrashed()->firstOrCreate([
                        'reminder_key' => "task:{$task->id}:{$task->due_date->timestamp}:{$lead}",
                    ], [
                        'user_id' => $task->user_id, 'target' => 'tasks',
                        'title' => $task->type === 'exam' ? 'اقترب موعد الاختبار' : 'اقترب موعد تسليم المهمة',
                        'message' => "{$task->title} — {$task->subject->name} — {$task->due_date->format('Y-m-d g:i A')}",
                    ]);
                    $created += (int) $notice->wasRecentlyCreated;
                }
            });
        StudySession::query()->with('subject')
            ->whereIn('status', ['scheduled', 'rescheduled', 'in_progress'])
            ->when($user, fn ($query) => $query->where('user_id', $user->id))
            ->whereDate('scheduled_date', '>=', today()->toDateString())
            ->whereDate('scheduled_date', '<=', now()->addMinutes(15)->toDateString())
            ->chunkById(100, function ($sessions) use (&$created): void {
                foreach ($sessions as $session) {
                    $starts = CarbonImmutable::parse($session->scheduled_date->toDateString().' '.$session->start_time);
                    if ($starts->lte(now()) || $starts->gt(now()->addMinutes(15))) {
                        continue;
                    }
                    $notice = AppNotification::withTrashed()->firstOrCreate([
                        'reminder_key' => "session:{$session->id}:{$starts->timestamp}",
                    ], [
                        'user_id' => $session->user_id, 'target' => 'schedule', 'title' => 'جلستك الدراسية ستبدأ قريباً',
                        'message' => "{$session->subject->name} — {$starts->format('Y-m-d g:i A')}",
                    ]);
                    $created += (int) $notice->wasRecentlyCreated;
                }
            });

        return $created;
    }
}
