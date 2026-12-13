<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\AssignmentExam;
use App\Models\EnergyLog;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Smart scheduling engine (نظام الجدولة الذكي).
 *
 * Distributes study sessions across the week by combining:
 *  - free daytime hours (every hour is usable unless a session occupies it)
 *  - subject difficulty weights (hard subjects get more + earlier slots)
 *  - the user's logged daily energy level (hard subjects land on high-energy days)
 *  - pending assignment/exam deadlines (urgent subjects are prioritised)
 */
class SmartScheduleService
{
    /** Minimum usable free-slot length in minutes. */
    private const MIN_SLOT_MINUTES = 30;

    /** Shortest session worth keeping when squeezing into a slot. */
    private const MIN_SESSION_MINUTES = 20;

    /** Gap left between relocated sessions in minutes. */
    private const BREAK_MINUTES = 15;

    /** Default schedulable day window — every hour is usable unless a session occupies it. */
    private const DAY_START = '08:00';

    private const DAY_END = '23:00';

    /**
     * Generate a smart weekly schedule for the user.
     *
     * Existing auto-generated sessions for the target week are replaced;
     * completed / in-progress sessions are preserved.
     *
     * @return Collection<int, StudySession> the newly created sessions
     */
    public function generateWeeklySchedule(User $user, ?CarbonImmutable $weekStart = null): Collection
    {
        $weekStart ??= CarbonImmutable::now()->startOfWeek(CarbonInterface::SUNDAY);
        $weekEnd = $weekStart->addDays(6);

        $subjects = $user->subjects()->get();
        if ($subjects->isEmpty()) {
            return collect();
        }

        $energyByDate = $this->energyMap($user, $weekStart, $weekEnd);
        $subjectWeights = $this->subjectWeights($user, $subjects, $weekEnd);

        // Daily cap driven by the user's latest chosen energy level:
        // low spreads sessions thinly across the week, high packs upcoming days.
        $planEnergy = $user->energyLogs()->latest('date')->value('energy_level');
        $perDayLimit = match ($planEnergy) {
            EnergyLog::LEVEL_HIGH => 4,
            EnergyLog::LEVEL_LOW => 1,
            default => 2,
        };

        return DB::transaction(function () use ($user, $subjects, $energyByDate, $subjectWeights, $weekStart, $weekEnd, $perDayLimit) {
            // Sessions that can be moved: still-pending ones in this week.
            // Completed / in-progress / missed sessions keep their slots.
            $weekSessions = $user->studySessions()
                ->whereBetween('scheduled_date', [$weekStart->toDateString(), $weekEnd->endOfDay()->toDateTimeString()])
                ->get();

            $movableBySubject = $weekSessions
                ->whereIn('status', [StudySession::STATUS_SCHEDULED, StudySession::STATUS_RESCHEDULED])
                ->sortByDesc(fn (StudySession $s) => $subjectWeights[$s->subject_id] ?? 0)
                ->groupBy('subject_id')
                ->map->values();

            $remaining = $subjects->mapWithKeys(fn (Subject $s) => [
                $s->id => $movableBySubject->get($s->id, collect())->count(),
            ])->all();
            $subjectsByNeed = $subjects->sortByDesc(fn (Subject $s) => $subjectWeights[$s->id] ?? 0)->values();

            $moved = collect();

            foreach (range(0, 6) as $offset) {
                if (array_sum($remaining) === 0) {
                    break;
                }
                $date = $weekStart->addDays($offset);
                if ($date->endOfDay()->isPast()) {
                    continue;
                }
                $dateStr = $date->toDateString();
                $dayEnergy = $energyByDate[$dateStr] ?? 2; // default medium
                $placedToday = [];

                // Prefer subjects whose difficulty matches today's energy.
                $orderedSubjects = $subjectsByNeed->sortByDesc(function (Subject $s) use ($subjectWeights, $dayEnergy) {
                    $match = $s->difficultyWeight() <= $dayEnergy ? 10 : 0;

                    return $match + ($subjectWeights[$s->id] ?? 0);
                })->values();

                // The whole day is usable: busy time is only the sessions that
                // keep their current slot plus ones already relocated here.
                $busy = $weekSessions
                    ->filter(fn (StudySession $s) => $s->scheduled_date->toDateString() === $dateStr && ! $moved->contains('id', $s->id))
                    ->concat($moved->filter(fn (StudySession $s) => $s->scheduled_date->toDateString() === $dateStr));

                $freeIntervals = $this->subtractOccupied(
                    CarbonImmutable::parse($dateStr.' '.self::DAY_START),
                    CarbonImmutable::parse($dateStr.' '.self::DAY_END),
                    $busy,
                );

                foreach ($freeIntervals as [$start, $end]) {
                    if ($date->isToday() && $start->isPast()) {
                        $start = CarbonImmutable::now()->ceilMinutes(15);
                    }
                    while ($start->addMinutes(self::MIN_SESSION_MINUTES)->lte($end)) {
                        if (count($placedToday) >= $perDayLimit) {
                            break 2;
                        }
                        $subject = $orderedSubjects->first(
                            fn (Subject $s) => ($remaining[$s->id] ?? 0) > 0 && ! isset($placedToday[$s->id])
                        );
                        if (! $subject) {
                            break 2;
                        }

                        $session = $movableBySubject[$subject->id]->shift();
                        $duration = (int) CarbonImmutable::parse($session->start_time)
                            ->diffInMinutes(CarbonImmutable::parse($session->end_time));
                        $minutes = min($duration, (int) $start->diffInMinutes($end));
                        $sessionEnd = $start->addMinutes($minutes);
                        $session->update([
                            'scheduled_date' => $dateStr,
                            'start_time' => $start->format('H:i:s'),
                            'end_time' => $sessionEnd->format('H:i:s'),
                        ]);
                        $moved->push($session->refresh());
                        $placedToday[$subject->id] = true;
                        $remaining[$subject->id]--;
                        $start = $sessionEnd->addMinutes(self::BREAK_MINUTES);
                    }
                }
            }

            return $moved;
        });
    }

    /**
     * Reschedule a single session to the next free availability slot.
     * Returns the moved session or null when no slot is available.
     */
    public function rescheduleSession(StudySession $session): ?StudySession
    {
        $user = $session->user;
        $duration = CarbonImmutable::parse($session->start_time)
            ->diffInMinutes(CarbonImmutable::parse($session->end_time));

        $occupied = $user->studySessions()
            ->active()
            ->where('id', '!=', $session->id)
            ->where('scheduled_date', '>=', now()->toDateString())
            ->get();

        // Keep the session inside its displayed week so it does not vanish
        // from the weekly grid.
        $weekEnd = CarbonImmutable::parse($session->scheduled_date)
            ->startOfWeek(CarbonInterface::SUNDAY)->addDays(6);

        for ($offset = 0; $offset < 14; $offset++) {
            $date = CarbonImmutable::now()->addDays($offset);
            if ($date->gt($weekEnd)) {
                break;
            }
            if ($offset === 0) {
                $date = CarbonImmutable::parse($session->scheduled_date)->lt($date)
                    ? CarbonImmutable::now()
                    : CarbonImmutable::parse($session->scheduled_date);
            }
            $dateStr = $date->toDateString();

            $free = $this->subtractOccupied(
                CarbonImmutable::parse($dateStr.' '.self::DAY_START),
                CarbonImmutable::parse($dateStr.' '.self::DAY_END),
                $occupied->filter(fn (StudySession $s) => $s->scheduled_date->toDateString() === $dateStr),
            );

            foreach ($free as [$start, $end]) {
                if ($date->isToday() && $start->isPast()) {
                    $start = CarbonImmutable::now()->ceilMinutes(15);
                }
                if ($start->addMinutes($duration)->lte($end)) {
                    $session->update([
                        'scheduled_date' => $dateStr,
                        'start_time' => $start->format('H:i:s'),
                        'end_time' => $start->addMinutes($duration)->format('H:i:s'),
                        'status' => StudySession::STATUS_RESCHEDULED,
                    ]);

                    AppNotification::create([
                        'user_id' => $user->id,
                        'title' => 'Session rescheduled',
                        'message' => "Your {$session->subject->name} session was moved to {$dateStr} at {$start->format('g:i A')}.",
                    ]);

                    return $session->refresh();
                }
            }
        }

        return null;
    }

    /**
     * Detect sessions overlapping each other or falling outside availability,
     * and attempt to reschedule each conflicted session.
     *
     * @return array{rescheduled: int, failed: int}
     */
    public function resolveConflicts(User $user): array
    {
        $result = ['rescheduled' => 0, 'failed' => 0];

        $sessions = $user->studySessions()
            ->active()
            ->where('scheduled_date', '>=', now()->toDateString())
            ->orderBy('scheduled_date')->orderBy('start_time')
            ->get();

        $seen = [];
        foreach ($sessions as $session) {
            $key = $session->scheduled_date->toDateString();
            $start = CarbonImmutable::parse($session->start_time);
            $end = CarbonImmutable::parse($session->end_time);

            $conflict = ($seen[$key] ?? collect())->contains(
                fn (array $i) => $start->lt($i[1]) && $end->gt($i[0])
            );

            if ($conflict) {
                $this->rescheduleSession($session) ? $result['rescheduled']++ : $result['failed']++;
            } else {
                $seen[$key] = ($seen[$key] ?? collect())->push([$start, $end]);
            }
        }

        return $result;
    }

    /**
     * Map date => energy weight (1-3) for the week, from the user's energy logs.
     *
     * @return array<string, int>
     */
    private function energyMap(User $user, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return $user->energyLogs()
            ->whereBetween('date', [$start->toDateString(), $end->endOfDay()->toDateTimeString()])
            ->get()
            ->mapWithKeys(fn (EnergyLog $log) => [$log->date->toDateString() => $log->energyWeight()])
            ->all();
    }

    /**
     * Weight each subject by difficulty + urgency of its nearest pending deadline.
     *
     * @return array<int, float>
     */
    private function subjectWeights(User $user, Collection $subjects, CarbonImmutable $weekEnd): array
    {
        $nearestDue = AssignmentExam::pending()
            ->where('user_id', $user->id)
            ->whereIn('subject_id', $subjects->pluck('id'))
            ->select('subject_id', DB::raw('MIN(due_date) as nearest'))
            ->groupBy('subject_id')
            ->pluck('nearest', 'subject_id');

        $weights = [];
        foreach ($subjects as $subject) {
            $weight = $subject->difficultyWeight() * 2;

            if (isset($nearestDue[$subject->id])) {
                $daysLeft = now()->diffInDays(CarbonImmutable::parse($nearestDue[$subject->id]), false);
                $weight += match (true) {
                    $daysLeft < 0 => 0,          // overdue handled elsewhere
                    $daysLeft <= 2 => 6,
                    $daysLeft <= 7 => 4,
                    default => 1,
                };
            }

            $weights[$subject->id] = $weight;
        }

        return $weights;
    }

    /**
     * Subtract occupied sessions from a free window, returning free intervals.
     *
     * @param  Collection<int, StudySession>  ...$occupiedGroups
     * @return array<int, array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function subtractOccupied(CarbonImmutable $start, CarbonImmutable $end, Collection ...$occupiedGroups): array
    {
        $intervals = [[$start, $end]];

        $occupied = collect($occupiedGroups)->flatten(1)
            ->sortBy(fn (StudySession $s) => $s->start_time);

        foreach ($occupied as $session) {
            $dateStr = $session->scheduled_date->toDateString();
            $busyStart = CarbonImmutable::parse($dateStr.' '.$session->start_time);
            $busyEnd = CarbonImmutable::parse($dateStr.' '.$session->end_time);

            $next = [];
            foreach ($intervals as [$s, $e]) {
                if ($busyEnd->lte($s) || $busyStart->gte($e)) {
                    $next[] = [$s, $e];

                    continue;
                }
                if ($busyStart->gt($s)) {
                    $next[] = [$s, $busyStart];
                }
                if ($busyEnd->lt($e)) {
                    $next[] = [$busyEnd, $e];
                }
            }
            $intervals = $next;
        }

        return array_values(array_filter(
            $intervals,
            fn (array $i) => $i[0]->diffInMinutes($i[1]) >= self::MIN_SLOT_MINUTES
        ));
    }
}
