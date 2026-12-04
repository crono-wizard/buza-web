<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Enums\LoginEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LoginLogRequest;
use App\Models\Branch;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\View\View;

/**
 * BIT-03: access log (logins, failures, lockouts, logouts), tab of the
 * activity log. Newest first, 50 per page.
 */
class LoginLogController extends Controller
{
    public function index(LoginLogRequest $request): View
    {
        $logs = LoginLog::query()
            ->with(['user:id,name', 'branch:id,name'])
            ->whereBetween('created_at', [$request->from()->startOfDay(), $request->to()->endOfDay()])
            ->when($request->branchId(), fn ($query, $id) => $query->where('branch_id', $id))
            ->when($request->userId(), fn ($query, $id) => $query->where('user_id', $id))
            ->when($request->event(), fn ($query, $event) => $query->where('event', $event->value))
            ->latest('created_at')->latest('id')
            ->paginate(50)->withQueryString();

        return view('gestion.admin.activity.logins', [
            'logs' => $logs,
            'from' => $request->from(),
            'to' => $request->to(),
            'branchId' => $request->branchId(),
            'userId' => $request->userId(),
            'event' => $request->event(),
            'branches' => Branch::ordered()->get(['id', 'name']),
            'users' => User::orderBy('name')->get(['id', 'name', 'username']),
            'events' => LoginEvent::cases(),
        ]);
    }
}
