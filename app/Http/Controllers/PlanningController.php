<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Board;
use App\Models\Cabinet;
use App\Models\CabinetSubtask;
use App\Models\CabinetTemplate;
use App\Models\Department;
use App\Models\JobType;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Services\CommentAttachmentUploader;
use App\Services\DeliveryFlow;
use App\Services\DepartmentDashboard;
use App\Services\PlanningBoard;
use App\Services\PlanningSync;
use App\Services\WorkScope;
use App\Support\EventStatuses;
use App\Support\ProjectCopies;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /planning/board: the Planning page (Blade partials + the Alpine component in resources/js/planning/).
 *
 *  - board: the page, the user's board (PlanningBoard) passed to the component
 *  - data:  the board again as JSON - the page polls it (with an ETag, so "nothing changed" costs a 304)
 *  - sync:  the page's edits, as a list of operations; each one is applied through PMO's own services and rules
 *           (PlanningSync). The answer carries only the projects that were edited, not the whole board.
 *
 * The old single-file SPA (/planning/classic) was removed in 2026-11; its address redirects here.
 *
 * All three answer with a Server-Timing header (php total, board build, query count) so a slow host can be diagnosed
 * from the browser's Network tab instead of guessed at.
 */
class PlanningController extends Controller
{
    /**
     * One cabinet's record and every one of its sub tasks the user may see (the expanded cabinet row on the page): dates,
     * department, workflow state, the person doing it, remark. PMO roles also get the sub tasks nobody was given yet.
     */
    public function cabinet(Request $request, Cabinet $cabinet)
    {
        $user = $request->user();
        abort_unless(WorkScope::canSeeProject($cabinet->project, $user), 403, 'คุณไม่มีสิทธิ์ดูตู้นี้');

        $subtasks = CabinetSubtask::query()
            ->whereHas('cabinetTask', fn ($q) => $q->where('cabinet_id', $cabinet->id))
            ->when(! $user->canSeeAllWork(), fn ($q) => $q->whereIn('department_id', $user->departmentIds()))
            ->when(! $user->canDispatchWork(), fn ($q) => $q->whereNotNull('department_id'))
            ->with('cabinetTask:id,name,sequence', 'owner:id,name')->withCount(['checklists', 'checklists as checklists_done' => fn ($q) => $q->where('is_completed', true)])
            ->get()->sortBy(fn ($s) => sprintf('%05d-%05d-%07d', $s->cabinetTask->sequence ?? 0, $s->sequence ?? 0, $s->id))->values();

        return response()->json([
            'cabinet' => [
                'id' => 'c'.$cabinet->id, 'startDate' => $cabinet->start_date?->format('Y-m-d'), 'dueDate' => $cabinet->due_date?->format('Y-m-d'),
                'expectedDate' => $cabinet->expected_completion_date?->format('Y-m-d'), 'quantity' => $cabinet->quantity,
                'type' => (string) $cabinet->cabinet_type, 'size' => (string) $cabinet->size, 'description' => (string) $cabinet->description, 'remark' => (string) $cabinet->remark,
                'url' => route('cabinets.show', $cabinet),
            ],
            'subtasks' => $subtasks->map(fn ($s) => [
                'id' => 's'.$s->id, 'task' => $s->cabinetTask->name, 'name' => $s->name,
                'deptId' => $s->department_id ? PlanningBoard::deptKey($s->department_id) : '', 'state' => $s->assignment_status,
                'startDate' => $s->start_date?->format('Y-m-d'), 'dueDate' => $s->due_date?->format('Y-m-d'),
                'ownerId' => $s->owner_id, 'remark' => (string) $s->remark,
                'checklists' => $s->checklists_count, 'checklistsDone' => $s->checklists_done,
                'editable' => $user->canDispatchWork(),   // dates / person / remark: Admin / PM
            ])->all(),
        ]);
    }

    /**
     * Printable work order ("ใบสั่งงาน"): one department's unfinished work due on one day (and anything of theirs already late),
     * by project and cabinet, with its checklist as boxes to tick on paper. Same visibility rule as the page.
     */
    public function workOrder(Request $request)
    {
        $user = $request->user();
        $data = $request->validate(['dept' => ['required', 'string'], 'date' => ['required', 'date_format:Y-m-d']]);
        abort_unless(preg_match('/^d_(\d+)$/', $data['dept'], $m), 422);
        $department = Department::findOrFail((int) $m[1]);
        $scope = DepartmentDashboard::scopeFor($user);
        abort_unless($scope === null || in_array($department->id, $scope, true), 403, 'คุณไม่มีสิทธิ์ดูงานของแผนกนี้');

        $rows = CabinetSubtask::query()
            ->where('department_id', $department->id)
            ->whereIn('assignment_status', [CabinetSubtask::ASSIGNMENT_ASSIGNED, CabinetSubtask::ASSIGNMENT_ACCEPTED, CabinetSubtask::ASSIGNMENT_IN_PROGRESS])
            ->whereDate('due_date', '<=', $data['date'])
            ->with('cabinetTask.cabinet.project', 'checklists')
            ->orderBy('due_date')->get()
            ->groupBy(fn ($s) => $s->cabinetTask->cabinet->project_id);

        return view('planning.work-order', ['department' => $department, 'date' => Carbon::parse($data['date']), 'groups' => $rows, 'user' => $user]);
    }

    /** The extra board asked for in ?board=, or null for the main one (an unknown id is the main board too). */
    private function boardOf(Request $request): ?Board
    {
        return ($id = $request->integer('board')) ? Board::find($id) : null;
    }

    /** The native (Blade + Alpine) Planning page: no embedded SPA, the board is handed to one Alpine component. */
    public function board(Request $request, PlanningBoard $board)
    {
        $user = $request->user();
        $current = $this->boardOf($request);
        // the version is taken BEFORE building (as data() does): the page's first poll then gets a 304 unless something changed meanwhile
        $etag = '"'.$board->stamp($user, $current?->id).'"';
        [$root, $timing] = $this->measure(fn () => $board->build($user, null, $current?->id, items: false));
        $board->sendOnlyChanges($root, $user, $current?->id, $etag, null);   // remembered: the first poll then sends only what changed
        $profile = $board->profile($user);

        $response = response()->view('planning.board', ['noDepartment' => ! $user->canSeeAllWork() && ! $user->department_id, 'config' => [
            'boardId' => PlanningBoard::BOARD_ID,
            'root' => $root,
            'etag' => $etag,                                 // the version of 'root' (planning.data answers 304 while it holds)
            'today' => today()->format('Y-m-d'),
            'canEdit' => $user->canDispatchWork(),          // project data and dates: Admin / Project Manager only (departments do their work: accept, checklists, fields, comments)
            'isPmo' => $user->canDispatchWork(),            // admin / PM only: delete, alert a department, dispatch; the server enforces it
            'canFatResult' => $user->canRecordFat() && ! $user->canDispatchWork(),   // ผล FAT on its own (QC, edit.fat_result); Admin / PM use the FAT window
            'myDept' => $profile['dept_id'],                // '' for PMO roles (they see every department), and for one looking after several
            'myDepts' => array_map(fn ($id) => PlanningBoard::deptKey($id), $user->departmentIds()),   // the departments whose work is mine
            'readOnly' => $user->isViewOnly(),
            // the delivery department (Access 'edit.delivery', not Admin / PM): a round opens งานจัดส่ง's steps for that project in a window
            'shipUrl' => DeliveryFlow::canDeliver($user) && ! $user->canDispatchWork() && ! $user->isViewOnly() ? route('deliveries.index', ['embed' => 1]) : null,              // "ดูได้อย่างเดียว" (edit.work off): nothing to tick, type or press; EnsureCanWork refuses it anyway
            'userName' => $user->name,
            'userId' => $user->id,                          // keys the browser-local "★" list
            'boardNo' => $current?->id,                    // null = the main board
            'boards' => collect([['id' => 'main', 'name' => 'PMO', 'url' => route('planning.board')]])
                ->concat(Board::orderBy('sort')->orderBy('id')->get()->map(fn ($b) => ['id' => 'b'.$b->id, 'name' => $b->name, 'url' => route('planning.board', ['board' => $b->id])]))->all(),
            'mine' => $board->mineProjectIds($user),         // project ids for the "ของฉัน" button
            'me' => ['id' => $user->id, 'name' => $user->name, 'avatar' => $user->avatar_url, 'deptId' => $user->department_id ? PlanningBoard::deptKey($user->department_id) : ''],
            'canTrash' => $user->canManageTrash(),
            'eventStatuses' => EventStatuses::forPage(),   // Settings > สถานะงาน: the FAT / delivery states' names and colours
            // Settings > สิทธิ์การใช้งาน: what the page offers (the server leaves the data out and refuses the change anyway)
            'perms' => ['finance' => $user->allows('data.finance'), 'contact' => $user->allows('data.contact'),
                'comments' => $user->allows('data.comments'), 'export' => $user->allows('page.export'), 'projects' => $user->allows('page.projects')],
            // in-page trash and the PM list of the "new project" window (PMO roles only)
            'trash' => $user->canManageTrash() ? Project::onlyTrashed()->latest('deleted_at')->limit(100)->get(['id', 'project_no', 'project_name', 'deleted_at'])
                ->map(fn ($p) => ['id' => 'p'.$p->id, 'so' => $p->project_no, 'title' => $p->project_name, 'at' => $p->deleted_at->getTimestampMs()])->all() : [],
            // the templates a new cabinet can start from, with their sub tasks (to hand to departments in the same window)
            'templates' => $user->canDispatchWork() ? CabinetTemplate::where('is_active', true)->with(['taskTemplates.subtaskTemplates' => fn ($q) => $q->withCount('checklistTemplates')])->orderByDesc('is_default')->orderBy('name')->get()
                ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'default' => (bool) $t->is_default,
                    'subtasks' => $t->taskTemplates->sortBy('sequence')->flatMap(fn ($task) => $task->subtaskTemplates->sortBy('sequence')->map(fn ($s) => [
                        'id' => $s->id, 'name' => $s->name, 'task' => $task->name, 'deptId' => $s->department_id ? PlanningBoard::deptKey($s->department_id) : '',
                        'checklists' => $s->checklist_templates_count,
                    ]))->values()->all()])->all() : [],
            'jobTypes' => JobType::where('is_active', true)->orderBy('name')->get(['id', 'name'])->all(),
            'teams' => Team::orderBy('name')->get(['id', 'name'])->all(),   // ทีม of a project (ข้อมูลโครงการ / สร้างโครงการ)
            'pmoStatuses' => Project::$statuses,
            // who can be the person doing a sub task (people of its department, or PMO roles)
            'staff' => User::where('is_active', true)->with('extraDepartments:id')->orderBy('name')->get(['id', 'name', 'department_id', 'role'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'deptId' => $u->department_id ? PlanningBoard::deptKey($u->department_id) : '',
                    'deptIds' => $u->extraDepartments->map(fn ($d) => PlanningBoard::deptKey($d->id))->all(), 'pmo' => $u->canDispatchWork()])->all(),
            'urlsCabinet' => route('planning.cabinet', ['cabinet' => '__ID__']),
            'urlsCabinetPage' => route('cabinets.show', ['cabinet' => '__ID__']),
            'urlsFollow' => route('projects.follow', ['project' => '__ID__']),   // "ติดตามโครงการ"   // the cabinet's own page (the full checklist editor)
            'managers' => $user->canDispatchWork() ? User::whereIn('role', [User::ROLE_ADMIN, User::ROLE_PROJECT_MANAGER])->where('is_active', true)->orderBy('name')->get(['id', 'name'])->all() : [],
            'people' => $this->mentionablePeople($user),     // for the @ picker (the server re-checks every tag)
            'open' => $request->integer('project') ?: null,  // a notification's link: open this project's window on load
            // ... and that department's window (?stage=d_5), and with ?accept=1 (the push notice's "รับงาน") ask to accept its work
            'openStage' => preg_match('/^d_\d+$/', (string) $request->query('stage')) ? (string) $request->query('stage') : null,
            'autoAccept' => $request->boolean('accept'),
            'urls' => [
                'sync' => route('planning.sync', array_filter(['board' => $current?->id])),
                'comment' => route('planning.comment', array_filter(['board' => $current?->id])),
                'data' => route('planning.data', array_filter(['board' => $current?->id])),
                'project' => route('planning.project', ['project' => '__ID__']),   // one project with its checklist items
                'assign' => route('assignments.index'),
                'newProject' => route('projects.create', array_filter(['board' => $current?->id])),
                'home' => route('planning.board'),
                'export' => route('my-department.export'),
                'workOrder' => route('planning.work-order'),
                'settings' => route('settings.index'),
                'dayNotes' => route('planning.day-notes.index'),
            ],
            // หมายเหตุรายวัน: the departments whose notes this user keeps (none: no notes at all)
            'noteDepts' => Department::whereIn('id', $user->departmentIds())->orderBy('name')->get(['id', 'name'])->map(fn ($d) => ['id' => $d->id, 'name' => $d->name])->all(),
        ]]);

        return $this->timed($response, $timing);
    }

    /**
     * The people the @ picker offers: PMO roles may tag anyone active; everyone else only their own department and the
     * PMO roles (PlanningSync::mentionTargets enforces the same rule - and project access - when the comment is sent).
     */
    private function mentionablePeople($user): array
    {
        return User::query()->where('is_active', true)->where('id', '!=', $user->id)
            ->when(! $user->canViewOtherDepartments() && ! AppSetting::get('cross_mention'), fn ($q) => $q->where(fn ($w) => $w
                ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_PROJECT_MANAGER])
                ->when($user->departmentIds(), fn ($d) => $d->orWhere(fn ($o) => $o->ofDepartment($user->departmentIds())))))
            ->with('department:id,name')->orderBy('name')->limit(300)->get(['id', 'name', 'role', 'department_id'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'dept' => $u->department?->name])->all();
    }

    public function data(Request $request, PlanningBoard $board)
    {
        $boardId = $this->boardOf($request)?->id;
        // the stamp is taken BEFORE building: a change made while building shows up as a new stamp on the next poll
        [$etag, $timing] = $this->measure(fn () => '"'.$board->stamp($request->user(), $boardId).'"');

        // unchanged since the page's last copy: no body and - the point - nothing built (the page sends the ETag it holds)
        $had = trim((string) $request->header('If-None-Match')) ?: null;
        if ($had === $etag) {
            return $this->timed(response('', 304)->header('ETag', $etag), $timing);
        }

        [$root, $timing] = $this->measure(fn () => $board->build($request->user(), null, $boardId, items: false));
        $board->sendOnlyChanges($root, $request->user(), $boardId, $etag, $had);   // changed: only the projects that did
        $json = json_encode(['root' => $root], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return $this->timed(response($json)->header('Content-Type', 'application/json')->header('ETag', $etag), $timing);
    }

    /**
     * One project with its checklist items (the board itself carries only their counts): fetched when its window or a
     * cabinet's checklist opens, and again while open when the board changed. Same visibility as the board (tasks()).
     */
    public function project(Request $request, Project $project, PlanningBoard $board)
    {
        $user = $request->user();
        // kept until the project changes (ProjectCopies): it is asked again whenever the board changed while its window is open
        [$tasks, $timing] = $this->measure(fn () => array_values(app(ProjectCopies::class)->remember('planning-full:'.$user->id, [$project->id], today()->toDateString(),
            fn (array $ids) => collect($board->tasks($user, $ids))->keyBy(fn ($t) => (int) substr($t['id'], 1))->all())));
        abort_if($tasks === [], 404);

        return $this->timed(response()->json(['partial' => true, 'tasks' => $tasks]), $timing);
    }

    public function sync(Request $request, PlanningSync $sync, PlanningBoard $board)
    {
        $data = $request->validate(['ops' => ['required', 'array', 'max:200']]);
        $user = $request->user();

        $results = $sync->apply($user, $data['ops']);

        return $this->answer($user, $board, $results, $this->touchedProjectIds($data['ops']), $sync->created());
    }

    /** A comment with photos / files: same rules as a plain comment (PlanningSync), the files hang on the note it wrote. */
    public function comment(Request $request, PlanningSync $sync, PlanningBoard $board, CommentAttachmentUploader $uploader)
    {
        $data = $request->validate([
            'taskId' => ['required', 'string'],
            'text' => ['nullable', 'string', 'max:2000'],
            'alertDept' => ['nullable', 'string'],
            'mentions' => ['nullable', 'array'],
            'replyTo' => ['nullable', 'string'],
            'files' => ['required', 'array', 'min:1', 'max:5'],
            'files.*' => ['file', 'max:20480', 'mimes:'.CommentAttachmentUploader::ALLOWED_MIMES],
        ]);
        $user = $request->user();

        $op = ['type' => 'comment', 'taskId' => $data['taskId'], 'text' => trim((string) ($data['text'] ?? '')) ?: '(แนบไฟล์)',
            'alertDept' => $data['alertDept'] ?? null, 'mentions' => $data['mentions'] ?? [], 'replyTo' => $data['replyTo'] ?? null];
        $results = $sync->apply($user, [$op]);

        if ($results[0]['ok'] && ($note = $sync->lastNote())) {
            foreach ($request->file('files') as $file) {
                $uploader->store($note, $file, $user->id);
            }
        }

        return $this->answer($user, $board, $results, $this->touchedProjectIds([$op]));
    }

    /**
     * Only the projects that were edited come back (a refused edit is part of that: the page needs the true copy to bounce back
     * to). `removed` = asked for but not there any more (deleted, or not visible to this user). If any operation does not say
     * which project it is about, answer with the whole board to stay correct.
     */
    private function answer($user, PlanningBoard $board, array $results, ?array $touched, ?int $created = null)
    {
        [$payload, $timing] = $this->measure(function () use ($board, $user, $touched) {
            if ($touched === null) {
                return ['root' => $board->build($user, null, $this->boardOf(request())?->id, items: false)];
            }
            $tasks = $board->tasks($user, $touched);
            $present = array_column($tasks, 'id');

            return [
                'partial' => true,
                'tasks' => $tasks,
                'removed' => array_values(array_diff(array_map(fn ($id) => 'p'.$id, $touched), $present)),
            ];
        });

        return $this->timed(response()->json(['results' => $results] + ($created ? ['created' => 'p'.$created] : []) + $payload), $timing);
    }

    /** @return list<int>|null project ids the operations are about; null when any operation cannot be tied to one */
    private function touchedProjectIds(array $ops): ?array
    {
        $ids = [];
        foreach ($ops as $op) {
            if (! is_array($op)) {
                continue;   // garbage: refused by PlanningSync, touches nothing
            }
            if (! isset($op['taskId']) || ! is_string($op['taskId']) || ! preg_match('/^p(\d+)$/', $op['taskId'], $m)) {
                return null;
            }
            $ids[(int) $m[1]] = true;
        }

        return array_keys($ids);
    }

    /** @return array{0: mixed, 1: array{build: float, queries: int}} */
    private function measure(callable $work): array
    {
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $t = microtime(true);
        $result = $work();
        $ms = (microtime(true) - $t) * 1000;

        return [$result, ['build' => $ms, 'queries' => $queries]];
    }

    private function timed($response, array $timing)
    {
        $start = defined('LARAVEL_START') ? LARAVEL_START : ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
        $response->headers->set('Server-Timing', sprintf('app;dur=%.0f, build;dur=%.0f, db;desc="%d queries"', (microtime(true) - $start) * 1000, $timing['build'], $timing['queries']));

        return $response;
    }
}
