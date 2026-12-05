<?php

namespace App\Services\Legacy;

use App\Enums\ActivityAction;
use App\Enums\CategoryKind;
use App\Enums\Role;
use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Services\Branches\BranchContext;
use App\Services\Pricing\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * buza:import-legacy-sales (MIG, P-02, P-45): the legacy sales history into
 * PAD as is_legacy sales with no cash session. All or nothing: any error, a
 * folio collision or a reconciliation that does not add up rolls everything
 * back. Idempotent and incremental by id_ext.
 */
class LegacySalesImporter
{
    public const BRANCH_CODE = 'PAD';

    public function __construct(
        private LegacySalesReader $reader,
        private LegacySalePlanner $planner,
        private ActivityLogger $activity,
    ) {}

    public function run(LegacyDatabase $legacy, bool $dryRun): LegacySalesReport
    {
        $report = new LegacySalesReport;
        $report->sourceSha256 = $legacy->sha256();

        $branch = Branch::where('code', self::BRANCH_CODE)->first();

        if ($branch === null) {
            $report->abortReason = 'No existe la sucursal '.self::BRANCH_CODE.'.';

            return $report;
        }

        ['rows' => $rows, 'errors' => $errors] = $this->reader->read($legacy);
        $report->sourceRows = count($rows) + count($errors);
        $report->errors = $errors;
        $sales = $this->planner->plan($legacy, $rows, $branch->id, $report);
        $report->lastFolioBefore = $branch->last_folio_number;

        if ($dryRun) {
            $report->usersCreated = $this->missingUsers($sales);
        }

        if ($report->errors !== []) {
            $report->abortReason = 'Hay filas que no se pueden importar tal como se registraron (ver errores).';

            return $report;
        }

        if ($report->blockingUnmapped > 0) {
            $report->abortReason = "{$report->blockingUnmapped} líneas tienen producto, tamaño o modalidad sin mapear: importa primero el catálogo de esta misma copia (buza:import-legacy-catalog).";

            return $report;
        }

        if ($collision = $this->folioCollision($branch, $report)) {
            $report->abortReason = $collision;

            return $report;
        }

        $report->lastFolioAfter = max($branch->last_folio_number, $report->maxKeptFolio ?? 0);

        if ($dryRun) {
            return $report;
        }

        try {
            // Sales are created in PAD as if it were the active branch (BelongsToBranch).
            app(BranchContext::class)->runFor($branch, fn () => DB::transaction(function () use ($branch, $sales, $report) {
                // Same lock as FolioGenerator: no POS sale can take a number meanwhile.
                $locked = Branch::whereKey($branch->id)->lockForUpdate()->firstOrFail();

                if ($collision = $this->folioCollision($locked, $report)) {
                    throw new RuntimeException($collision);
                }

                $users = $this->users($sales, $locked, $report);
                $saleIds = [];

                foreach ($sales as $sale) {
                    $saleIds[] = $this->insert($sale, $locked, $users[$sale['vendor']]);
                }

                $report->lastFolioAfter = max($locked->last_folio_number, $report->maxKeptFolio ?? 0);
                Branch::whereKey($locked->id)->update(['last_folio_number' => $report->lastFolioAfter]);

                $this->reconcile($saleIds, $report);
                $report->written = true;

                $this->activity->log(ActivityAction::LegacySalesImported, null, $report->summary(), branchId: $locked->id);
            }));
        } catch (RuntimeException $exception) {
            $report->abortReason = $exception->getMessage();
            $report->written = false;
            $report->usersCreated = [];
        }

        return $report;
    }

    /**
     * Fail closed (P-45): a regular sale of PAD (not legacy) with a number up to
     * the highest legacy number to keep means the series already overlaps.
     */
    private function folioCollision(Branch $branch, LegacySalesReport $report): ?string
    {
        if ($report->maxKeptFolio === null) {
            return null;
        }

        $clash = Sale::acrossBranches()->where('branch_id', $branch->id)->notLegacy()->where('is_manual', false)
            ->where('folio_number', '<=', $report->maxKeptFolio)
            ->orderBy('folio_number')->limit(5)->pluck('folio');

        return $clash->isEmpty() ? null : self::BRANCH_CODE." ya tiene ventas que no son del sistema anterior con folio ≤ {$report->maxKeptFolio} ("
            .$clash->implode(', ').'): sus números chocarían con los conservados. No se importó nada.';
    }

    /**
     * @param  list<array<string, mixed>>  $sales
     * @return list<string> usernames that would be created
     */
    private function missingUsers(array $sales): array
    {
        $usernames = array_values(array_unique(array_map(fn (array $sale) => self::username($sale['vendor']), $sales)));

        return array_values(array_diff($usernames, User::whereIn('username', $usernames)->pluck('username')->all()));
    }

    /**
     * MIG-05: one inactive staff per vendor (legacy.zaid), assigned to PAD, with
     * an unusable password. Reused when it already exists.
     *
     * @param  list<array<string, mixed>>  $sales
     * @return array<string, int> user id by vendor
     */
    private function users(array $sales, Branch $branch, LegacySalesReport $report): array
    {
        $ids = [];

        foreach (array_unique(array_column($sales, 'vendor')) as $vendor) {
            $username = self::username($vendor);
            $user = User::where('username', $username)->first();

            if ($user === null) {
                $user = new User([
                    'name' => ($vendor === '' ? 'Desconocido' : Str::ucfirst($vendor)).' (sistema anterior)',
                    'username' => $username,
                    'password' => Hash::make(Str::random(64)),
                ]);
                $user->forceFill(['role' => Role::Staff, 'is_active' => false, 'must_change_password' => true])->save();
                $user->branches()->sync([$branch->id]);
                $report->usersCreated[] = $username;
            }

            $ids[$vendor] = $user->id;
        }

        return $ids;
    }

    public static function username(string $vendor): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9._-]+/', '-', LegacyName::normalize($vendor)), '-.');

        return mb_substr(User::LEGACY_USERNAME_PREFIX.($slug === '' ? 'desconocido' : $slug), 0, 50);
    }

    /**
     * @param  array<string, mixed>  $sale
     */
    private function insert(array $sale, Branch $branch, int $userId): int
    {
        $lines = $sale['lines'];
        unset($sale['lines'], $sale['vendor']);

        $model = Sale::create([
            ...$sale,
            'branch_id' => $branch->id,
            'cash_session_id' => null,
            'user_id' => $userId,
            'is_legacy' => true,
            'status' => SaleStatus::Completed,
        ]);

        foreach ($lines as $line) {
            $toppings = $line['toppings'];
            unset($line['toppings']);

            $item = SaleItem::create([...$line, 'sale_id' => $model->id, 'branch_id' => $branch->id, 'kind' => CategoryKind::IceCream]);

            if ($toppings !== []) {
                $item->toppings()->insert(array_map(fn (array $topping) => [...$topping, 'sale_item_id' => $item->id], $toppings));
            }
        }

        return $model->id;
    }

    /**
     * MIG-09: what was written must add up to the source, per month and per
     * payment method; otherwise everything is rolled back.
     *
     * @param  list<int>  $saleIds
     */
    private function reconcile(array $saleIds, LegacySalesReport $report): void
    {
        $stored = [];

        foreach (array_chunk($saleIds, 1000) as $chunk) {
            Sale::acrossBranches()->whereIn('id', $chunk)
                ->selectRaw("DATE_FORMAT(business_date, '%Y-%m') AS month, COUNT(*) AS sales, SUM(total) AS net, SUM(cash_amount) AS cash, SUM(card_amount) AS card")
                ->groupBy('month')->get()
                ->each(function ($row) use (&$stored) {
                    $stored[$row->month] ??= ['sales' => 0, 'net' => Money::zero(), 'cash' => Money::zero(), 'card' => Money::zero()];
                    $stored[$row->month]['sales'] += (int) $row->sales;

                    foreach (['net', 'cash', 'card'] as $key) {
                        $stored[$row->month][$key] = $stored[$row->month][$key]->plus(Money::of((string) $row->{$key}));
                    }
                });
        }

        $lines = SaleItem::whereIn('sale_id', $saleIds)->count();

        foreach ($report->byMonth as $month => $expected) {
            $got = $stored[$month] ?? null;

            if ($got === null || $got['sales'] !== $expected['sales']
                || ! $got['net']->equals($expected['net']) || ! $got['cash']->equals($expected['cash']) || ! $got['card']->equals($expected['card'])) {
                throw new RuntimeException("La conciliación no cuadra en {$month}: origen {$expected['sales']} ventas / {$expected['net']->format()}, importado "
                    .($got === null ? 'nada' : "{$got['sales']} ventas / {$got['net']->format()}").'. No se importó nada.');
            }
        }

        if (count($stored) !== count($report->byMonth) || $lines !== $report->linesToImport) {
            throw new RuntimeException("La conciliación no cuadra: {$report->linesToImport} líneas del origen, {$lines} importadas. No se importó nada.");
        }
    }
}
