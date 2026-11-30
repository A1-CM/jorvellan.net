<?php

namespace App\Http\Controllers;

use App\Models\ActivityEntry;
use App\Models\ImprovementAction;
use App\Models\ProcessObservation;
use App\Models\ProcessRecord;
use App\Models\User;
use App\Models\WorkflowStage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkspaceController extends Controller
{
    public function dashboard(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $processes = ProcessRecord::query()->where('user_id', $user->id)->withCount(['workflowStages', 'observations', 'improvementActions'])->orderBy('name')->get();
        $observations = ProcessObservation::query()->whereHas('processRecord', fn ($query) => $query->where('user_id', $user->id));
        $actions = ImprovementAction::query()->whereHas('processRecord', fn ($query) => $query->where('user_id', $user->id));
        $openActions = (clone $actions)->whereNotIn('status', ['Complete', 'Cancelled']);
        $lateActions = (clone $openActions)->whereNotNull('due_on')->whereDate('due_on', '<', today());
        $dueSoonActions = (clone $openActions)->whereNotNull('due_on')->whereBetween('due_on', [today(), today()->addDays(7)]);
        $pendingReview = (clone $observations)->where('review_status', 'needs_review');
        $blockedStages = WorkflowStage::query()
            ->whereHas('processRecord', fn ($query) => $query->where('user_id', $user->id))
            ->whereIn('status', ['Blocked', 'Waiting'])
            ->with('processRecord:id,name')
            ->get();

        $prompts = collect();
        foreach ($lateActions->with('processRecord:id,name')->limit(5)->get() as $action) {
            $prompts->push([
                'type' => 'overdue_action',
                'title' => $action->title,
                'detail' => $action->processRecord?->name.' · Due '.($action->due_on?->format('M j, Y') ?? 'date not set'),
                'process_id' => $action->process_record_id,
                'action_id' => $action->id,
            ]);
        }
        foreach ($blockedStages->take(5) as $stage) {
            $prompts->push([
                'type' => 'blocked_stage',
                'title' => $stage->name.' needs attention',
                'detail' => $stage->processRecord?->name.' · '.$stage->status,
                'process_id' => $stage->process_record_id,
                'stage_id' => $stage->id,
            ]);
        }
        foreach ($pendingReview->with(['processRecord:id,name', 'workflowStage:id,name'])->latest('observed_on')->limit(5)->get() as $observation) {
            $prompts->push([
                'type' => 'observation_review',
                'title' => $observation->title,
                'detail' => $observation->processRecord?->name.' · '.($observation->workflowStage?->name ?? 'Process level').' · Review pending',
                'process_id' => $observation->process_record_id,
                'stage_id' => $observation->workflow_stage_id,
                'observation_id' => $observation->id,
            ]);
        }

        $activities = ActivityEntry::query()->where('user_id', $user->id)->latest()->limit(8)->get();
        $formatAction = static fn (ImprovementAction $action): array => [
            'id' => $action->id,
            'title' => $action->title,
            'process' => $action->processRecord?->name,
            'due_on' => $action->due_on?->format('M j, Y'),
            'href' => route('improvements.show', $action),
        ];
        $formatStage = static fn (WorkflowStage $stage): array => [
            'id' => $stage->id,
            'title' => $stage->name,
            'process' => $stage->processRecord?->name,
            'status' => $stage->status,
            'href' => route('processes.show', $stage->process_record_id),
        ];
        $formatObservation = static fn (ProcessObservation $observation): array => [
            'id' => $observation->id,
            'title' => $observation->title,
            'process' => $observation->processRecord?->name,
            'href' => route('observations.show', $observation),
        ];

        return $this->appPage('dashboard', 'Workspace', 'Review your process records, actions, and activity.', [
            'stats' => [
                'processes' => $processes->count(),
                'departments' => $processes->pluck('department')->filter()->unique()->count(),
                'stages' => $processes->sum('workflow_stages_count'),
                'observations' => (clone $observations)->count(),
                'reviews' => $pendingReview->count(),
                'actions_open' => $openActions->count(),
                'actions_late' => $lateActions->count(),
                'actions_due_soon' => $dueSoonActions->count(),
                'blocked_stages' => (clone $blockedStages)->count(),
            ],
            'breakdowns' => [
                'departments' => $processes->countBy('department')->map(fn (int $count, string $department): array => ['label' => $department ?: 'Unassigned', 'count' => $count])->values(),
                'process_status' => $processes->countBy('status')->map(fn (int $count, string $status): array => ['label' => $status, 'count' => $count])->values(),
                'risk' => $processes->countBy('risk_level')->map(fn (int $count, string $risk): array => ['label' => $risk, 'count' => $count])->values(),
                'action_status' => (clone $openActions)->select('status', DB::raw('count(*) as aggregate'))->groupBy('status')->get()->map(fn (ImprovementAction $action): array => ['label' => $action->status, 'count' => (int) $action->aggregate])->values(),
            ],
            'processes' => $processes->take(8)->map(fn (ProcessRecord $process): array => [
                'id' => $process->id,
                'name' => $process->name,
                'category' => $process->category,
                'department' => $process->department,
                'status' => $process->status,
                'stages' => $process->workflow_stages_count,
            ])->values(),
            'prompts' => $prompts->values(),
            'follow_up' => [
                'overdue' => (clone $lateActions)->with('processRecord:id,name')->orderBy('due_on')->limit(5)->get()->map($formatAction)->values(),
                'due_soon' => (clone $dueSoonActions)->with('processRecord:id,name')->orderBy('due_on')->limit(5)->get()->map($formatAction)->values(),
                'blocked' => $blockedStages->take(5)->map($formatStage)->values(),
                'reviews' => (clone $pendingReview)->with('processRecord:id,name')->latest('observed_on')->limit(5)->get()->map($formatObservation)->values(),
            ],
            'activities' => $activities->map(fn (ActivityEntry $activity): array => [
                'summary' => $activity->summary,
                'action' => $activity->action,
                'created_at' => $activity->created_at->diffForHumans(),
                'href' => $this->activityUrl($activity, $user->id),
            ])->values(),
            'empty' => $processes->isEmpty(),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function search(Request $request): View
    {
        $term = trim((string) $request->query('q', ''));
        $userId = $request->user()->id;
        $processes = ProcessRecord::query()->where('user_id', $userId)
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', "%{$term}%")->orWhere('department', 'like', "%{$term}%")->orWhere('purpose', 'like', "%{$term}%")))
            ->orderBy('name')->limit(50)->get(['id', 'name', 'department', 'status']);
        $observations = ProcessObservation::query()->whereHas('processRecord', fn ($query) => $query->where('user_id', $userId))
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query->where('title', 'like', "%{$term}%")->orWhere('detail', 'like', "%{$term}%")))
            ->with('processRecord:id,name')->latest('observed_on')->limit(50)->get();
        $stages = WorkflowStage::query()->whereHas('processRecord', fn ($query) => $query->where('user_id', $userId))
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', "%{$term}%")->orWhere('task_details', 'like', "%{$term}%")->orWhere('handoff_note', 'like', "%{$term}%")))
            ->with('processRecord:id,name')->orderBy('position')->limit(50)->get();
        $actions = ImprovementAction::query()->whereHas('processRecord', fn ($query) => $query->where('user_id', $userId))
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query->where('title', 'like', "%{$term}%")->orWhere('description', 'like', "%{$term}%")))
            ->with('processRecord:id,name')->latest()->limit(50)->get();

        return $this->appPage('search', 'Search workspace', 'Search your process records and follow-up work.', [
            'term' => $term,
            'processes' => $processes,
            'observations' => $observations,
            'stages' => $stages,
            'actions' => $actions,
        ]);
    }

    public function activity(Request $request): View
    {
        $filters = $request->validate([
            'type' => ['nullable', 'string', 'in:process,stage,observation,improvement'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $subjectTypes = [
            'process' => class_basename(ProcessRecord::class),
            'stage' => class_basename(WorkflowStage::class),
            'observation' => class_basename(ProcessObservation::class),
            'improvement' => class_basename(ImprovementAction::class),
        ];
        $activities = ActivityEntry::query()->where('user_id', $request->user()->id)
            ->when(isset($filters['type']), fn ($query) => $query->where('subject_type', $subjectTypes[$filters['type']]))
            ->when(isset($filters['from']), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->latest()->paginate(25)->withQueryString();
        $activities->getCollection()->each(fn (ActivityEntry $activity) => $activity->setAttribute('href', $this->activityUrl($activity, $request->user()->id)));

        return $this->appPage('activity', 'Activity history', 'Review changes made in your workspace.', ['activities' => $activities, 'filters' => $filters]);
    }

    public function exportActivity(Request $request): StreamedResponse
    {
        $filters = $request->validate([
            'type' => ['nullable', 'string', 'in:process,stage,observation,improvement'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $subjectTypes = [
            'process' => class_basename(ProcessRecord::class),
            'stage' => class_basename(WorkflowStage::class),
            'observation' => class_basename(ProcessObservation::class),
            'improvement' => class_basename(ImprovementAction::class),
        ];
        $activities = ActivityEntry::query()->where('user_id', $request->user()->id)
            ->when(isset($filters['type']), fn ($query) => $query->where('subject_type', $subjectTypes[$filters['type']]))
            ->when(isset($filters['from']), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->oldest();

        return response()->streamDownload(function () use ($activities): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Date', 'Record type', 'Action', 'Summary'], ',', '"', '');
            foreach ($activities->cursor() as $activity) {
                $values = [$activity->created_at?->toISOString(), $activity->subject_type ? class_basename($activity->subject_type) : 'Other', $activity->action, $activity->summary];
                $values = array_map(static fn (?string $value): ?string => $value !== null && preg_match('/^[=+@\-\t\r]/', $value) === 1 ? "'".$value : $value, $values);
                fputcsv($output, $values, ',', '"', '');
            }
            fclose($output);
        }, 'jorvellan-activity.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function activityUrl(ActivityEntry $activity, int $userId): ?string
    {
        return match ($activity->subject_type) {
            class_basename(ProcessRecord::class) => ProcessRecord::query()->where('user_id', $userId)->whereKey($activity->subject_id)->value('id')
                ? route('processes.show', $activity->subject_id) : null,
            class_basename(WorkflowStage::class) => WorkflowStage::query()->whereKey($activity->subject_id)->whereHas('processRecord', fn ($query) => $query->where('user_id', $userId))->value('process_record_id')
                ? route('processes.show', WorkflowStage::query()->whereKey($activity->subject_id)->value('process_record_id')) : null,
            class_basename(ProcessObservation::class) => ProcessObservation::query()->whereKey($activity->subject_id)->whereHas('processRecord', fn ($query) => $query->where('user_id', $userId))->value('id')
                ? route('observations.show', $activity->subject_id) : null,
            class_basename(ImprovementAction::class) => ImprovementAction::query()->whereKey($activity->subject_id)->whereHas('processRecord', fn ($query) => $query->where('user_id', $userId))->value('id')
                ? route('improvements.show', $activity->subject_id) : null,
            default => null,
        };
    }
}
