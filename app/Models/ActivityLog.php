<?php

namespace App\Models;

use App\Enums\ActivityAction;
use App\Models\Scopes\BranchScope;
use App\Services\Pricing\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * BIT-01..04: one recorded action. Insert only; purged after 12 months (P-16).
 * Written only through ActivityLogger.
 */
class ActivityLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    /** Retention period in months (P-16, BIT-04). */
    public const RETENTION_MONTHS = 12;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** The action, or null for a value this version does not know. */
    public function actionEnum(): ?ActivityAction
    {
        return ActivityAction::tryFrom($this->action);
    }

    public function actionLabel(): string
    {
        return $this->actionEnum()?->label() ?? $this->action;
    }

    /** Labels of the fields stored in properties; unknown keys are shown as they are. */
    private const FIELDS = [
        'name' => 'Nombre', 'username' => 'Usuario', 'email' => 'Correo', 'role' => 'Rol',
        'can_record_cash_movements' => 'Puede registrar movimientos', 'branches' => 'Sucursales',
        'source' => 'Origen', 'code' => 'Código', 'slug' => 'Slug', 'address' => 'Dirección',
        'phone' => 'Teléfono', 'whatsapp' => 'WhatsApp', 'opening_hours' => 'Horario',
        'manual_folio_series' => 'Serie de talonario', 'is_active' => 'Activo', 'description' => 'Descripción',
        'sort_order' => 'Orden', 'show_on_website' => 'En el sitio', 'categories' => 'Categorías',
        'prices' => 'Precios', 'price' => 'Precio', 'included_toppings' => 'Toppings incluidos',
        'extra_price' => 'Precio de extra', 'overrides_removed' => 'Precios de sucursal quitados',
        'discount_max_percent' => 'Tope de descuento (%)', 'footer' => 'Pie del ticket',
        'legal_text' => 'Leyenda', 'business_name' => 'Razón social', 'tax_id' => 'RFC',
        'opening_float' => 'Fondo', 'expected_cash' => 'Efectivo esperado', 'counted_cash' => 'Efectivo contado',
        'cash_difference' => 'Diferencia', 'net_total' => 'Total neto', 'cash_total' => 'Efectivo vendido',
        'replaced_closing' => 'Cierre reemplazado', 'closed_at' => 'Cerrada', 'reason' => 'Motivo',
        'folio' => 'Folio', 'type' => 'Tipo', 'amount' => 'Monto', 'cash_session_id' => 'Caja',
        'items_count' => 'Helados', 'total' => 'Total', 'payment_method' => 'Pago',
        'cash_amount' => 'Efectivo', 'card_amount' => 'Tarjeta', 'discount_type' => 'Tipo de descuento',
        'discount_value' => 'Valor del descuento', 'discount_total' => 'Descuento', 'subtotal' => 'Subtotal',
        'after_close' => 'Después del cierre', 'driver' => 'Impresora',
        'category' => 'Categoría', 'kind' => 'Tipo', 'all_branches' => 'Todas las sucursales', 'sold' => 'Se vende',
        'quantity' => 'Cantidad', 'admin_2fa_required' => 'Exigir 2FA a administradores',
    ];

    public static function fieldLabel(string|int $key): string
    {
        return self::FIELDS[$key] ?? (string) $key;
    }

    /** A stored value as text: Sí/No, "—" for empty, lists and nested values in one line. */
    public static function displayValue(mixed $value): string
    {
        return match (true) {
            $value === null, $value === '', $value === [] => '—',
            $value === true => 'Sí',
            $value === false => 'No',
            is_array($value) && array_is_list($value) => implode(', ', array_map(self::displayValue(...), $value)),
            is_array($value) => implode('; ', array_map(
                fn ($key, $item) => self::fieldLabel($key).': '.self::displayValue($item),
                array_keys($value),
                $value,
            )),
            default => (string) $value,
        };
    }

    /**
     * The properties split for the screen: plain fields and the before/after
     * pairs (field => [before, after]).
     *
     * @return array{fields: array<string, mixed>, changes: array<string, array{0: mixed, 1: mixed}>}
     */
    public function details(): array
    {
        $properties = $this->properties ?? [];
        $before = $properties['before'] ?? [];
        $after = $properties['after'] ?? [];
        unset($properties['before'], $properties['after']);

        $changes = [];
        foreach (array_keys($before + $after) as $key) {
            $changes[$key] = [$before[$key] ?? null, $after[$key] ?? null];
        }

        return ['fields' => $properties, 'changes' => $changes];
    }

    /** "Venta PAD-000123", "Usuario ana", "Precios"… */
    public function subjectDescription(): string
    {
        $subject = $this->subject;

        return match (true) {
            $subject instanceof Sale => "Venta {$subject->folio}",
            $subject instanceof User => "Usuario {$subject->username}",
            $subject instanceof Branch => "Sucursal {$subject->name}",
            $subject instanceof ProductCategory => "Categoría {$subject->name}",
            $subject instanceof Product => "Producto {$subject->name}",
            $subject instanceof Size => "Tamaño {$subject->name}",
            $subject instanceof Topping => "Topping {$subject->name}",
            $subject instanceof CashSession => 'Caja del '.$subject->business_date->format('d/m/Y'),
            $subject instanceof CashMovement => $subject->type->label().' '.Money::display($subject->amount),
            $this->subject_id !== null => "{$this->subject_type} #{$this->subject_id}",
            default => ActivityAction::ENTITIES[strstr($this->action, '.', true) ?: ''] ?? '',
        };
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * The entity, read across branches (an admin reads the log of all of them).
     */
    public function subject(): MorphTo
    {
        return $this->morphTo()->withoutGlobalScope(BranchScope::class);
    }

    /**
     * @return Builder<ActivityLog>
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS));
    }
}
