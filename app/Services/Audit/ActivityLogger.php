<?php

namespace App\Services\Audit;

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * BIT-01, BIT-02: the only writer of activity_logs, called from the Actions.
 * Who: the given user or the authenticated one (none from the console).
 * Branch: the given one, the subject's branch_id, or the subject itself when
 * it is a branch. IP: request()->ip(), like login_logs. Sensitive fields
 * (passwords, tokens, two-factor secrets) never reach the log.
 */
class ActivityLogger
{
    private const SENSITIVE = '/password|remember_token|two_factor|token|secret|recovery/i';

    /**
     * @param  array<string, mixed>  $properties
     */
    public function log(ActivityAction $action, ?Model $subject = null, array $properties = [], ?User $user = null, ?int $branchId = null): ActivityLog
    {
        $user ??= Auth::user();

        return ActivityLog::create([
            'user_id' => $user?->getKey(),
            'branch_id' => $branchId ?? $this->branchOf($subject),
            'action' => $action->value,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'properties' => $properties === [] ? null : $this->clean($properties),
            'ip' => request()->ip(),
        ]);
    }

    /**
     * Before/after of the given attributes, only those that changed.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{before?: array<string, mixed>, after?: array<string, mixed>}
     */
    public function diff(array $before, array $after): array
    {
        $changed = array_keys(array_filter(
            $after,
            fn (mixed $value, string $key) => $this->normalize($before[$key] ?? null) !== $this->normalize($value),
            ARRAY_FILTER_USE_BOTH,
        ));

        if ($changed === []) {
            return [];
        }

        return [
            'before' => array_intersect_key($before, array_flip($changed)),
            'after' => array_intersect_key($after, array_flip($changed)),
        ];
    }

    /**
     * The given attributes of a model, readable for the log (enums as values,
     * dates as text). Hidden and sensitive attributes are dropped.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public function snapshot(Model $model, array $keys): array
    {
        $values = [];

        foreach (array_diff($keys, $model->getHidden()) as $key) {
            $values[$key] = $this->normalize($model->getAttribute($key));
        }

        return $values;
    }

    private function branchOf(?Model $subject): ?int
    {
        if ($subject instanceof Branch) {
            return $subject->getKey();
        }

        $branchId = $subject?->getAttribute('branch_id');

        return $branchId === null ? null : (int) $branchId;
    }

    /**
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    private function clean(array $values): array
    {
        $clean = [];

        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE, $key)) {
                continue;
            }
            $clean[$key] = is_array($value) ? $this->clean($value) : $this->normalize($value);
        }

        return $clean;
    }

    private function normalize(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            is_object($value) && method_exists($value, '__toString') => (string) $value,
            default => $value,
        };
    }
}
