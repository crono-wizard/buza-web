# Modelo de datos — BUZA web (MariaDB)

> Motor InnoDB, charset `utf8mb4`, collation `utf8mb4_unicode_ci`. Nombres de tablas y columnas en inglés (convención Laravel, plural snake_case).
> El código se limita a funciones de **MariaDB ≥ 10.6** (desarrollo local con MariaDB LTS estable; la versión exacta de Hostinger se verifica antes del primer deploy a staging). Funciones usadas: `CHECK` aplicados, columnas generadas `STORED` con índice único, tipo `JSON` (alias de `LONGTEXT` con `JSON_VALID`), `SELECT … FOR UPDATE`.

## 1. Principios

1. **Tablas compartidas con `branch_id`**, nunca una tabla por sucursal. Los modelos operativos (`cash_sessions`, `cash_movements`, `sales`, `sale_items`) usan un global scope por sucursal activa. Implementado (2026-12-05): `CashSession` y `Sale` usan `BelongsToBranch`; `CashMovement` y `SaleItem` se leen siempre a través de su sesión o venta (ya filtradas) y copian `branch_id` para reportes. Las lecturas del admin entre sucursales usan `acrossBranches()` de forma explícita.
2. **`id` global autoincremental** como PK técnica; el **folio legible por sucursal** es un dato aparte con constraint único. Hay tres tipos de folio:
   - regular `PAD-000123` (consecutivo del sistema),
   - manual `PAD-M-0001` (talonario, serie separada),
   - legacy `LEG-000001` (solo ventas migradas con folio inválido o duplicado).
3. **Dinero en `DECIMAL(10,2)`**. Las reglas de negocio redondean a pesos enteros donde el legacy lo hacía (descuentos), pero el tipo admite centavos.
4. **Snapshots en ventas**: las líneas copian nombres y precios vigentes; cambiar el catálogo no altera el historial.
5. **Nada se borra físicamente** si hay referencias: `is_active` para catálogo/usuarios/sucursales; `status = voided` para ventas.
6. **Enums como `VARCHAR` + `CHECK`** (no `ENUM` nativo) para poder agregar valores con una migración simple. En PHP se respaldan con *backed enums*.
7. Tiempos en `DATETIME` en zona `America/Mexico_City` (la app fija la zona); `business_date` explícito donde importa el día de negocio.

## 2. Diagrama ER

```mermaid
erDiagram
    branches ||--o{ branch_user : ""
    users ||--o{ branch_user : ""
    users ||--o{ login_logs : ""
    users ||--o{ trusted_devices : ""
    branches ||--o{ login_logs : ""
    users ||--o{ activity_logs : ""

    sizes ||--o{ size_prices : ""
    size_prices ||--o{ branch_size_prices : ""
    branches ||--o{ branch_size_prices : ""
    topping_categories ||--o{ branch_topping_category_prices : ""
    branches ||--o{ branch_topping_category_prices : ""
    toppings ||--o{ topping_topping_category : ""
    topping_categories ||--o{ topping_topping_category : ""

    branches ||--o{ cash_sessions : ""
    users ||--o{ cash_sessions : "opened_by / closed_by"
    cash_sessions ||--o{ cash_movements : ""
    cash_sessions ||--o{ cash_session_adjustments : ""
    sales ||--o{ cash_session_adjustments : ""
    users ||--o{ cash_session_adjustments : ""
    users ||--o{ cash_movements : ""
    branches ||--o{ manual_folio_batches : ""
    users ||--o{ manual_folio_batches : "issued_by"
    branches ||--o{ sales : ""
    cash_sessions ||--o{ sales : ""
    users ||--o{ sales : "user_id / voided_by / captured_by"
    manual_folio_batches ||--o{ sales : ""
    sales ||--|{ sale_items : ""
    products ||--o{ sale_items : ""
    sizes ||--o{ sale_items : ""
    sale_items ||--o{ sale_item_toppings : ""
    toppings ||--o{ sale_item_toppings : ""
    topping_categories ||--o{ sale_item_toppings : ""
    sales ||--o{ print_logs : ""
    cash_sessions ||--o{ print_logs : ""
    users ||--o{ print_logs : ""

    branches {
        bigint id PK
        char code UK
        varchar name
        int last_folio_number
        varchar manual_folio_series UK
        int last_manual_folio_number
        tinyint ticket_paper_width
        bool is_active
    }
    users {
        bigint id PK
        varchar username UK
        varchar role
        bool is_active
        bool can_record_cash_movements
        datetime two_factor_confirmed_at
    }
    branch_user {
        bigint branch_id PK
        bigint user_id PK
    }
    products {
        bigint id PK
        varchar name
        bool show_on_website
        bool is_active
    }
    sizes {
        bigint id PK
        varchar name UK
        bool is_active
    }
    size_prices {
        bigint id PK
        bigint size_id FK
        varchar topping_mode
        decimal price
        tinyint included_toppings
    }
    branch_size_prices {
        bigint id PK
        bigint branch_id FK
        bigint size_price_id FK
        decimal price
    }
    topping_categories {
        bigint id PK
        varchar code UK
        decimal extra_price
    }
    branch_topping_category_prices {
        bigint id PK
        bigint branch_id FK
        bigint topping_category_id FK
        decimal extra_price
    }
    toppings {
        bigint id PK
        varchar name UK
        bool is_active
    }
    topping_topping_category {
        bigint topping_id PK
        bigint topping_category_id PK
    }
    cash_sessions {
        bigint id PK
        bigint branch_id FK
        varchar scope_key
        varchar open_scope_key UK
        varchar origin
        date business_date
        datetime closed_at
        decimal opening_float
        decimal expected_cash
    }
    cash_movements {
        bigint id PK
        bigint cash_session_id FK
        bigint branch_id FK
        bigint user_id FK
        varchar type
        decimal amount
        varchar reason
    }
    cash_session_adjustments {
        bigint id PK
        bigint cash_session_id FK
        bigint sale_id FK
        bigint user_id FK
        varchar reason
        decimal net_total
        decimal expected_cash
    }
    manual_folio_batches {
        bigint id PK
        bigint branch_id FK
        int first_number
        int last_number
        bigint issued_by FK
    }
    sales {
        bigint id PK
        bigint branch_id FK
        bigint cash_session_id FK
        bigint user_id FK
        int folio_number
        varchar folio UK
        bool is_manual
        bool is_legacy
        bigint manual_folio_batch_id FK
        varchar status
        decimal total
    }
    sale_items {
        bigint id PK
        bigint sale_id FK
        bigint branch_id FK
        bigint product_id FK
        bigint size_id FK
        varchar topping_mode
        smallint quantity
        decimal total
    }
    sale_item_toppings {
        bigint id PK
        bigint sale_item_id FK
        bigint topping_id FK
        bigint topping_category_id FK
        varchar kind
        decimal unit_price
    }
    print_logs {
        bigint id PK
        bigint sale_id FK
        bigint cash_session_id FK
        bigint user_id FK
        varchar type
        varchar driver
    }
    login_logs {
        bigint id PK
        bigint user_id FK
        bigint branch_id FK
        varchar event
        varchar ip
    }
    trusted_devices {
        bigint id PK
        bigint user_id FK
        char token_hash UK
        datetime expires_at
    }
    activity_logs {
        bigint id PK
        bigint user_id FK
        bigint branch_id FK
        varchar action
        json properties
    }
    sliders {
        bigint id PK
        varchar image_path
        int sort_order
        bool is_active
    }
    gallery_images {
        bigint id PK
        varchar image_path
        int sort_order
        bool is_active
    }
    settings {
        varchar key PK
        json value
    }
```

## 3. Tablas

Convenciones: `id` = `BIGINT UNSIGNED AUTO_INCREMENT PK`; `timestamps` = `created_at`, `updated_at` `DATETIME NULL`. FKs con `ON DELETE RESTRICT` salvo que se indique.

### 3.1 Organización y acceso

#### `branches`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| code | CHAR(3) | no | Prefijo de folio (`PAD`, `REF`). `UNIQUE`. `CHECK (code REGEXP '^[A-Z]{3}$')`. Inmutable si tiene ventas (regla de app). |
| name | VARCHAR(100) | no | |
| slug | VARCHAR(120) | no | `UNIQUE`, para el sitio. |
| address | VARCHAR(255) | sí | |
| phone | VARCHAR(20) | sí | |
| whatsapp | VARCHAR(20) | sí | |
| opening_hours | JSON | sí | Ej. `[{"days":"Lun-Vie","from":"12:00","to":"21:00"}]`. |
| map_url | VARCHAR(500) | sí | URL de Google Maps (embed). |
| latitude / longitude | DECIMAL(10,7) | sí | Opcionales. |
| last_folio_number | INT UNSIGNED | no | Default 0. Contador del folio regular; se incrementa con `SELECT … FOR UPDATE`. Nunca reinicia. |
| manual_folio_series | VARCHAR(10) | no | Prefijo de la serie manual, default `<code>-M` (`PAD-M`). `UNIQUE`. |
| last_manual_folio_number | INT UNSIGNED | no | Default 0. Último folio manual emitido en un talonario; se incrementa al generar un talonario, con bloqueo de fila. |
| ticket_paper_width | TINYINT UNSIGNED | no | Default 58. `CHECK (ticket_paper_width IN (58, 80))`. |
| sort_order | SMALLINT UNSIGNED | no | Default 0. |
| is_active | BOOLEAN | no | Default 1. |
| show_on_website | BOOLEAN | no | Default 1. |
| timestamps | | | |

Índices: `UNIQUE(code)`, `UNIQUE(slug)`, `UNIQUE(manual_folio_series)`, `INDEX(is_active, sort_order)`.

#### `users`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| name | VARCHAR(100) | no | Nombre visible en ticket ("Atendió"). |
| username | VARCHAR(50) | no | `UNIQUE`, minúsculas (normalizado en app). Credencial de login. |
| email | VARCHAR(150) | sí | `UNIQUE` (varios `NULL` permitidos). Opcional para todos los roles (P-30): sin recuperación por correo (P-14) no se usa para autenticar. El `CHECK` que lo exigía a los admin se quitó el 2026-12-02. |
| password | VARCHAR(255) | no | Hash bcrypt. |
| role | VARCHAR(10) | no | `CHECK (role IN ('admin','staff'))`. |
| is_active | BOOLEAN | no | Default 1. |
| must_change_password | BOOLEAN | no | Default 1. |
| can_record_cash_movements | BOOLEAN | no | Default 0. Permiso de staff para registrar retiros/gastos. Ignorado para admin (siempre pueden). |
| two_factor_secret | TEXT | sí | Cifrado (Fortify). Opcional; obligatorio confirmado para admin solo si `security.require_admin_two_factor` (P-44). |
| two_factor_recovery_codes | TEXT | sí | Cifrado. |
| two_factor_confirmed_at | DATETIME | sí | |
| last_login_at | DATETIME | sí | |
| remember_token | VARCHAR(100) | sí | |
| timestamps | | | |

Índices: `UNIQUE(username)`, `UNIQUE(email)`, `INDEX(role, is_active)`.
Los usuarios creados por la migración legacy quedan con `is_active = 0`, rol `staff` y contraseña aleatoria.

#### `branch_user` (pivote)
| Columna | Tipo | Notas |
|---|---|---|
| branch_id | BIGINT UNSIGNED | FK `branches`, `ON DELETE CASCADE` |
| user_id | BIGINT UNSIGNED | FK `users`, `ON DELETE CASCADE` |
| created_at | DATETIME | Default `CURRENT_TIMESTAMP` (así `sync()` no tiene que enviarlo). |

PK compuesta `(branch_id, user_id)`; `INDEX(user_id)`.
Los admin no tienen filas aquí (al crear o promover a un admin se le quitan): en modo Venta pueden elegir cualquier sucursal activa. Todo staff tiene al menos una.

#### `login_logs`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| user_id | BIGINT UNSIGNED | sí | FK `users` `ON DELETE SET NULL`. Nulo si el username no existe. |
| username | VARCHAR(50) | no | Lo que se tecleó. |
| branch_id | BIGINT UNSIGNED | sí | FK `branches` `ON DELETE SET NULL`. Sucursal elegida (se actualiza al elegirla). |
| event | VARCHAR(20) | no | `CHECK (event IN ('success','failed','locked','two_factor_failed','two_factor_reset','trusted_device_used','logout','password_reset'))`. `two_factor_reset`: reset del 2FA por consola (`buza:reset-2fa`) o por un admin (USR-04, `user_agent = 'admin: {username}'`). `password_reset`: contraseña restablecida con `buza:reset-password` o por un admin (`user_agent` indica el origen: `consola: buza:reset-password` o `admin: {username}`). `trusted_device_used`: login que omitió el reto 2FA con un dispositivo de confianza (va junto a su fila `success`; P-29). |
| ip | VARCHAR(45) | no | IPv4/IPv6. |
| user_agent | VARCHAR(255) | sí | Truncado. |
| created_at | DATETIME | no | |

Índices: `INDEX(user_id, created_at)`, `INDEX(created_at)`, `INDEX(ip, created_at)`. Retención 12 meses (purga mensual) con `model:prune` (`LoginLog` es `MassPrunable`).
`branch_id` se agrega con su FK en el módulo de sucursales (AUT-04); la tabla se creó en el módulo de autenticación sin esa columna.

#### `trusted_devices`
Navegadores en los que un usuario marcó "Confiar en este dispositivo 30 días" en el reto 2FA (AUT-03, P-29, provisional). El token vive en una cookie cifrada del navegador; aquí solo su hash.

| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| user_id | BIGINT UNSIGNED | no | FK `users` `ON DELETE CASCADE` |
| token_hash | CHAR(64) | no | `UNIQUE`. SHA-256 (hex) del token aleatorio de 64 caracteres. El token nunca se guarda. |
| user_agent | VARCHAR(255) | sí | Truncado. Solo para mostrarlo en `/seguridad/2fa`; no se valida. |
| ip | VARCHAR(45) | no | IP al confiar. Solo informativa. |
| last_used_at | DATETIME | sí | Último login que omitió el reto con este dispositivo. |
| expires_at | DATETIME | no | Al confiar + 30 días (`buza.trusted_devices.days`); no se renueva con el uso. |
| timestamps | | | |

Índices: `UNIQUE(token_hash)`, `INDEX(user_id)` (de la FK), `INDEX(expires_at)`.
Un dispositivo sirve solo si `user_id` es el del usuario que inicia sesión y `expires_at > now()`. Se borran todos los de un usuario al cambiar o restablecer su contraseña (incluida la temporal), al resetear o desactivar su 2FA y al desactivarlo. Los vencidos se purgan a diario (`model:prune`, `TrustedDevice` es `MassPrunable`).

#### `activity_logs`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| user_id | BIGINT UNSIGNED | sí | FK `users` `ON DELETE SET NULL` |
| branch_id | BIGINT UNSIGNED | sí | FK `branches` `ON DELETE SET NULL` |
| action | VARCHAR(64) | no | Ej. `sale.voided`, `sale.discount_applied`, `cash_movement.created`, `cash_session.adjusted`, `manual_sale.captured`. |
| subject_type | VARCHAR(100) | sí | Alias del `morphMap` (`user`, `branch`, `product`, `size`, `topping`, `topping_category`, `sale`, `cash_session`, `cash_movement`); nulo en precios y ajustes. |
| subject_id | BIGINT UNSIGNED | sí | |
| properties | JSON | sí | `before`/`after` solo con los campos que cambiaron, o datos de la acción (motivo, folio, montos). Nunca contraseñas, tokens ni secretos de 2FA. |
| ip | VARCHAR(45) | sí | |
| created_at | DATETIME | no | |

Índices: `INDEX(subject_type, subject_id)`, `INDEX(user_id, created_at)`, `INDEX(branch_id, created_at)`, `INDEX(action, created_at)`. Retención 12 meses (purga mensual).

Acciones (`App\Enums\ActivityAction`, P-41): `user.created|updated|deactivated|reactivated|password_reset|two_factor_reset|password_changed|two_factor_enabled|two_factor_disabled`, `branch.created|updated`, `product|size|topping.created|updated|activated|deactivated`, `prices.base_updated|branch_updated|base_applied`, `settings.pos_updated|ticket_updated|security_updated` (este último con el campo `admin_2fa_required`, P-44), `cash_session.opened|closed|reopened|adjusted`, `cash_movement.created`, `sale.completed|discount_applied|voided|reprinted`, `legacy.sales_imported` (P-45: sin sujeto ni usuario, un registro por ejecución con los conteos, `source_sha256` e `import_type` `initial`/`incremental`). Talonarios y ventas manuales se agregan con su módulo.

### 3.2 Catálogo y precios

#### `product_categories` (P-42)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| name | VARCHAR(60) | no | `UNIQUE` |
| kind | VARCHAR(10) | no | `CHECK (kind IN ('ice_cream','fixed'))`. Solo Helados es `ice_cream`; las nuevas son `fixed`. No se edita. |
| sort_order | SMALLINT UNSIGNED | no | Orden de las pestañas del POS. |
| is_active | BOOLEAN | no | Inactiva = sus productos no aparecen en el POS. |
| timestamps | | | |

La migración inserta Helados (`ice_cream`, 1), Panadería (`fixed`, 2) y Cafetería (`fixed`, 3) con `insertOrIgnore`, sin productos ni precios.

#### `products` (tipos de helado y productos de precio fijo)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| category_id | BIGINT UNSIGNED | no | FK `product_categories`. Los productos existentes pasaron a Helados en la migración. |
| name | VARCHAR(80) | no | `UNIQUE`. Natural, Sabor, Combinado; Brownie, Americano… |
| price | DECIMAL(10,2) | sí | Precio base de un producto fijo; nulo = "Sin precio" (no se vende sin override). Siempre nulo en Helados. `CHECK (price IS NULL OR price >= 0)` |
| all_branches | BOOLEAN | no | Default 1. 0 = solo las sucursales de `branch_product`. |
| slug | VARCHAR(100) | no | `UNIQUE` |
| description | TEXT | sí | Para el sitio. |
| image_path | VARCHAR(255) | sí | WebP. |
| sort_order | SMALLINT UNSIGNED | no | Default 0 |
| is_active | BOOLEAN | no | Disponible en POS. |
| show_on_website | BOOLEAN | no | Default 0. |
| timestamps | | | |

En Helados el producto no afecta el precio (tamaño × modalidad). Un producto de categoría `fixed` tiene precio propio: base en `products.price` y override en `branch_product_prices`, resueltos por `PriceResolver::productPrice()`.

#### `branch_product_prices` (override de productos fijos, P-42)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| branch_id | BIGINT UNSIGNED | no | FK `branches` `ON DELETE CASCADE` |
| product_id | BIGINT UNSIGNED | no | FK `products` `ON DELETE CASCADE` |
| price | DECIMAL(10,2) | no | `CHECK (price >= 0)`. Mismo tipo y conversión `Money` que `branch_size_prices`. |
| timestamps | | | |

`UNIQUE(branch_id, product_id)`. Sin fila = usa el precio base; si tampoco hay base, el producto no se vende en esa sucursal.

#### `branch_product` y `branch_size` (disponibilidad, P-42)
PK `(branch_id, product_id)` / `(branch_id, size_id)`, FKs `ON DELETE CASCADE`, índice por el segundo id. Solo se usan cuando `all_branches = 0`.

#### `sizes`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| name | VARCHAR(40) | no | `UNIQUE` |
| sort_order | SMALLINT UNSIGNED | no | |
| is_active | BOOLEAN | no | |
| all_branches | BOOLEAN | no | Default 1. 0 = solo las sucursales de `branch_size` (P-42). |
| timestamps | | | |

#### `size_prices` (matriz de precio base)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| size_id | BIGINT UNSIGNED | no | FK `sizes` `ON DELETE CASCADE` |
| topping_mode | VARCHAR(10) | no | `CHECK (topping_mode IN ('none','sweet','healthy','mixed'))` |
| price | DECIMAL(10,2) | no | `CHECK (price >= 0)` |
| included_toppings | TINYINT UNSIGNED | no | Global (no tiene override por sucursal). `CHECK (topping_mode <> 'none' OR included_toppings = 0)` |
| timestamps | | | |

`UNIQUE(size_id, topping_mode)`. Una fila por modalidad que el tamaño vende ("Se vende", P-42): normalmente 4; un "Cono" puede tener solo `none` y `sweet`. Cada tamaño conserva al menos una (lo validan la creación y la matriz). Quitar una fila borra sus overrides (`ON DELETE CASCADE`); las ventas no se afectan (guardan snapshot).

#### `branch_size_prices` (override por sucursal)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| branch_id | BIGINT UNSIGNED | no | FK `branches` `ON DELETE CASCADE` |
| size_price_id | BIGINT UNSIGNED | no | FK `size_prices` `ON DELETE CASCADE` |
| price | DECIMAL(10,2) | no | `CHECK (price >= 0)` |
| timestamps | | | |

`UNIQUE(branch_id, size_price_id)`. La ausencia de fila significa "usa el precio base". "Aplicar precio base a todas" = `DELETE` de las filas correspondientes. Solo se sobrescribe el precio; los incluidos son globales.

#### `topping_categories`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| code | VARCHAR(10) | no | `UNIQUE`. `sweet`, `healthy`. |
| name | VARCHAR(40) | no | Endulzados, Sanísimos. |
| extra_price | DECIMAL(10,2) | no | Precio base del extra (10 / 15). |
| sort_order | SMALLINT UNSIGNED | no | |
| timestamps | | | |

Datos fijos sembrados por seeder; la UI solo permite editar nombre y precio. La relación modalidad → categorías permitidas vive en el enum PHP `ToppingMode` (`sweet` → sweet, `healthy` → healthy, `mixed` → ambas).

#### `branch_topping_category_prices` (override de extras)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| branch_id | BIGINT UNSIGNED | no | FK `ON DELETE CASCADE` |
| topping_category_id | BIGINT UNSIGNED | no | FK `ON DELETE CASCADE` |
| extra_price | DECIMAL(10,2) | no | `CHECK (extra_price >= 0)` |
| timestamps | | | |

`UNIQUE(branch_id, topping_category_id)`.

#### `toppings`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| name | VARCHAR(80) | no | `UNIQUE` (elimina los duplicados del legacy). |
| sort_order | SMALLINT UNSIGNED | no | |
| is_active | BOOLEAN | no | |
| timestamps | | | |

#### `topping_topping_category` (pivote)
PK `(topping_id, topping_category_id)`, ambas FK `ON DELETE CASCADE`; `INDEX(topping_category_id)`. Un topping "ambos" tiene dos filas.

### 3.3 Operación

#### `cash_sessions`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| branch_id | BIGINT UNSIGNED | no | FK `branches` |
| scope_key | VARCHAR(64) | no | Clave de alcance calculada por la regla vigente. Por sucursal: `branch:{id}`. Por cajero: `branch:{id}:user:{id}`. |
| open_scope_key | VARCHAR(64) | sí | **Columna generada** `STORED`: `IF(closed_at IS NULL, scope_key, NULL)`. `UNIQUE`. |
| origin | VARCHAR(20) | no | `CHECK (origin IN ('pos','manual_capture','legacy'))`. Default `pos`. `manual_capture` = creada al capturar ventas manuales de un día sin sesión (P-19); sus totales se actualizan con cada captura porque no hay corte original. `legacy` = creada por la migración. |
| business_date | DATE | no | Día de negocio. |
| opened_by | BIGINT UNSIGNED | no | FK `users` |
| opened_at | DATETIME | no | |
| opening_float | DECIMAL(10,2) | no | Fondo inicial obligatorio (puede ser 0). `CHECK (opening_float >= 0)`. |
| closed_by | BIGINT UNSIGNED | sí | FK `users` |
| closed_at | DATETIME | sí | |
| sales_count | INT UNSIGNED | sí | Ventas completadas (folios). Los totales de esta tabla son el **corte original**: se llenan al cerrar y no se modifican después (los cambios posteriores van a `cash_session_adjustments`), salvo en sesiones `origin = manual_capture` y al volver a cerrar tras una reapertura (el cierre anterior queda antes como fila `reopened` en `cash_session_adjustments`). |
| items_count | INT UNSIGNED | sí | Helados (Σ quantity). |
| voided_count | INT UNSIGNED | sí | |
| manual_sales_count | INT UNSIGNED | sí | |
| gross_total | DECIMAL(12,2) | sí | Σ subtotal. |
| discount_total | DECIMAL(12,2) | sí | |
| net_total | DECIMAL(12,2) | sí | |
| extras_total | DECIMAL(12,2) | sí | |
| cash_total | DECIMAL(12,2) | sí | Efectivo vendido. |
| card_total | DECIMAL(12,2) | sí | |
| withdrawals_total | DECIMAL(12,2) | sí | Σ movimientos tipo `withdrawal`. |
| expenses_total | DECIMAL(12,2) | sí | Σ movimientos tipo `expense`. |
| expected_cash | DECIMAL(12,2) | sí | opening_float + cash_total − withdrawals_total − expenses_total. |
| counted_cash | DECIMAL(12,2) | sí | Arqueo opcional. |
| cash_difference | DECIMAL(12,2) | sí | counted − expected (nulo si no hubo arqueo). |
| summary | JSON | sí | Desglose congelado: por producto, tamaño, modalidad, topping; descuentos por tipo y motivo (conteo y monto); movimientos; anuladas (indicando si fueron después del cierre); ventas manuales. |
| last_adjusted_at | DATETIME | sí | Fecha del ajuste vigente; no nulo = el corte se muestra como "Ajustado" (CAJ-11). Se pone en `NULL` al reabrir. |
| reopened_at | DATETIME | sí | Última reapertura por admin (el detalle de cada cierre reemplazado está en `cash_session_adjustments`, `reason = 'reopened'`). |
| reopened_by | BIGINT UNSIGNED | sí | FK `users` |
| notes | VARCHAR(500) | sí | |
| timestamps | | | |

Constraints e índices:
- `UNIQUE(open_scope_key)` → **impide dos sesiones abiertas con la misma clave** (hoy: misma sucursal). Las sesiones cerradas tienen `NULL` y no chocan.
- `UNIQUE(scope_key, business_date)` → una sesión por alcance por día (regla actual). La reapertura reutiliza la misma fila, por lo que no choca.
- `CHECK (closed_at IS NULL OR closed_at >= opened_at)`.
- `CHECK ((closed_at IS NULL) = (closed_by IS NULL))`.
- `CHECK (origin = 'pos' OR closed_at IS NOT NULL)` → sesiones legacy y de captura manual nacen cerradas.
- `INDEX(branch_id, business_date)`.

Cambio a "por cajero": solo se cambia la implementación de `CashSessionScope` (ver arquitectura); la tabla, constraints y datos existentes siguen siendo válidos.

#### `cash_movements` (retiros y gastos)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| cash_session_id | BIGINT UNSIGNED | no | FK `cash_sessions` |
| branch_id | BIGINT UNSIGNED | no | FK `branches` (desnormalizado para el scope). |
| user_id | BIGINT UNSIGNED | no | FK `users` (quién lo registró). |
| type | VARCHAR(12) | no | `CHECK (type IN ('withdrawal','expense'))`. |
| amount | DECIMAL(10,2) | no | `CHECK (amount > 0)`. |
| reason | VARCHAR(255) | no | Motivo obligatorio. |
| moved_at | DATETIME | no | Hora del servidor. |
| created_at | DATETIME | no | |

`INDEX(cash_session_id)`; `INDEX(branch_id, moved_at)`.
Solo se registran en sesiones abiertas (regla de app en la Action; se valida bajo `FOR UPDATE` de la sesión). No se editan ni borran; un error se corrige con un movimiento compensatorio documentado en el motivo (se puede agregar el tipo `adjustment` más adelante si hace falta).

#### `cash_session_adjustments` (ajustes e historial de cierres)
Historial inmutable de los totales de una sesión. Hay dos clases de fila según `reason`:
- **Ajuste** (`manual_sale`, `void_after_close`): foto de los totales **recalculados** de una sesión cerrada tras un cambio. El corte original permanece intacto en `cash_sessions`.
- **Cierre reemplazado** (`reopened`): foto de los totales del **cierre anterior** en el momento en que un admin reabre la sesión (P-11). Conserva el cierre que la reapertura deja sin efecto.

Esta tabla **no se purga** (la retención de 12 meses de P-16 aplica solo a `login_logs` y `activity_logs`).

| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| cash_session_id | BIGINT UNSIGNED | no | FK `cash_sessions` |
| reason | VARCHAR(20) | no | `CHECK (reason IN ('manual_sale','void_after_close','reopened'))` |
| sale_id | BIGINT UNSIGNED | sí | FK `sales`: venta capturada o anulada que originó el ajuste. Nulo en `reopened`. |
| user_id | BIGINT UNSIGNED | no | FK `users`: admin que provocó el ajuste o que reabrió la sesión. |
| superseded_closed_at | DATETIME | sí | Solo `reopened`: fecha del cierre reemplazado. |
| superseded_closed_by | BIGINT UNSIGNED | sí | Solo `reopened`: FK `users`, quién había cerrado. |
| counted_cash | DECIMAL(12,2) | sí | Solo `reopened`: arqueo del cierre reemplazado. |
| sales_count, items_count, voided_count, manual_sales_count | INT UNSIGNED | no | Totales recalculados. |
| gross_total, discount_total, net_total, extras_total, cash_total, card_total, withdrawals_total, expenses_total, expected_cash | DECIMAL(12,2) | no | Totales recalculados (mismo criterio que el cierre). |
| cash_difference | DECIMAL(12,2) | sí | Ajustes: contra el `counted_cash` del corte original (el arqueo no se repite). `reopened`: la diferencia que tenía el cierre reemplazado. |
| summary | JSON | no | Desglose recalculado. |
| created_at | DATETIME | no | |

Constraints:
- `CHECK ((reason = 'reopened') = (sale_id IS NULL))`.
- `CHECK (reason = 'reopened' OR (superseded_closed_at IS NULL AND superseded_closed_by IS NULL AND counted_cash IS NULL))`.
- `CHECK (reason <> 'reopened' OR (superseded_closed_at IS NOT NULL AND superseded_closed_by IS NOT NULL))`.

`INDEX(cash_session_id, created_at)`; `INDEX(sale_id)`.

Reglas:
- Solo se insertan filas; nunca se actualizan ni borran (la app no expone edición; sin `ON DELETE CASCADE` desde `cash_sessions`).
- **Reapertura** (P-11): en la misma transacción que limpia `closed_at`/`closed_by` se inserta la fila `reopened` con todos los totales, `summary`, arqueo y quién/cuándo cerró. Después, `cash_sessions.last_adjusted_at` vuelve a `NULL` y el nuevo cierre escribe el nuevo corte original en `cash_sessions`.
- **Ajuste vigente**: la fila más reciente con `reason <> 'reopened'` y `created_at > cash_sessions.closed_at` (posterior al cierre actual). Los ajustes anteriores a una reapertura quedan como historial del cierre reemplazado.
- Diferencia mostrada en el corte = ajuste vigente − corte original (por cada total).
- El historial de cierres de una sesión = filas `reopened` (cierres reemplazados, en orden) + el cierre actual en `cash_sessions`.

#### `manual_folio_batches` (talonarios emitidos)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| branch_id | BIGINT UNSIGNED | no | FK `branches` |
| first_number | INT UNSIGNED | no | |
| last_number | INT UNSIGNED | no | `CHECK (last_number >= first_number)` |
| issued_by | BIGINT UNSIGNED | no | FK `users` |
| created_at | DATETIME | no | Fecha de emisión. |

`UNIQUE(branch_id, first_number)`; `INDEX(branch_id, last_number)`.
Emisión: `SELECT last_manual_folio_number FROM branches WHERE id=? FOR UPDATE`, `first = last + 1`, `last = last + N`, se actualiza el contador y se inserta el talonario en la misma transacción. Así los rangos nunca se traslapan. El PDF se genera desde el registro y se puede volver a descargar.

#### `sales` (cabecera)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK global |
| branch_id | BIGINT UNSIGNED | no | FK `branches` |
| cash_session_id | BIGINT UNSIGNED | sí | FK `cash_sessions`. Nulo solo en ventas legacy (P-45). |
| user_id | BIGINT UNSIGNED | no | FK `users` (quien vendió) |
| folio_number | INT UNSIGNED | sí | Número dentro de su serie (regular o manual). Nulo solo en ventas legacy con folio `LEG-…`. |
| folio | VARCHAR(20) | no | Folio visible: `PAD-000123`, `PAD-M-0001` o `LEG-000001`. `UNIQUE`. |
| is_manual | BOOLEAN | no | Default 0. Venta de talonario capturada después. |
| is_legacy | BOOLEAN | no | Default 0. Venta migrada desde `buza.db`. |
| legacy_folio | VARCHAR(20) | sí | Folio original del legacy (texto tal cual, incluido `undefined`/`NaN`). |
| manual_folio_batch_id | BIGINT UNSIGNED | sí | FK `manual_folio_batches`: referencia al talonario del folio manual. |
| captured_by | BIGINT UNSIGNED | sí | FK `users`: admin que capturó la venta manual. `created_at` = momento de captura. |
| business_date | DATE | no | Copiado de la sesión. |
| sold_at | DATETIME | no | Hora del servidor; en ventas manuales, la fecha/hora real capturada. |
| items_count | SMALLINT UNSIGNED | no | |
| subtotal | DECIMAL(10,2) | no | Σ subtotal de líneas. |
| discount_type | VARCHAR(10) | no | `CHECK (discount_type IN ('none','percent','amount'))`. |
| discount_value | DECIMAL(10,2) | no | Valor capturado (porcentaje o pesos). Default 0. |
| discount_total | DECIMAL(10,2) | no | En pesos enteros por regla. |
| discount_reason | VARCHAR(255) | sí | Obligatorio si hay descuento (excepto legacy). |
| total | DECIMAL(10,2) | no | |
| payment_method | VARCHAR(10) | no | `CHECK (payment_method IN ('cash','card','mixed'))`. |
| cash_amount | DECIMAL(10,2) | no | |
| card_amount | DECIMAL(10,2) | no | |
| cash_received | DECIMAL(10,2) | sí | Opcional, para calcular cambio. |
| status | VARCHAR(10) | no | `CHECK (status IN ('completed','voided'))`. Default `completed`. |
| voided_at | DATETIME | sí | Si es posterior a `cash_sessions.closed_at`, el corte la marca "Anulada después del cierre". |
| voided_by | BIGINT UNSIGNED | sí | FK `users` |
| void_reason | VARCHAR(255) | sí | |
| idempotency_key | CHAR(36) | sí | UUID generado al abrir el formulario de orden/captura. `UNIQUE`. Nulo en legacy. |
| timestamps | | | |

Constraints:
- `UNIQUE(branch_id, is_manual, folio_number)` → consecutivo único por sucursal y serie (los `NULL` de legacy `LEG` no chocan).
- `UNIQUE(folio)`, `UNIQUE(idempotency_key)`.
- `CHECK (folio_number IS NOT NULL OR is_legacy = 1)`.
- `sales_cash_session_check`: `CHECK (cash_session_id IS NOT NULL OR is_legacy = 1)` (P-45).
- `CHECK (is_manual = 0 OR (manual_folio_batch_id IS NOT NULL AND captured_by IS NOT NULL))`.
- `CHECK (is_manual = 0 OR is_legacy = 0)`.
- `CHECK (discount_type = 'none' OR discount_reason IS NOT NULL OR is_legacy = 1)`.
- `CHECK (subtotal >= 0 AND discount_total >= 0 AND discount_total <= subtotal)`.
- `CHECK (total = subtotal - discount_total)`.
- `CHECK (cash_amount >= 0 AND card_amount >= 0 AND cash_amount + card_amount = total)`.
- `CHECK (payment_method <> 'cash' OR card_amount = 0)`, `CHECK (payment_method <> 'card' OR cash_amount = 0)`.
- `CHECK (status <> 'voided' OR (voided_at IS NOT NULL AND voided_by IS NOT NULL AND void_reason IS NOT NULL))`.

Reglas de app (no expresables como `CHECK` entre tablas): el folio manual debe estar dentro del rango de `manual_folio_batch_id` y ese talonario debe ser de la misma sucursal; el tope de descuento (`settings.pos.discount_max_percent`) se valida al crear ventas de staff.

Índices: `INDEX(branch_id, business_date, status)`, `INDEX(cash_session_id, status)`, `INDEX(user_id, sold_at)`, `INDEX(business_date)`, `INDEX(is_legacy)`.

Asignación de folio regular (dentro de la transacción de la venta):
```sql
SELECT last_folio_number FROM branches WHERE id = ? FOR UPDATE;
UPDATE branches SET last_folio_number = last_folio_number + 1 WHERE id = ?;
-- folio_number = valor + 1; folio = CONCAT(code, '-', LPAD(folio_number, 6, '0'))
```
Folio manual: `CONCAT(manual_folio_series, '-', LPAD(n, 4, '0'))` (4 dígitos; se amplía automáticamente si se supera 9999). Si la transacción falla, el contador no avanza.

#### `sale_items` (líneas)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| sale_id | BIGINT UNSIGNED | no | FK `sales` `ON DELETE CASCADE` |
| branch_id | BIGINT UNSIGNED | no | FK `branches`. Desnormalizado de la venta para reportes y para el futuro listener de inventario. |
| line_number | TINYINT UNSIGNED | no | 1..n |
| kind | VARCHAR(10) | no | `ice_cream`, `fixed` (P-42) o `topping` (topping suelto, P-47). Enum `SaleLineKind`. Las líneas anteriores pasaron a `ice_cream`. |
| category_id | BIGINT UNSIGNED | sí | FK `product_categories` (sin borrado: las categorías se desactivan), índice. Nulo solo en líneas `topping`. |
| category_name | VARCHAR(60) | no | Snapshot ("Helados", "Panadería"…); "Toppings sueltos" en líneas `topping` (nombre reservado para categorías). |
| product_id | BIGINT UNSIGNED | sí | FK `products`. Se conserva para el inventario futuro (`SaleCompleted`). Nulo solo en líneas `topping`. |
| product_name | VARCHAR(80) | no | Snapshot; en líneas `topping`, el nombre congelado del topping. |
| size_id | BIGINT UNSIGNED | sí | FK `sizes`. Nulo en líneas fijas. |
| size_name | VARCHAR(40) | sí | Snapshot. Nulo en líneas fijas. |
| topping_mode | VARCHAR(10) | sí | `CHECK (topping_mode IS NULL OR topping_mode IN ('none','sweet','healthy','mixed'))`. Nulo en líneas fijas. |
| included_toppings | TINYINT UNSIGNED | no | Default 0. Permitidos según precio vigente. |
| quantity | SMALLINT UNSIGNED | no | Default 1. `CHECK (quantity >= 1)`. Helado: siempre 1 (como el legacy). Fijo: 1–99. |
| unit_price | DECIMAL(10,2) | no | Precio efectivo de la combinación tamaño × modalidad, o del producto fijo, en la sucursal. |
| extras_total | DECIMAL(10,2) | no | Σ de extras de la línea. |
| subtotal | DECIMAL(10,2) | no | (unit_price × quantity) + extras_total. |
| discount_amount | DECIMAL(10,2) | no | Parte prorrateada del descuento de la venta. |
| total | DECIMAL(10,2) | no | `CHECK (total = subtotal - discount_amount)` |
| note | VARCHAR(255) | sí | |
| legacy_id_ext | VARCHAR(64) | sí | `UNIQUE`. `ventas.id_ext` de la fila de origen (P-45; el máximo real es de 22 caracteres). Nulo en ventas nuevas. |
| legacy_checksum | CHAR(64) | sí | SHA-256 de las columnas de origen de la fila, para detectar cambios en una importación incremental. |
| created_at | DATETIME | no | |

`UNIQUE(sale_id, line_number)`; `INDEX(branch_id, created_at)`; `INDEX(product_id)`; `INDEX(size_id)`.

CHECKs de P-42 y P-47 (la importación del historial legacy los cumple):
- `sale_items_kind_check`: `kind IN ('ice_cream','fixed','topping')`.
- `sale_items_product_check` (P-47): `kind = 'topping' OR (product_id IS NOT NULL AND category_id IS NOT NULL)`.
- `sale_items_topping_check` (P-47): `kind <> 'topping' OR (product_id IS NULL AND category_id IS NULL AND size_id IS NULL AND size_name IS NULL AND topping_mode IS NULL AND included_toppings = 0 AND extras_total = 0)`.
- `sale_items_ice_cream_check`: `kind <> 'ice_cream' OR (size_id IS NOT NULL AND size_name IS NOT NULL AND topping_mode IS NOT NULL AND quantity = 1)`.
- `sale_items_fixed_check`: `kind <> 'fixed' OR (size_id IS NULL AND size_name IS NULL AND topping_mode IS NULL AND included_toppings = 0 AND extras_total = 0)`.
- `sale_items_subtotal_check`: `subtotal = unit_price * quantity + extras_total`.

Línea `topping` (P-47): cantidad 1–99, `unit_price` = precio de extra efectivo de la categoría en la sucursal, y **exactamente un** hijo `sale_item_toppings.kind = 'standalone'` con el topping y la categoría (regla entre dos tablas: la garantiza `CompleteSale`). La migración `2026_12_10_000000_add_standalone_topping_lines` solo cambia estructura; su reversión falla mientras existan líneas `topping`.

#### `sale_item_toppings`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| sale_item_id | BIGINT UNSIGNED | no | FK `sale_items` `ON DELETE CASCADE` |
| topping_id | BIGINT UNSIGNED | sí | FK `toppings`. Obligatorio en ventas nuevas y manuales (cada extra cobrado tiene su topping, P-12). Nulo solo en ventas legacy cuyo nombre no se pudo mapear. |
| topping_name | VARCHAR(80) | no | Snapshot |
| topping_category_id | BIGINT UNSIGNED | no | FK `topping_categories`. Categoría con la que se eligió/cobró. |
| kind | VARCHAR(10) | no | `CHECK (kind IN ('included','extra','standalone'))`. `standalone` = el topping de una línea `topping` (P-47); su cantidad es la de la línea. `CHECK (kind <> 'standalone' OR topping_id IS NOT NULL)`. |
| unit_price | DECIMAL(10,2) | no | 0 para incluidos; precio efectivo del extra para extras y sueltos. `CHECK (kind IN ('extra','standalone') OR unit_price = 0)` |
| created_at | DATETIME | no | |

`INDEX(sale_item_id)`; `INDEX(topping_id)` (top toppings e inventario).
La cantidad de extras por categoría es el conteo de filas `kind='extra'`.

#### `print_logs`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| type | VARCHAR(20) | no | `CHECK (type IN ('customer','cash_copy','cash_copy_skipped','reprint','cash_report','manual_pad'))`. `cash_copy_skipped` = copia de caja omitida tras la pausa (P-48). |
| driver | VARCHAR(10) | no | `CHECK (driver IN ('browser','rawbt','qztray','pdf'))` |
| sale_id | BIGINT UNSIGNED | sí | FK `sales` |
| cash_session_id | BIGINT UNSIGNED | sí | FK `cash_sessions` |
| manual_folio_batch_id | BIGINT UNSIGNED | sí | FK `manual_folio_batches`. **Aún no existe** (P-40): se agrega con el módulo de talonarios; hasta entonces el `CHECK` es sobre `sale_id` y `cash_session_id`. |
| user_id | BIGINT UNSIGNED | no | FK `users` |
| created_at | DATETIME | no | |

Exactamente una de las tres referencias es no nula (`CHECK` con suma de `IS NOT NULL` = 1); `INDEX(sale_id)`, `INDEX(cash_session_id)`.

### 3.4 Sitio público

#### `sliders`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| image_path | VARCHAR(255) | no | WebP |
| title | VARCHAR(120) | sí | |
| subtitle | VARCHAR(255) | sí | |
| button_text | VARCHAR(40) | sí | |
| button_url | VARCHAR(255) | sí | `CHECK (button_text IS NULL OR button_url IS NOT NULL)` |
| sort_order | SMALLINT UNSIGNED | no | |
| is_active | BOOLEAN | no | |
| timestamps | | | |

`INDEX(is_active, sort_order)`.

#### `gallery_images`
`id`, `image_path` VARCHAR(255), `caption` VARCHAR(160) NULL, `sort_order`, `is_active`, timestamps. `INDEX(is_active, sort_order)`.

#### `settings` (clave/valor)
| Columna | Tipo | Notas |
|---|---|---|
| key | VARCHAR(64) | PK |
| value | JSON | |
| updated_at | DATETIME | |

Claves iniciales:

| Clave | Default | Uso |
|---|---|---|
| `site.show_prices` | `false` | Toggle global de precios en el sitio. |
| `site.logo_path` | `null` | |
| `site.about` | `""` | Texto "Nosotros". |
| `site.whatsapp` | `null` | |
| `site.social` | `{}` | `{"instagram":…,"facebook":…,"tiktok":…}` |
| `ticket.footer` | `"Gracias por tu preferencia. Vuelve pronto."` | |
| `ticket.legal_text` | `"Este ticket no es un comprobante fiscal"` | |
| `ticket.business_name` | `null` | Razón social opcional. |
| `ticket.tax_id` | `null` | RFC opcional. |
| `pos.discount_max_percent` | `null` | Tope de descuento para staff en % del subtotal; `null` = sin tope. |
| `security.require_admin_two_factor` | `false` | Exigir 2FA a los administradores (AUT-03, P-44). |

Se leen con caché (invalidada al guardar). No se usan para nada que necesite integridad referencial.

### 3.5 Tablas estándar de Laravel
`sessions` (`SESSION_DRIVER=database`; necesaria para invalidar las sesiones de un usuario desactivado), `cache`, `cache_locks`, `password_reset_tokens` (sin uso: no hay recuperación por correo, P-14), `jobs`/`failed_jobs` (no se usan con `QUEUE_CONNECTION=sync`; se crean por defecto), `migrations`.

## 4. Global scope por sucursal

| Modelo | `branch_id` | Global scope `BranchScope` |
|---|---|---|
| CashSession | sí | sí |
| CashMovement | sí | sí |
| CashSessionAdjustment | vía relación | no (se consulta siempre desde CashSession) |
| Sale | sí | sí |
| SaleItem | sí | sí |
| PrintLog | vía relación | no (se consulta siempre desde Sale/CashSession) |
| ManualFolioBatch | sí | no (solo administración) |
| BranchSizePrice, BranchToppingCategoryPrice | sí | no (solo administración; se consulta explícitamente por sucursal) |
| LoginLog, ActivityLog | opcional | no (solo admin) |

El scope filtra por la sucursal activa del contexto actual. Si no hay sucursal activa y no se pidió explícitamente una consulta de administración (`withoutGlobalScope` dentro de un servicio de reportes o de captura manual), **no devuelve filas** (falla cerrado). Además, al crear registros, el trait `BelongsToBranch` asigna `branch_id` desde el contexto y rechaza un `branch_id` distinto; las Actions de administración que escriben en otra sucursal (captura manual, migración) fijan el contexto explícitamente.

## 5. Correspondencia con el legacy

| Legacy | Nuevo |
|---|---|
| `ventas` (1 fila por línea) | `sales` (cabecera) + `sale_items` + `sale_item_toppings` |
| `ventas.folio` texto `001` | `sales.folio_number` + `sales.folio` `PAD-000001` (o `LEG-…`); original en `legacy_folio` |
| `ventas.id_ext` | Eliminado (sin sync). `idempotency_key` cubre el doble envío. |
| `ventas.tipo` | `sale_items.product_id` + `product_name` |
| `ventas.tam` | `sale_items.size_id` + `size_name` |
| `ventas.tipo_top` (`sin/endulzados/sanisimos/combinados`) | `sale_items.topping_mode` (`none/sweet/healthy/mixed`) |
| `ventas.qty_top` | `sale_items.included_toppings` |
| `ventas.toppings`, `qty_extra_*`, `extra_monto` | `sale_item_toppings` + `sale_items.extras_total` |
| `ventas.pago` (`efectivo/tarjeta/combinado`) | `sales.payment_method` (`cash/card/mixed`) |
| `ventas.pago_efectivo/pago_tarjeta` por línea | `sales.cash_amount/card_amount` por venta (suma de líneas) |
| `ventas.descuento_*` por línea | `sales.discount_*` + `sale_items.discount_amount` |
| `ventas.fecha/hora` texto del cliente | `sales.business_date` + `sold_at` |
| `ventas.vendor` texto | `sales.user_id` (usuario inactivo creado por la migración) |
| `config.ultimo_folio` | `branches.last_folio_number` |
| `config.extra_dul/extra_san` | `topping_categories.extra_price` (+ override por sucursal) |
| `tamanos.precio_base` | `size_prices` con `topping_mode='none'` |
| `precios_tam` | `size_prices` |
| `toppings` (duplicados por categoría) | `toppings` + `topping_topping_category` |
| `usuarios` (`admin/user`) | `users` (`admin/staff`) + `branch_user` |
| `logs` | `activity_logs` + `login_logs` (no se migran; ver 6) |
| `sync_queue` | Eliminada |
| — | `branches`, `cash_sessions`, `cash_movements`, `cash_session_adjustments`, `manual_folio_batches`, `print_logs`, `products`, `sliders`, `gallery_images`, `settings` |

## 6. Migración de `buza.db`

Dos comandos, en este orden y con la misma copia: `buza:import-legacy-catalog` (catálogo, §7) y `buza:import-legacy-sales` (ventas, P-45). Los dos copian el archivo a `storage/app/legacy`, lo abren en solo lectura y borran la copia al terminar.

`buza:import-legacy-sales {ruta} [--dry-run] [--force]` (`App\Services\Legacy\LegacySalesImporter`):

1. **Destino**: sucursal `PAD`, `is_legacy = 1`, `cash_session_id` nulo (sin caja; no aparecen en cortes). Todo en una transacción.
2. **Lectura** (`LegacySalesReader`): valida cada fila (id_ext único, importes, fecha y hora `hh:mm a.m./p.m.`, efectivo + tarjeta = total, extras ≤ bruto). Una fila ilegible aborta.
3. **Agrupación**: por (`fecha`, `hora`, `vendor`, `folio`) → una venta; `line_number` = 1..n en el orden de `linea`. `sold_at` = fecha y hora en la zona de la app; `business_date` = `fecha`.
4. **Folios** (`LegacyFolioAssigner`): número válido (1..9 dígitos, ≥ 1) y libre en la serie regular de `PAD` → `folio_number` = número, `folio` = `PAD-%06d`. Si se repite, la venta más antigua lo conserva. Inválidos y repeticiones → `folio_number` NULL, `folio` = `LEG-%06d` (continúa desde el `LEG` más alto). Siempre `legacy_folio` = texto original.
5. **Catálogo** (`LegacySalePlanner`): producto (categoría Helados), tamaño, modalidad (`sin`/`endulzados`/`sanisimos`/`combinados` → `none`/`sweet`/`healthy`/`mixed`) y toppings por nombre normalizado, sin importar si están activos o disponibles en `PAD`. Producto, tamaño o modalidad sin mapear aborta; topping sin mapear → `topping_id` NULL con su nombre congelado. `included_toppings` = `qty_top` (0 en `sin`).
6. **Toppings de cada línea**: el legacy concatenaba incluidos, extras endulzados y extras sanísimos. Si nombres ≥ extras, nombres − extras ≤ `qty_top` y los precios de extra de `config` × cantidades = `extra_monto`, los últimos nombres son extras con su precio; si no, todos `included` a precio 0 y el importe solo en `extras_total` (se reporta). Categoría de un incluido: la única del topping, o la de la modalidad.
7. **Importes tal como se registraron**: `subtotal_línea = total + descuento_monto`, `extras_total = extra_monto`, `unit_price = subtotal − extras`, `discount_amount = descuento_monto`. Venta: sumas de sus líneas; `discount_type` según `descuento_tipo`, `discount_value` y motivo "Importado del sistema anterior". Pago = Σ `pago_efectivo` / Σ `pago_tarjeta` (método según cuál es cero).
8. **Usuarios**: uno por `vendor`, `legacy.<vendor>` (vacío → `legacy.desconocido`), staff inactivo en `PAD`, contraseña aleatoria descartada.
9. **Idempotencia**: cada línea guarda `legacy_id_ext` y `legacy_checksum`. Un grupo ya importado se cuenta y se salta; una fila cambiada o una línea nueva en una venta ya importada se reportan y no se tocan.
10. **Consecutivo**: `last_folio_number` de `PAD` = max(actual, máximo conservado), con la fila bloqueada. Fail-closed: si `PAD` tiene ventas no legacy (no manuales) con número ≤ el máximo conservado, aborta antes de escribir.
11. **Conciliación y reporte**: después de insertar se suman desde la base ventas, neto, efectivo y tarjeta por mes y el número de líneas; si no coinciden con el origen, se revierte todo. El reporte (igual en `--dry-run`) lista conteos, `LEG` con su original, usuarios, sin mapear, extras sin identificar, cambios y la conciliación. Un registro `legacy.sales_imported` por ejecución real.
12. **Limitación**: las líneas descartadas por `INSERT OR IGNORE` en el legacy nunca se guardaron en `buza.db`; no son recuperables.

El origen `legacy` de `cash_sessions` queda sin uso.

La tabla `logs` legacy no se migra (su retención de 12 meses la haría casi irrelevante); se conserva una copia de `buza.db` como archivo de respaldo.

## 7. Datos iniciales (seeders)

- `topping_categories`: sweet (Endulzados, 10.00), healthy (Sanísimos, 15.00). `ToppingCategorySeeder`, obligatorio en todo entorno (también lo ejecuta la importación).
- `sizes` + `size_prices`: Chico (none 75 / sweet 85·2 / healthy 95·2 / mixed 95·2), Grande (none 80 / sweet 105·3 / healthy 115·2 / mixed 115·2).
- `products`: Natural, Sabor, Combinado (en Helados, sin precio).
- `product_categories`: Helados, Panadería, Cafetería, insertadas por la migración (no por un seeder).
- `toppings`: lista legacy sin duplicados (40); los 7 compartidos asociados a ambas categorías (47 filas en el pivote).
- **Regla (P-42): ningún precio nuevo en código ni semillas; los precios se capturan desde la app.** Ningún seeder sobrescribe datos existentes (`firstOrNew`/`exists`, nunca `updateOrCreate` sobre precios). Los precios de Chico y Grande ya sembrados se conservan (la regla no se aplica hacia atrás).
- Tamaños, productos y toppings los crea `CatalogSeeder` (idempotente: no toca lo existente) **solo en local y testing**; en otro entorno no hace nada y avisa. En staging y producción se usa la importación: `php artisan buza:import-legacy-catalog {ruta-de-una-copia-de-buza.db}`, que copia el archivo a `storage/app/legacy`, lo abre en solo lectura, crea o actualiza tamaños, precios base, precios de extra, toppings (fusiona los duplicados "ambos") y productos, borra la copia y reporta lo importado, los toppings fusionados, los posibles duplicados (nombres que solo difieren en una "s" final) y lo que no pudo mapear. Es idempotente, empareja por nombre normalizado (sin acentos, minúsculas) conservando la ortografía existente, reemplaza los precios base por los del legacy (pide confirmación; `--force` la omite) y no toca los overrides por sucursal.
- `branches`: Pádel (`PAD`, slug `padel`, serie manual `PAD-M`, papel 58, orden 1) y Reforma (`REF`, slug `reforma`, serie manual `REF-M`, papel 58, orden 2). `BranchSeeder` es idempotente (busca por código y no toca sucursales existentes); en un servidor se ejecuta una vez con `php artisan db:seed --class=BranchSeeder --force`.
- `settings`: claves de la sección 3.4 con sus defaults.
- `users`: un admin creado por comando de consola (`php artisan buza:create-admin`) con contraseña ingresada interactivamente y email opcional; **no** hay credenciales por defecto en ningún seeder (`DatabaseSeeder` no crea usuarios en ningún entorno).

## Implementación del módulo de caja y POS (2026-12-05)

- Migraciones `2026_12_05_000000..000003`: `settings`, `cash_sessions` + `cash_movements`, `sales` + `sale_items` + `sale_item_toppings`, `cash_session_adjustments`, con los `CHECK` de este documento.
- Migración `2026_12_06_000000`: `print_logs` (tipos, drivers y exactamente una referencia: venta o sesión de caja), sin `manual_folio_batch_id` por ahora.
- Migración `2026_12_11_000000_add_cash_copy_skipped_print_type` (P-48): agrega `cash_copy_skipped` al `CHECK` de `print_logs.type`; solo estructura. Su reversión falla mientras existan filas `cash_copy_skipped`.
- `cash_sessions.open_scope_key` es columna generada `STORED` (`IF(closed_at IS NULL, scope_key, NULL)`) con `UNIQUE`.
- `sales.manual_folio_batch_id` se crea sin FK; la FK llega con la tabla de talonarios.
- `sales.idempotency_key` `CHAR(36)` `UNIQUE` (POS-09).
