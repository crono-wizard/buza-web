<?php

namespace App\Services\Branches;

use App\Enums\AppMode;
use App\Models\Branch;
use Closure;
use Illuminate\Contracts\Session\Session;

/**
 * Active branch and mode of the current request (docs/arquitectura.md §5).
 *
 * The branch id lives in the session (active_branch_id); ResolveBranchContext
 * hydrates and revalidates it on every request. The mode follows from it: with
 * a branch it is Venta, without one Administración (only admins can be there).
 * Without a branch BranchScope returns no rows (fails closed).
 */
class BranchContext
{
    private const SESSION_KEY = 'active_branch_id';

    private ?Branch $branch = null;

    public function branch(): ?Branch
    {
        return $this->branch;
    }

    public function branchId(): ?int
    {
        return $this->branch?->id;
    }

    public function mode(): AppMode
    {
        return $this->branch === null ? AppMode::Admin : AppMode::Sale;
    }

    /** The branch id stored in the session, not validated yet. */
    public function storedBranchId(): ?int
    {
        $id = $this->session()?->get(self::SESSION_KEY);

        return is_numeric($id) ? (int) $id : null;
    }

    /** Sets this request's branch from an already validated session value. */
    public function hydrate(?Branch $branch): void
    {
        $this->branch = $branch;
    }

    /** Chooses the branch: Venta mode, kept in the session. */
    public function set(Branch $branch): void
    {
        $this->branch = $branch;
        $this->session()?->put(self::SESSION_KEY, $branch->id);
    }

    /** No branch: Administración mode for admins. */
    public function clear(): void
    {
        $this->branch = null;
        $this->session()?->forget(self::SESSION_KEY);
    }

    /**
     * Runs an administration task as if the branch were active (manual sale
     * capture, legacy import), without touching the session.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runFor(Branch $branch, Closure $callback): mixed
    {
        $previous = $this->branch;
        $this->branch = $branch;

        try {
            return $callback();
        } finally {
            $this->branch = $previous;
        }
    }

    private function session(): ?Session
    {
        $request = request();

        return $request->hasSession() ? $request->session() : null;
    }
}
