<?php

namespace App\Enums;

/**
 * BIT-01: what the activity log records, as "entity.verb". The entity (the
 * part before the dot) is what the screen filters by.
 */
enum ActivityAction: string
{
    case UserCreated = 'user.created';
    case UserUpdated = 'user.updated';
    case UserDeactivated = 'user.deactivated';
    case UserReactivated = 'user.reactivated';
    case UserPasswordReset = 'user.password_reset';
    case UserTwoFactorReset = 'user.two_factor_reset';
    case UserPasswordChanged = 'user.password_changed';
    case UserTwoFactorEnabled = 'user.two_factor_enabled';
    case UserTwoFactorDisabled = 'user.two_factor_disabled';

    case BranchCreated = 'branch.created';
    case BranchUpdated = 'branch.updated';

    case CategoryCreated = 'category.created';
    case CategoryUpdated = 'category.updated';
    case CategoryActivated = 'category.activated';
    case CategoryDeactivated = 'category.deactivated';

    case ProductCreated = 'product.created';
    case ProductUpdated = 'product.updated';
    case ProductActivated = 'product.activated';
    case ProductDeactivated = 'product.deactivated';
    case ProductAvailabilityUpdated = 'product.availability_updated';
    case SizeCreated = 'size.created';
    case SizeUpdated = 'size.updated';
    case SizeActivated = 'size.activated';
    case SizeDeactivated = 'size.deactivated';
    case SizeAvailabilityUpdated = 'size.availability_updated';
    case ToppingCreated = 'topping.created';
    case ToppingUpdated = 'topping.updated';
    case ToppingActivated = 'topping.activated';
    case ToppingDeactivated = 'topping.deactivated';

    case BasePricesUpdated = 'prices.base_updated';
    case BranchPricesUpdated = 'prices.branch_updated';
    case BasePriceApplied = 'prices.base_applied';

    case PosSettingsUpdated = 'settings.pos_updated';
    case TicketSettingsUpdated = 'settings.ticket_updated';
    case SecuritySettingsUpdated = 'settings.security_updated';

    case CashSessionOpened = 'cash_session.opened';
    case CashSessionClosed = 'cash_session.closed';
    case CashSessionReopened = 'cash_session.reopened';
    case CashSessionAdjusted = 'cash_session.adjusted';
    case CashMovementCreated = 'cash_movement.created';

    case SaleCompleted = 'sale.completed';
    case SaleDiscountApplied = 'sale.discount_applied';
    case SaleVoided = 'sale.voided';
    case SaleReprinted = 'sale.reprinted';

    case LegacySalesImported = 'legacy.sales_imported';

    /** Entities (prefix of the action) and their labels, for the filter. */
    public const ENTITIES = [
        'user' => 'Usuarios',
        'branch' => 'Sucursales',
        'category' => 'Categorías',
        'product' => 'Productos',
        'size' => 'Tamaños',
        'topping' => 'Toppings',
        'prices' => 'Precios',
        'settings' => 'Ajustes',
        'cash_session' => 'Cajas',
        'cash_movement' => 'Movimientos de efectivo',
        'sale' => 'Ventas',
        'legacy' => 'Sistema anterior',
    ];

    public function entity(): string
    {
        return strstr($this->value, '.', true);
    }

    public function label(): string
    {
        return match ($this) {
            self::UserCreated => 'Usuario creado',
            self::UserUpdated => 'Usuario editado',
            self::UserDeactivated => 'Usuario desactivado',
            self::UserReactivated => 'Usuario reactivado',
            self::UserPasswordReset => 'Contraseña restablecida',
            self::UserTwoFactorReset => 'Verificación en dos pasos quitada',
            self::UserPasswordChanged => 'Cambió su contraseña',
            self::UserTwoFactorEnabled => 'Activó su verificación en dos pasos',
            self::UserTwoFactorDisabled => 'Desactivó su verificación en dos pasos',
            self::BranchCreated => 'Sucursal creada',
            self::BranchUpdated => 'Sucursal editada',
            self::CategoryCreated => 'Categoría creada',
            self::CategoryUpdated => 'Categoría editada',
            self::CategoryActivated => 'Categoría activada',
            self::CategoryDeactivated => 'Categoría desactivada',
            self::ProductCreated => 'Producto creado',
            self::ProductUpdated => 'Producto editado',
            self::ProductActivated => 'Producto activado',
            self::ProductDeactivated => 'Producto desactivado',
            self::ProductAvailabilityUpdated => 'Sucursales del producto',
            self::SizeCreated => 'Tamaño creado',
            self::SizeUpdated => 'Tamaño editado',
            self::SizeActivated => 'Tamaño activado',
            self::SizeDeactivated => 'Tamaño desactivado',
            self::SizeAvailabilityUpdated => 'Sucursales del tamaño',
            self::ToppingCreated => 'Topping creado',
            self::ToppingUpdated => 'Topping editado',
            self::ToppingActivated => 'Topping activado',
            self::ToppingDeactivated => 'Topping desactivado',
            self::BasePricesUpdated => 'Precios base editados',
            self::BranchPricesUpdated => 'Precios de sucursal editados',
            self::BasePriceApplied => 'Precio base aplicado a todas',
            self::PosSettingsUpdated => 'Ajustes del punto de venta',
            self::TicketSettingsUpdated => 'Ajustes del ticket',
            self::SecuritySettingsUpdated => 'Ajustes de seguridad',
            self::CashSessionOpened => 'Caja abierta',
            self::CashSessionClosed => 'Caja cerrada',
            self::CashSessionReopened => 'Caja reabierta',
            self::CashSessionAdjusted => 'Corte ajustado',
            self::CashMovementCreated => 'Movimiento de efectivo',
            self::SaleCompleted => 'Venta cobrada',
            self::SaleDiscountApplied => 'Descuento aplicado',
            self::SaleVoided => 'Venta anulada',
            self::SaleReprinted => 'Ticket reimpreso',
            self::LegacySalesImported => 'Historial legacy importado',
        };
    }

    /**
     * Edit of a catalog item (category, product, size, topping): "activated" or
     * "deactivated" when is_active changed, "updated" otherwise.
     *
     * @param  array{after?: array<string, mixed>}  $changes  ActivityLogger::diff()
     */
    public static function forCatalogUpdate(string $entity, array $changes): self
    {
        $verb = match ($changes['after']['is_active'] ?? null) {
            true => 'activated',
            false => 'deactivated',
            default => 'updated',
        };

        return self::from("{$entity}.{$verb}");
    }
}
