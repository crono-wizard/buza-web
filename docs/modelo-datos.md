# Modelo de datos — BUZA web (MariaDB)

> Motor InnoDB, charset `utf8mb4`, collation `utf8mb4_unicode_ci`. Nombres de tablas y columnas en inglés (convención Laravel, plural snake_case).
> Funciones usadas que requieren MariaDB ≥ 10.2: `CHECK` aplicados, columnas generadas `STORED` con índice único, tipo `JSON` (alias de `LONGTEXT` con `JSON_VALID`). Versión exacta de Hostinger: P-04.

## 1. Principios

1. **Tablas compartidas con `branch_id`**, nunca una tabla por sucursal. Los modelos operativos (`cash_sessions`, `sales`, `sale_items`) usan un global scope por sucursal activa.
2. **`id` global autoincremental** como PK técnica; el **folio legible por sucursal** (`CEN-000123`) es un dato aparte con constraint único por sucursal.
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
    branches ||--o{ sales : ""
    cash_sessions ||--o{ sales : ""
    users ||--o{ sales : "user_id / voided_by"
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
        bool is_active
        bool show_on_website
    }
    users {
        bigint id PK
        varchar username UK
        varchar role
        bool is_active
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
        date business_date
        datetime opened_at
        datetime closed_at
        decimal opening_float
        decimal net_total
    }
    sales {
        bigint id PK
        bigint branch_id FK
        bigint cash_session_id FK
        bigint user_id FK
        int folio_number
        varchar folio
        varchar status
        decimal total
        varchar payment_method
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
    }
    login_logs {
        bigint id PK
        bigint user_id FK
        bigint branch_id FK
        varchar event
        varchar ip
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
| code | CHAR(3) | no | Prefijo de folio (`CEN`). `UNIQUE`. `CHECK (code REGEXP '^[A-Z]{3}$')`. Inmutable si tiene ventas (regla de app). |
| name | VARCHAR(100) | no | |
| slug | VARCHAR(120) | no | `UNIQUE`, para el sitio. |
| address | VARCHAR(255) | sí | |
| phone | VARCHAR(20) | sí | |
| whatsapp | VARCHAR(20) | sí | |
| opening_hours | JSON | sí | Ej. `[{"days":"Lun-Vie","from":"12:00","to":"21:00"}]`. |
| map_url | VARCHAR(500) | sí | URL de Google Maps (embed). |
| latitude / longitude | DECIMAL(10,7) | sí | Opcionales. |
| last_folio_number | INT UNSIGNED | no | Default 0. Contador de folio; se incrementa con `SELECT … FOR UPDATE`. |
| sort_order | SMALLINT UNSIGNED | no | Default 0. |
| is_active | BOOLEAN | no | Default 1. |
| show_on_website | BOOLEAN | no | Default 1. |
| timestamps | | | |

Índices: `UNIQUE(code)`, `UNIQUE(slug)`, `INDEX(is_active, sort_order)`.

#### `users`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| name | VARCHAR(100) | no | Nombre visible en ticket ("Atendió"). |
| username | VARCHAR(50) | no | `UNIQUE`, minúsculas (normalizado en app). |
| email | VARCHAR(150) | sí | `UNIQUE`. Requerido para admin si se habilita recuperación por correo (P-14). |
| password | VARCHAR(255) | no | Hash bcrypt. |
| role | VARCHAR(10) | no | `CHECK (role IN ('admin','staff'))`. |
| is_active | BOOLEAN | no | Default 1. |
| must_change_password | BOOLEAN | no | Default 1. |
| two_factor_secret | TEXT | sí | Cifrado (Fortify). |
| two_factor_recovery_codes | TEXT | sí | Cifrado. |
| two_factor_confirmed_at | DATETIME | sí | |
| last_login_at | DATETIME | sí | |
| remember_token | VARCHAR(100) | sí | |
| timestamps | | | |

Índices: `UNIQUE(username)`, `UNIQUE(email)`, `INDEX(role, is_active)`.

#### `branch_user` (pivote)
| Columna | Tipo | Notas |
|---|---|---|
| branch_id | BIGINT UNSIGNED | FK `branches`, `ON DELETE CASCADE` |
| user_id | BIGINT UNSIGNED | FK `users`, `ON DELETE CASCADE` |
| created_at | DATETIME | |

PK compuesta `(branch_id, user_id)`; `INDEX(user_id)`.
Los admin no necesitan filas aquí: en modo Venta pueden elegir cualquier sucursal activa.

#### `login_logs`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| user_id | BIGINT UNSIGNED | sí | FK `users` `ON DELETE SET NULL`. Nulo si el username no existe. |
| username | VARCHAR(50) | no | Lo que se tecleó. |
| branch_id | BIGINT UNSIGNED | sí | FK `branches` `ON DELETE SET NULL`. Sucursal elegida (se actualiza al elegirla). |
| event | VARCHAR(20) | no | `CHECK (event IN ('success','failed','locked','two_factor_failed','logout'))`. |
| ip | VARCHAR(45) | no | IPv4/IPv6. |
| user_agent | VARCHAR(255) | sí | Truncado. |
| created_at | DATETIME | no | |

Índices: `INDEX(user_id, created_at)`, `INDEX(created_at)`, `INDEX(ip, created_at)`.

#### `activity_logs`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| user_id | BIGINT UNSIGNED | sí | FK `users` `ON DELETE SET NULL` |
| branch_id | BIGINT UNSIGNED | sí | FK `branches` `ON DELETE SET NULL` |
| action | VARCHAR(64) | no | Ej. `sale.voided`, `price.override.updated`. |
| subject_type | VARCHAR(100) | sí | Clase/alias del modelo. |
| subject_id | BIGINT UNSIGNED | sí | |
| properties | JSON | sí | Antes/después, motivo, etc. |
| ip | VARCHAR(45) | sí | |
| created_at | DATETIME | no | |

Índices: `INDEX(subject_type, subject_id)`, `INDEX(user_id, created_at)`, `INDEX(branch_id, created_at)`, `INDEX(action, created_at)`.

### 3.2 Catálogo y precios

#### `products` (tipos de helado)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| name | VARCHAR(80) | no | `UNIQUE`. Natural, Sabor, Combinado. |
| slug | VARCHAR(100) | no | `UNIQUE` |
| description | TEXT | sí | Para el sitio. |
| image_path | VARCHAR(255) | sí | WebP. |
| sort_order | SMALLINT UNSIGNED | no | Default 0 |
| is_active | BOOLEAN | no | Disponible en POS. |
| show_on_website | BOOLEAN | no | Default 0. |
| timestamps | | | |

#### `sizes`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| name | VARCHAR(40) | no | `UNIQUE` |
| sort_order | SMALLINT UNSIGNED | no | |
| is_active | BOOLEAN | no | |
| timestamps | | | |

#### `size_prices` (matriz de precio base)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| size_id | BIGINT UNSIGNED | no | FK `sizes` `ON DELETE CASCADE` |
| topping_mode | VARCHAR(10) | no | `CHECK (topping_mode IN ('none','sweet','healthy','mixed'))` |
| price | DECIMAL(10,2) | no | `CHECK (price >= 0)` |
| included_toppings | TINYINT UNSIGNED | no | `CHECK (topping_mode <> 'none' OR included_toppings = 0)` |
| timestamps | | | |

`UNIQUE(size_id, topping_mode)`. Cada tamaño tiene exactamente 4 filas (garantizado por la Action que crea el tamaño).
Reemplaza a `tamanos.precio_base` (modo `none`) y `precios_tam` (los otros tres).

#### `branch_size_prices` (override por sucursal)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| branch_id | BIGINT UNSIGNED | no | FK `branches` `ON DELETE CASCADE` |
| size_price_id | BIGINT UNSIGNED | no | FK `size_prices` `ON DELETE CASCADE` |
| price | DECIMAL(10,2) | no | `CHECK (price >= 0)` |
| timestamps | | | |

`UNIQUE(branch_id, size_price_id)`. La ausencia de fila significa "usa el precio base". "Aplicar precio base a todas" = `DELETE` de las filas correspondientes. Override de incluidos: P-06 (si se aprueba, se agrega `included_toppings NULL`).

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
| business_date | DATE | no | Día de negocio. |
| opened_by | BIGINT UNSIGNED | no | FK `users` |
| opened_at | DATETIME | no | |
| opening_float | DECIMAL(10,2) | no | Fondo inicial. `CHECK (opening_float >= 0)`. |
| closed_by | BIGINT UNSIGNED | sí | FK `users` |
| closed_at | DATETIME | sí | |
| sales_count | INT UNSIGNED | sí | Ventas completadas (folios). Se llenan al cerrar. |
| items_count | INT UNSIGNED | sí | Helados (Σ quantity). |
| voided_count | INT UNSIGNED | sí | |
| gross_total | DECIMAL(12,2) | sí | Σ subtotal. |
| discount_total | DECIMAL(12,2) | sí | |
| net_total | DECIMAL(12,2) | sí | |
| extras_total | DECIMAL(12,2) | sí | |
| cash_total | DECIMAL(12,2) | sí | |
| card_total | DECIMAL(12,2) | sí | |
| expected_cash | DECIMAL(12,2) | sí | opening_float + cash_total. |
| counted_cash | DECIMAL(12,2) | sí | Arqueo opcional (P-09). |
| cash_difference | DECIMAL(12,2) | sí | counted − expected. |
| summary | JSON | sí | Desglose congelado al cierre: por producto, tamaño, modalidad, topping, descuentos por tipo (`percent`/`amount`: conteo y monto), anuladas. |
| notes | VARCHAR(500) | sí | |
| timestamps | | | |

Constraints e índices:
- `UNIQUE(open_scope_key)` → **impide dos sesiones abiertas con la misma clave** (hoy: misma sucursal). Las sesiones cerradas tienen `NULL` y no chocan.
- `UNIQUE(scope_key, business_date)` → una sesión por alcance por día (regla actual). Si en el futuro se permiten varios turnos por día, la regla incluiría el turno en `scope_key` (sin migración).
- `CHECK (closed_at IS NULL OR closed_at >= opened_at)`.
- `CHECK ((closed_at IS NULL) = (closed_by IS NULL))`.
- `INDEX(branch_id, business_date)`.

Cambio a "por cajero": solo se cambia la implementación de `CashSessionScope` (ver arquitectura); la tabla, constraints y datos existentes siguen siendo válidos.

#### `sales` (cabecera)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK global |
| branch_id | BIGINT UNSIGNED | no | FK `branches` |
| cash_session_id | BIGINT UNSIGNED | no | FK `cash_sessions` |
| user_id | BIGINT UNSIGNED | no | FK `users` (quien vendió) |
| folio_number | INT UNSIGNED | no | Consecutivo por sucursal. |
| folio | VARCHAR(16) | no | `CEN-000123` (code + `-` + 6 dígitos). Guardado para búsquedas y para no depender de que el código no cambie. |
| business_date | DATE | no | Copiado de la sesión. |
| sold_at | DATETIME | no | Hora del servidor. |
| items_count | SMALLINT UNSIGNED | no | |
| subtotal | DECIMAL(10,2) | no | Σ subtotal de líneas. |
| discount_type | VARCHAR(10) | no | `CHECK (discount_type IN ('none','percent','amount'))`. |
| discount_value | DECIMAL(10,2) | no | Valor capturado (porcentaje o pesos). Default 0. |
| discount_total | DECIMAL(10,2) | no | En pesos enteros por regla. |
| discount_reason | VARCHAR(255) | sí | P-05. |
| total | DECIMAL(10,2) | no | |
| payment_method | VARCHAR(10) | no | `CHECK (payment_method IN ('cash','card','mixed'))`. |
| cash_amount | DECIMAL(10,2) | no | |
| card_amount | DECIMAL(10,2) | no | |
| cash_received | DECIMAL(10,2) | sí | Opcional, para calcular cambio. |
| status | VARCHAR(10) | no | `CHECK (status IN ('completed','voided'))`. Default `completed`. |
| voided_at | DATETIME | sí | |
| voided_by | BIGINT UNSIGNED | sí | FK `users` |
| void_reason | VARCHAR(255) | sí | |
| idempotency_key | CHAR(36) | no | UUID generado al abrir el formulario de orden. `UNIQUE`. |
| legacy_folio | VARCHAR(20) | sí | Solo para datos migrados (P-02). |
| timestamps | | | |

Constraints:
- `UNIQUE(branch_id, folio_number)` y `UNIQUE(folio)`.
- `UNIQUE(idempotency_key)`.
- `CHECK (subtotal >= 0 AND discount_total >= 0 AND discount_total <= subtotal)`.
- `CHECK (total = subtotal - discount_total)`.
- `CHECK (cash_amount >= 0 AND card_amount >= 0 AND cash_amount + card_amount = total)`.
- `CHECK (payment_method <> 'cash' OR card_amount = 0)`, `CHECK (payment_method <> 'card' OR cash_amount = 0)`.
- `CHECK (status <> 'voided' OR (voided_at IS NOT NULL AND voided_by IS NOT NULL AND void_reason IS NOT NULL))`.

Índices: `INDEX(branch_id, business_date, status)` (reportes diarios), `INDEX(cash_session_id, status)`, `INDEX(user_id, sold_at)`, `INDEX(business_date)` (reporte total).

Asignación de folio (dentro de la transacción de la venta):
```sql
SELECT last_folio_number FROM branches WHERE id = ? FOR UPDATE;
UPDATE branches SET last_folio_number = last_folio_number + 1 WHERE id = ?;
-- folio_number = valor + 1; folio = CONCAT(code, '-', LPAD(folio_number, 6, '0'))
```
Si la transacción falla, el contador no avanza (no hay huecos por errores; sí puede haber huecos visibles por anulaciones, que es lo esperado).

#### `sale_items` (líneas)
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| sale_id | BIGINT UNSIGNED | no | FK `sales` `ON DELETE CASCADE` |
| branch_id | BIGINT UNSIGNED | no | FK `branches`. Desnormalizado de la venta para reportes y para el futuro listener de inventario. |
| line_number | TINYINT UNSIGNED | no | 1..n |
| product_id | BIGINT UNSIGNED | no | FK `products` |
| product_name | VARCHAR(80) | no | Snapshot |
| size_id | BIGINT UNSIGNED | no | FK `sizes` |
| size_name | VARCHAR(40) | no | Snapshot |
| topping_mode | VARCHAR(10) | no | `CHECK (topping_mode IN ('none','sweet','healthy','mixed'))` |
| included_toppings | TINYINT UNSIGNED | no | Permitidos según precio vigente. |
| quantity | SMALLINT UNSIGNED | no | Default 1. `CHECK (quantity >= 1)`. El POS inicial siempre usa 1 (como el legacy). |
| unit_price | DECIMAL(10,2) | no | Precio efectivo de la combinación tamaño × modalidad en la sucursal. |
| extras_total | DECIMAL(10,2) | no | Σ de extras de la línea (por unidad × quantity). |
| subtotal | DECIMAL(10,2) | no | (unit_price × quantity) + extras_total. |
| discount_amount | DECIMAL(10,2) | no | Parte prorrateada del descuento de la venta. |
| total | DECIMAL(10,2) | no | `CHECK (total = subtotal - discount_amount)` |
| note | VARCHAR(255) | sí | |
| created_at | DATETIME | no | |

`UNIQUE(sale_id, line_number)`; `INDEX(branch_id, created_at)`; `INDEX(product_id)`; `INDEX(size_id)`.

#### `sale_item_toppings`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| sale_item_id | BIGINT UNSIGNED | no | FK `sale_items` `ON DELETE CASCADE` |
| topping_id | BIGINT UNSIGNED | sí | FK `toppings`. Nulo solo si se cobra un extra sin especificar (si P-12 se resuelve "no obligar"). |
| topping_name | VARCHAR(80) | sí | Snapshot |
| topping_category_id | BIGINT UNSIGNED | no | FK `topping_categories`. Categoría con la que se eligió/cobró. |
| kind | VARCHAR(10) | no | `CHECK (kind IN ('included','extra'))` |
| unit_price | DECIMAL(10,2) | no | 0 para incluidos; precio efectivo del extra para extras. `CHECK (kind = 'extra' OR unit_price = 0)` |
| created_at | DATETIME | no | |

`INDEX(sale_item_id)`; `INDEX(topping_id)` (top toppings e inventario).
Reemplaza los campos legacy `toppings` (texto), `qty_extra_dul`, `qty_extra_san` y `extra_monto`: la cantidad de extras por categoría es el conteo de filas `kind='extra'`.

#### `print_logs`
| Columna | Tipo | Nulo | Notas |
|---|---|---|---|
| id | BIGINT UNSIGNED | no | PK |
| type | VARCHAR(20) | no | `CHECK (type IN ('customer','cash_copy','reprint','cash_report'))` |
| sale_id | BIGINT UNSIGNED | sí | FK `sales` |
| cash_session_id | BIGINT UNSIGNED | sí | FK `cash_sessions` |
| user_id | BIGINT UNSIGNED | no | FK `users` |
| created_at | DATETIME | no | |

`CHECK ((sale_id IS NOT NULL) <> (cash_session_id IS NOT NULL))`; `INDEX(sale_id)`, `INDEX(cash_session_id)`.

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

Claves iniciales: `site.show_prices` (bool), `site.logo_path`, `site.about` (texto), `site.whatsapp`, `site.social` (`{"instagram":…,"facebook":…,"tiktok":…}`), `ticket.footer`, `ticket.legal` (P-18), `pos.discount_max_percent_staff` (P-05).
Se leen con caché (invalidada al guardar). No se usan para nada que necesite integridad referencial.

### 3.5 Tablas estándar de Laravel
`sessions` (driver `database`), `cache`, `cache_locks`, `password_reset_tokens`, `jobs`/`failed_jobs` (solo si se llega a usar cola `database` procesada por el scheduler; por defecto `QUEUE_CONNECTION=sync`), `migrations`.

## 4. Global scope por sucursal

| Modelo | `branch_id` | Global scope `BranchScope` |
|---|---|---|
| CashSession | sí | sí |
| Sale | sí | sí |
| SaleItem | sí | sí |
| PrintLog | vía relación | no (se consulta siempre desde Sale/CashSession) |
| BranchSizePrice, BranchToppingCategoryPrice | sí | no (solo administración; se consulta explícitamente por sucursal) |
| LoginLog, ActivityLog | opcional | no (solo admin) |

El scope filtra por la sucursal activa del contexto actual. Si no hay sucursal activa y no se pidió explícitamente una consulta de administración (`withoutGlobalScope` dentro de un servicio de reportes), **no devuelve filas** (falla cerrado). Además, al crear registros, el trait `BelongsToBranch` asigna `branch_id` desde el contexto y rechaza un `branch_id` distinto.

## 5. Correspondencia con el legacy

| Legacy | Nuevo |
|---|---|
| `ventas` (1 fila por línea) | `sales` (cabecera) + `sale_items` + `sale_item_toppings` |
| `ventas.folio` texto `001` | `sales.folio_number` + `sales.folio` `CEN-000001` |
| `ventas.id_ext` | Eliminado (sin sync). `idempotency_key` cubre el doble envío. |
| `ventas.tipo` | `sale_items.product_id` + `product_name` |
| `ventas.tam` | `sale_items.size_id` + `size_name` |
| `ventas.tipo_top` (`sin/endulzados/sanisimos/combinados`) | `sale_items.topping_mode` (`none/sweet/healthy/mixed`) |
| `ventas.qty_top` | `sale_items.included_toppings` |
| `ventas.toppings`, `qty_extra_*`, `extra_monto` | `sale_item_toppings` + `sale_items.extras_total` |
| `ventas.pago` (`efectivo/tarjeta/combinado`) | `sales.payment_method` (`cash/card/mixed`) |
| `ventas.pago_efectivo/pago_tarjeta` por línea | `sales.cash_amount/card_amount` por venta (sin prorrateo) |
| `ventas.descuento_*` por línea | `sales.discount_*` + `sale_items.discount_amount` |
| `ventas.fecha/hora` texto del cliente | `sales.business_date` + `sold_at` del servidor |
| `ventas.vendor` texto | `sales.user_id` |
| `config.ultimo_folio` | `branches.last_folio_number` |
| `config.extra_dul/extra_san` | `topping_categories.extra_price` (+ override por sucursal) |
| `tamanos.precio_base` | `size_prices` con `topping_mode='none'` |
| `precios_tam` | `size_prices` |
| `toppings` (duplicados por categoría) | `toppings` + `topping_topping_category` |
| `usuarios` (`admin/user`) | `users` (`admin/staff`) + `branch_user` |
| `logs` | `activity_logs` + `login_logs` |
| `sync_queue` | Eliminada |
| — | `branches`, `cash_sessions`, `print_logs`, `products`, `sliders`, `gallery_images`, `settings` |

## 6. Datos iniciales (seeders)

- `topping_categories`: sweet (Endulzados, 10.00), healthy (Sanísimos, 15.00).
- `sizes` + `size_prices`: Chico (none 75 / sweet 85·2 / healthy 95·2 / mixed 95·2), Grande (none 80 / sweet 105·3 / healthy 115·2 / mixed 115·2).
- `products`: Natural, Sabor, Combinado.
- `toppings`: lista legacy sin duplicados; los 7 compartidos asociados a ambas categorías.
- `branches`: sucursal inicial (código P-08).
- `users`: un admin creado por comando de consola (`php artisan buza:create-admin`) con contraseña ingresada interactivamente; **no** hay credenciales por defecto en seeders de producción.
