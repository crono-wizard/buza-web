<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Branches\CreateBranch;
use App\Actions\Branches\UpdateBranch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BranchRequest;
use App\Models\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Branch administration (SUC-01, SUC-02). No destroy: branches are deactivated.
 */
class BranchController extends Controller
{
    public function index(): View
    {
        return view('gestion.admin.branches.index', [
            'branches' => Branch::ordered()->withCount('users')->get(),
        ]);
    }

    public function create(): View
    {
        return view('gestion.admin.branches.create', ['branch' => new Branch(['ticket_paper_width' => 58, 'is_active' => true, 'show_on_website' => true])]);
    }

    public function store(BranchRequest $request, CreateBranch $createBranch): RedirectResponse
    {
        $branch = $createBranch->handle($request->validated());

        return redirect()->route('admin.branches.index')->with('status', "Se creó la sucursal {$branch->name}.");
    }

    public function edit(Branch $branch): View
    {
        return view('gestion.admin.branches.edit', ['branch' => $branch]);
    }

    public function update(BranchRequest $request, Branch $branch, UpdateBranch $updateBranch): RedirectResponse
    {
        $updateBranch->handle($branch, $request->validated());

        return redirect()->route('admin.branches.index')->with('status', "Se guardó la sucursal {$branch->name}.");
    }
}
