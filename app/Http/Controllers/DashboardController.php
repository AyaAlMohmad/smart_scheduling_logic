<?php

namespace App\Http\Controllers;

use App\Models\AssignmentExam;
use App\Models\EnergyLog;
use App\Models\StudySession;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Student overview: task stats, weekly schedule, energy tracker,
     * pomodoro totals and chart-ready analytics data.
     */
    public function index(Request $request): View|JsonResponse
    {
        $user = $request->user();
        $weekOffset = max(-52, min(52, (int) $request->query('week', 0)));
        $weekStart = CarbonImmutable::now()->startOfWeek(CarbonInterface::SUNDAY)->addWeeks($weekOffset);
        $weekEnd = $weekStart->addDays(6);

        $taskCounts = $user->assignmentsExams()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $completed = (int) ($taskCounts[AssignmentExam::STATUS_COMPLETED] ?? 0);
        $pending = (int) ($taskCounts[AssignmentExam::STATUS_PENDING] ?? 0);
        $total = $completed + $pending;

        $dueSoon = $user->assignmentsExams()->with('subject')->dueSoon()->orderBy('due_date')->limit(5)->get();
        $overdue = $user->assignmentsExams()->pending()->where('due_date', '<', now())->count();

        $weeklySessions = $user->studySessions()
            ->with('subject')
            ->whereBetween('scheduled_date', [$weekStart->toDateString(), $weekEnd->endOfDay()->toDateTimeString()])
            ->orderBy('scheduled_date')->orderBy('start_time')
            ->get()
            ->groupBy(fn (StudySession $s) => $s->scheduled_date->toDateString());

        $energyWeek = $user->energyLogs()
            ->whereBetween('date', [$weekStart->toDateString(), $weekEnd->endOfDay()->toDateTimeString()])
            ->get()
            ->keyBy(fn (EnergyLog $l) => $l->date->toDateString());

        $focusMinutesWeek = $user->pomodoroSessions()
            ->whereBetween('created_at', [$weekStart, $weekEnd->endOfDay()])
            ->sum('duration_minutes');

        // Chart data: tasks completed per day (last 14 days) + energy trend.
        $chartStart = CarbonImmutable::now()->subDays(13);
        $completedByDay = $user->assignmentsExams()
            ->completed()
            ->where('updated_at', '>=', $chartStart)
            ->select(DB::raw('DATE(updated_at) as day'), DB::raw('COUNT(*) as total'))
            ->groupBy('day')->pluck('total', 'day');

        $energyByDay = $user->energyLogs()
            ->where('date', '>=', $chartStart->toDateString())
            ->get()
            ->mapWithKeys(fn (EnergyLog $l) => [$l->date->toDateString() => $l->energyWeight()]);

        $chartLabels = collect(range(0, 13))->map(fn ($i) => $chartStart->addDays($i)->toDateString());

        $charts = [
            'labels' => $chartLabels,
            'completed_per_day' => $chartLabels->map(fn ($d) => (int) ($completedByDay[$d] ?? 0)),
            'energy_per_day' => $chartLabels->map(fn ($d) => $energyByDay[$d] ?? null),
            'subject_distribution' => $user->studySessions()
                ->whereBetween('scheduled_date', [$weekStart->toDateString(), $weekEnd->endOfDay()->toDateTimeString()])
                ->join('subjects', 'subjects.id', '=', 'study_sessions.subject_id')
                ->select('subjects.name', DB::raw('COUNT(*) as total'))
                ->groupBy('subjects.name')
                ->pluck('total', 'name'),
        ];

        $assignments = $user->assignmentsExams()->with('subject')->orderBy('due_date')->get();
        $focusSessions = $user->pomodoroSessions()->where('created_at', '>=', CarbonImmutable::now()->startOfMonth()->min(CarbonImmutable::now()->startOfWeek(CarbonInterface::SUNDAY)))->get();
        $days = ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
        $plannerData = [
            'profile' => ['name' => $user->name, 'email' => $user->email, 'studyYear' => $user->study_year],
            'push' => ['publicKey' => config('webpush.vapid.public_key'), 'configured' => (bool) (config('webpush.vapid.public_key') && config('webpush.vapid.private_key') && config('webpush.vapid.subject')), 'workerUrl' => asset('service-worker.js')],
            'today' => today()->toDateString(),
            'weekOffset' => $weekOffset,
            'subjects' => $user->subjects()->withCount([
                'assignmentsExams',
                'assignmentsExams as completed_count' => fn ($query) => $query->completed(),
                'studySessions',
                'studySessions as completed_sessions_count' => fn ($query) => $query->where('status', StudySession::STATUS_COMPLETED),
            ])->orderBy('name')->get()->map(fn ($subject) => [
                'id' => (string) $subject->id,
                'name' => $subject->name,
                'difficulty' => ['low' => 'easy', 'medium' => 'medium', 'high' => 'hard'][$subject->difficulty_level],
                'progress' => ($subject->assignments_exams_count + $subject->study_sessions_count) > 0
                    ? round(($subject->completed_count + $subject->completed_sessions_count) / ($subject->assignments_exams_count + $subject->study_sessions_count) * 100, 1)
                    : 0,
                'color' => $subject->color, 'priority' => $subject->priority ?? 3,
                'deleteUrl' => route('subjects.destroy', $subject),
                'updateUrl' => route('subjects.update', $subject),
            ]),
            'tasks' => $assignments->map(fn ($task) => [
                'id' => (string) $task->id,
                'title' => $task->title,
                'subject' => $task->subject->name,
                'subjectId' => (string) $task->subject_id,
                'type' => $task->type === 'exam' ? 'exam' : 'task',
                'date' => $task->due_date->toDateString(),
                'dueAt' => $task->due_date->format('Y-m-d\\TH:i'), 'description' => $task->description,
                'deleteUrl' => route('assignments.destroy', $task),
                'priority' => $task->priority,
                'done' => $task->status === AssignmentExam::STATUS_COMPLETED,
                'updateUrl' => route('assignments.update', $task),
            ]),
            'sessions' => $weeklySessions->flatten(1)->map(fn ($session) => [
                (string) $session->id, $session->subject->name,
                $session->notes ?: 'جلسة دراسة', $days[$session->scheduled_date->dayOfWeek],
                substr($session->start_time, 0, 5),
                $session->scheduled_date->toDateString(), substr($session->end_time, 0, 5),
                route('schedule.update', $session), $session->status,
                (string) $session->subject_id, $session->notes, route('schedule.destroy', $session), route('schedule.reschedule', $session),
                (int) $session->focus_minutes,
            ])->values(),
            'energy' => $energyWeek->get(today()->toDateString())?->energy_level
                ?? $user->energyLogs()->latest('date')->value('energy_level'),
            'notifications' => $user->appNotifications()->latest('id')->limit(20)->get()->map->plannerData(),
            'unreadNotifications' => $user->appNotifications()->unread()->count(),
            'focusMinutesToday' => (int) $focusSessions->filter(fn ($session) => $session->created_at->isToday())->sum('duration_minutes'),
            'focusMinutesWeek' => (int) $focusMinutesWeek,
            'focusDays' => $focusSessions->groupBy(fn ($session) => $session->created_at->toDateString())
                ->map(fn ($sessions) => (int) $sessions->sum('duration_minutes')),
            'weekDates' => collect(range(0, 6))->mapWithKeys(fn ($offset) => [
                $days[$weekStart->addDays($offset)->dayOfWeek] => $weekStart->addDays($offset)->toDateString(),
            ]),
            'urls' => [
                'dashboard' => route('dashboard'),
                'tasks' => route('assignments.store'),
                'subjects' => route('subjects.store'),
                'energy' => route('energy.store'),
                'generate' => route('schedule.generate'),
                'pomodoro' => route('pomodoro.store'),
                'readAll' => route('notifications.read-all'),
                'login' => route('login'),
                'sessionStore' => route('schedule.store'), 'resolveConflicts' => route('schedule.resolve-conflicts'),
                'notifications' => route('notifications.index'),
                'focusHistory' => route('pomodoro.index'), 'energyHistory' => route('energy.index'),
                'studyYear' => route('profile.study-year'),
                'profile' => route('profile.update'), 'password' => route('password.update'), 'deleteAccount' => route('profile.destroy'),
                'pushStore' => route('push.store'), 'pushDestroy' => route('push.destroy'), 'home' => url('/'),
            ],
        ];

        if ($request->expectsJson()) {
            return response()->json($plannerData);
        }

        return view('dashboard', [
            'plannerData' => $plannerData,
            'completedTasks' => $completed,
            'pendingTasks' => $pending,
            'progressRate' => $total > 0 ? round($completed / $total * 100, 1) : 0,
            'dueSoon' => $dueSoon,
            'overdueCount' => $overdue,
            'weeklySessions' => $weeklySessions,
            'energyWeek' => $energyWeek,
            'focusMinutesWeek' => (int) $focusMinutesWeek,
            'unreadNotifications' => $user->appNotifications()->unread()->count(),
            'charts' => $charts,
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
            'weekOffset' => $weekOffset,
        ]);
    }
}
