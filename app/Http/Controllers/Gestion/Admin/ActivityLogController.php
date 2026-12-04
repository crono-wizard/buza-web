<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Enums\ActivityAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ActivityLogRequest;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\User;
use Illuminate\View\View;

/**
 * BIT-03: activity log for the admin, newest first, 50 per page.
 */
class ActivityLogController extends Controller
{
    public function index(ActivityLogRequest $request): View
    {
        $logs = ActivityLog::query()
            ->with(['user:id,name,username', 'branch:id,name', 'subject'])
            ->whereBetween('created_at', [$request->from()->startOfDay(), $request->to()->endOfDay()])
            ->when($request->branchId(), fn ($query, $id) => $query->where('branch_id', $id))
            ->when($request->userId(), fn ($query, $id) => $query->where('user_id', $id))
            ->when($request->entity(), fn ($query, $entity) => $query->where('action', 'like', "{$entity}.%"))
            ->when($request->action(), fn ($query, $action) => $query->where('action', $action->value))
            ->latest('created_at')->latest('id')
            ->paginate(50)->withQueryString();

        return view('gestion.admin.activity.index', [
            'logs' => $logs,
            'from' => $request->from(),
            'to' => $request->to(),
            'branchId' => $request->branchId(),
            'userId' => $request->userId(),
            'entity' => $request->entity(),
            'action' => $request->action(),
            'branches' => Branch::ordered()->get(['id', 'name']),
            'users' => User::orderBy('name')->get(['id', 'name', 'username']),
            'entities' => ActivityAction::ENTITIES,
            'actions' => ActivityAction::cases(),
        ]);
    }
}
