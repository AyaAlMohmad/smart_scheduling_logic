<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePomodoroRequest;
use App\Models\PomodoroSession;
use App\Models\StudySession;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PomodoroController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $sessions = $request->user()->pomodoroSessions()
            ->with('subject')
            ->latest()
            ->paginate(20);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $sessions->getCollection()->map(fn ($session) => [
                    'id' => (string) $session->id, 'date' => $session->created_at->format('Y-m-d g:i A'),
                    'subject' => $session->subject?->name ?? 'تركيز حر', 'subjectId' => (string) $session->subject_id,
                    'minutes' => $session->duration_minutes,
                    'deleteUrl' => route('pomodoro.destroy', $session),
                ]),
                'nextPageUrl' => $sessions->nextPageUrl(), 'previousPageUrl' => $sessions->previousPageUrl(),
            ]);
        }

        return view('pomodoro.index', [
            'sessions' => $sessions,
            'subjects' => $request->user()->subjects()->orderBy('name')->get(),
            'totalMinutesToday' => $request->user()->pomodoroSessions()
                ->whereDate('created_at', today())->sum('duration_minutes'),
        ]);
    }

    /**
     * Log a completed focus (pomodoro) session.
     */
    public function store(StorePomodoroRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $data): void {
            $session = isset($data['study_session_id'])
                ? $request->user()->studySessions()->lockForUpdate()->findOrFail($data['study_session_id'])
                : null;
            if (($data['action'] ?? 'log') === 'start') {
                abort_if(in_array($session->status, [StudySession::STATUS_COMPLETED, StudySession::STATUS_MISSED]), 422, 'هذه المهمة مكتملة أو فائتة.');
                $session->status = StudySession::STATUS_IN_PROGRESS;
                $session->save();

                return;
            }
            if (! empty($data['cycle_id']) && $request->user()->pomodoroSessions()->where('cycle_id', $data['cycle_id'])->exists()) {
                return;
            }
            $minutes = $data['duration_minutes'];
            if ($session) {
                $duration = (int) CarbonImmutable::parse($session->start_time)->diffInMinutes(CarbonImmutable::parse($session->end_time));
                $minutes = min($minutes, max(0, $duration - $session->focus_minutes));
                if ($minutes === 0) {
                    return;
                }
                $session->focus_minutes += $minutes;
                $session->status = $session->focus_minutes >= $duration ? StudySession::STATUS_COMPLETED : StudySession::STATUS_IN_PROGRESS;
                $session->save();
            }
            $request->user()->pomodoroSessions()->create([
                'subject_id' => $session?->subject_id ?? $data['subject_id'] ?? null,
                'study_session_id' => $session?->id,
                'cycle_id' => $data['cycle_id'] ?? null,
                'duration_minutes' => $minutes,
                'started_at' => now()->subMinutes($minutes),
                'ended_at' => now(),
            ]);
        });

        return $request->expectsJson()
            ? response()->json(['message' => 'Focus session saved.'])
            : back()->with('success', 'Focus session logged.');
    }

    public function destroy(Request $request, PomodoroSession $pomodoro): RedirectResponse
    {
        abort_unless($pomodoro->user_id === $request->user()->id, 403);

        $pomodoro->delete();

        return back()->with('success', 'Session removed.');
    }
}
