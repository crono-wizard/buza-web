<?php

namespace App\View\Components;

use App\Enums\AppMode;
use App\Models\Branch;
use App\Models\User;
use App\Services\Branches\BranchContext;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Top navigation of the management app: active branch and mode always visible,
 * menu by role and mode (docs/arquitectura.md §5, §6).
 */
class GestionNav extends Component
{
    public User $user;

    public ?Branch $branch;

    public AppMode $mode;

    public bool $canChangeBranch;

    public function __construct(BranchContext $context)
    {
        $this->user = auth()->user();
        $this->branch = $context->branch();
        $this->mode = $context->mode();
        // Staff with a single branch have nothing to choose.
        $this->canChangeBranch = ! $this->user->isAdmin() && $this->user->availableBranches()->count() > 1;
    }

    public function render(): View
    {
        return view('components.gestion-nav');
    }
}
