<?php

namespace App\Http\Controllers\Gestion\Auth;

use App\Actions\Auth\SelectActiveBranch;
use App\Http\Controllers\Controller;
use App\Http\Requests\SelectBranchRequest;
use App\Models\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * /sucursal: staff with several branches choose one (AUT-04); an admin chooses
 * one to enter Venta mode (AUT-05).
 */
class BranchSelectionController extends Controller
{
    public function show(Request $request): View
    {
        return view('gestion.auth.select-branch', [
            'branches' => $request->user()->availableBranches()->get(),
        ]);
    }

    public function store(SelectBranchRequest $request, SelectActiveBranch $selectActiveBranch): RedirectResponse
    {
        $branch = Branch::findOrFail($request->integer('branch_id'));

        $selectActiveBranch->handle($request->user(), $branch);
        $request->session()->regenerate();

        return redirect()->route('gestion.home')->with('status', "Sucursal activa: {$branch->name}.");
    }
}
