<?php

namespace App\Http\Requests\Admin\Concerns;

/**
 * CAT-09: "Todas las sucursales" or "Solo estas" with at least one branch.
 * The form sends all_branches = 1 or 0; when absent, all branches.
 */
trait ValidatesAvailability
{
    /**
     * @return array<string, mixed>
     */
    protected function availabilityRules(): array
    {
        return [
            'all_branches' => ['boolean'],
            'branch_ids' => ['exclude_if:all_branches,true', 'required', 'array', 'min:1'],
            'branch_ids.*' => ['exclude_if:all_branches,true', 'integer', 'distinct', 'exists:branches,id'],
        ];
    }

    protected function prepareAvailability(): void
    {
        $this->merge(['all_branches' => $this->has('all_branches') ? $this->boolean('all_branches') : true]);
    }

    /**
     * @return array{all_branches: bool, branch_ids: list<int>}
     */
    public function availability(): array
    {
        $all = (bool) $this->validated('all_branches');

        return [
            'all_branches' => $all,
            'branch_ids' => $all ? [] : array_map('intval', $this->validated('branch_ids', [])),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function availabilityMessages(): array
    {
        return ['branch_ids.required' => 'Elige al menos una sucursal o marca "Todas las sucursales".'];
    }
}
