# Arquitectura — BUZA web

> Complementa `docs/requisitos.md` (qué) y `docs/modelo-datos.md` (datos). Aquí: cómo se organiza el código, cómo se enrutan los dominios, quién puede hacer qué y cómo se despliega.

## 1. Visión general

```mermaid
flowchart LR
    V[Visitante] -->|HTTPS| S[buza.click]
    E[Staff / Admin] -->|HTTPS| G[gestion.buza.click]
    S --> L[Laravel 12 - un solo proyecto]
    G --> L
    L --> DB[(MariaDB)]
    L --> FS[storage/app/public<br/>imágenes WebP]
    C[Cron Hostinger<br/>cada minuto] -->|schedule:run| L
    E -.->|window.print / QZ Tray P-01| P[Impresora térmica]
```

- Monolito Laravel 12 (PHP 8.3), vistas Blade, assets con Vite. Interactividad del POS con Alpine.js (propuesta; ligero, sin build en servidor).
- Sin API pública ni SPA: formularios y peticiones `fetch` a rutas web con CSRF.
- Todo síncrono: eventos y listeners corren en la misma petición (`QUEUE_CONNECTION=sync`). Las tareas periódicas van en el scheduler disparado por cron.

## 2. Capas y responsabilidades

| Capa | Ubicación | Responsabilidad | No hace |
|---|---|---|---|
| Rutas | `routes/site.php`, `routes/gestion.php` | Dominio, middleware, nombre de ruta. | Lógica. |
| Middleware | `app/Http/Middleware` | Contexto (sucursal activa, modo), 2FA obligatorio, cambio de contraseña, cabeceras, `noindex`. | Reglas de negocio. |
| FormRequest | `app/Http/Requests` | Validación de entrada y `authorize()` básico. | Cálculos. |
| Controlador | `app/Http/Controllers` | Orquesta: recibe request validado → llama Action/Service → devuelve vista/redirect. Delgado. | Consultas complejas, reglas. |
| Action | `app/Actions` | Un caso de uso con efecto (crear venta, abrir caja). Un método público `handle()`. Maneja transacción y dispara eventos. | Presentación. |
| Service | `app/Services` | Lógica reutilizable sin estado de request (cálculo de precios, prorrateo, folios, resumen de caja, reportes). | Acceso a request/sesión. |
| Modelo | `app/Models` | Eloquent: relaciones, casts, scopes, accessors. Es el repositorio. | Reglas de negocio de varios modelos. |
| Policy | `app/Policies` | Autorización por modelo. | Validación de datos. |
| Evento / Listener | `app/Events`, `app/Listeners` | Puntos de extensión (inventario futuro). | — |
| Vista | `resources/views` | Presentación en español. | Consultas. |

Sin capa Repository: Eloquent cumple ese rol. Se justificaría solo si una consulta compleja se repite en varios servicios; antes de crearla se usa un *query scope* del modelo.

## 3. Estructura de carpetas

```
app/
  Actions/
    Auth/            SelectActiveBranch, SwitchToSaleMode, SwitchToAdminMode
    Branches/        CreateBranch, UpdateBranch
    Users/           CreateUser, UpdateUser, ResetUserPassword, ResetUserTwoFactor, ToggleUserActive
    Catalog/         CreateSize, UpdateSize, CreateTopping, UpdateTopping, CreateProduct, UpdateProduct
    Pricing/         UpdateBasePrices, SetBranchOverride, ApplyBasePriceToAllBranches
    CashSessions/    OpenCashSession, CloseCashSession, ReopenCashSession
    Sales/           CompleteSale, VoidSale, RecordPrint
    Site/            StoreSlider, UpdateSlider, StoreGalleryImage, UpdateSiteSettings
  Data/              Objetos de entrada/salida inmutables (readonly): OrderLineInput, OrderInput, CalculatedLine, CalculatedOrder
  Enums/             Role, AppMode, ToppingMode, PaymentMethod, DiscountType, SaleStatus, PrintType, LoginEvent
  Events/            SaleCompleted, SaleVoided, CashSessionOpened, CashSessionClosed
  Listeners/         (vacío al inicio; futuro: DecrementStockOnSaleCompleted, RestoreStockOnSaleVoided)
  Http/
    Controllers/
      Site/          HomeController, ProductController, BranchController, GalleryController, AboutController, RobotsController
      Gestion/
        Auth/        BranchSelectionController, ModeController, ForcedPasswordChangeController
        Pos/         PosController, SaleController, TicketController, CashSessionController
        Admin/       DashboardController, ReportController, BranchController, UserController,
                     ProductController, SizeController, ToppingController, PriceController,
                     BranchPriceController, SliderController, GalleryController, SiteSettingsController,
                     LoginLogController, ActivityLogController, CashSessionAdminController
    Middleware/      EnsureActiveBranch, EnsureMode, RequireTwoFactorForAdmins, EnsurePasswordChanged,
                     NoIndex, SecurityHeaders
    Requests/        Por caso de uso (StoreSaleRequest, OpenCashSessionRequest, …)
  Models/
    Concerns/        BelongsToBranch (trait: scope + asignación de branch_id)
    Scopes/          BranchScope
  Policies/          SalePolicy, CashSessionPolicy, BranchPolicy, UserPolicy, …
  Services/
    Branches/        BranchContext (sucursal activa + modo; singleton por request)
    Pricing/         PriceResolver, OrderCalculator, DiscountAllocator
    Sales/           FolioGenerator
    CashSessions/    CashSessionScope (interfaz), PerBranchDailyScope, PerCashierDailyScope, CashSessionSummaryBuilder
    Reports/         RevenueReport, ProductMixReport
    Images/          ImageProcessor
    Audit/           ActivityLogger, LoginLogger
  Providers/         AppServiceProvider (bindings: CashSessionScope, BranchContext), FortifyServiceProvider
bootstrap/app.php    Registro de rutas por dominio y middleware
config/buza.php      Dominios, regla de caja, límites de descuento, tamaños de imagen
database/
  migrations/  seeders/  factories/
resources/
  css/app.css
  js/app.js, js/pos.js (Alpine: estado de la orden y vista previa)
  views/
    layouts/         site.blade.php, gestion.blade.php, ticket.blade.php
    components/      Componentes Blade reutilizables
    site/            home, products, branches, gallery, about
    gestion/
      auth/          login, two-factor-challenge, two-factor-setup, select-branch, change-password
      pos/           index, partials/
      cash/          current, history, show
      sales/         index, show
      admin/         dashboard, reports/, branches/, users/, catalog/, prices/, site/, logs/
    tickets/         customer, cash-copy, cash-report
routes/  site.php, gestion.php, console.php
tests/
  Unit/              Services y Enums (precios, descuentos, prorrateo, folios)
  Feature/           Auth/, Pos/, Cash/, Admin/, Site/
```

Regla: un archivo = una responsabilidad. Si un controlador pasa de ~150 líneas o un Action de ~80, se divide.

## 4. Dominios y enrutamiento

Un solo proyecto, rutas agrupadas por dominio en `bootstrap/app.php`:

```php
->withRouting(
    using: function () {
        Route::middleware('web')
            ->domain(config('buza.domains.gestion'))
            ->group(base_path('routes/gestion.php'));

        Route::middleware('web')
            ->domain(config('buza.domains.site'))
            ->group(base_path('routes/site.php'));
    },
    commands: __DIR__.'/../routes/console.php',
)
```

| Entorno | Sitio (`SITE_DOMAIN`) | Gestión (`GESTION_DOMAIN`) |
|---|---|---|
| Local (WSL) | `buza.localhost` | `gestion.buza.localhost` (los navegadores resuelven `*.localhost` a 127.0.0.1) |
| Staging | `dev.buza.click` | P-03 (propuesta `gestion-dev.buza.click`) |
| Producción | `buza.click` | `gestion.buza.click` |

- La cookie de sesión se limita a `GESTION_DOMAIN` (`SESSION_DOMAIN`); el sitio público no necesita sesión de usuario.
- `www.buza.click` redirige 301 a `buza.click` (en `.htaccess` o ruta).
- El sitio nunca genera URLs al dominio de gestión.
- URLs en español (lo ve el usuario), nombres de ruta en inglés: `Route::get('/caja/abrir', …)->name('cash-sessions.create')`.

### 4.1 Rutas del sitio (`routes/site.php`)

| Método | URL | Nombre | Descripción |
|---|---|---|---|
| GET | `/` | `site.home` | Sliders, productos destacados, sucursales. |
| GET | `/productos` | `site.products` | Productos con `show_on_website`; precios si `site.show_prices`. |
| GET | `/galeria` | `site.gallery` | |
| GET | `/sucursales` | `site.branches.index` | Sucursales con `show_on_website`. |
| GET | `/sucursales/{branch:slug}` | `site.branches.show` | Dirección, horario, mapa, teléfono, WhatsApp. |
| GET | `/nosotros` | `site.about` | |
| GET | `/robots.txt` | `site.robots` | Producción: permite todo + sitemap. Staging: `Disallow: /`. |
| GET | `/sitemap.xml` | `site.sitemap` | |

### 4.2 Rutas de gestión (`routes/gestion.php`)

Middleware común a todo el dominio: `NoIndex`, `SecurityHeaders`.

**Autenticación** (Fortify con vistas Blade propias)

| Método | URL | Nombre | Middleware |
|---|---|---|---|
| GET/POST | `/login` | `login` | `guest`, throttle `login` |
| POST | `/logout` | `logout` | `auth` |
| GET/POST | `/two-factor-challenge` | `two-factor.login` | `guest`, throttle `two-factor` |
| GET | `/seguridad/2fa` | `two-factor.setup` | `auth` |
| POST/DELETE | `/user/two-factor-authentication`, `/user/confirmed-two-factor-authentication` | (Fortify) | `auth`, `password.confirm` |
| GET/PUT | `/contrasena` | `password.change` | `auth` |
| GET/POST | `/sucursal` | `branch.select` | `auth`, `2fa`, `password.changed` |
| POST | `/modo/venta` | `mode.sale` | `auth`, `role:admin` |
| POST | `/modo/administracion` | `mode.admin` | `auth`, `role:admin` |
| GET | `/robots.txt` | `gestion.robots` | `Disallow: /` |

Grupo base de la app: `auth`, `2fa` (RequireTwoFactorForAdmins), `password.changed` (EnsurePasswordChanged).

**Operación** — grupo + `branch.active`, `mode:sale`

| Método | URL | Nombre |
|---|---|---|
| GET | `/` | `pos.index` (redirige a abrir caja si no hay sesión) |
| POST | `/ventas` | `sales.store` |
| GET | `/ventas` | `sales.index` (de la sesión abierta / del día) |
| GET | `/ventas/{sale}` | `sales.show` |
| GET | `/ventas/{sale}/ticket` | `sales.ticket` (`?tipo=cliente|caja|reimpresion`) |
| POST | `/ventas/{sale}/impresiones` | `sales.prints.store` |
| POST | `/ventas/{sale}/anular` | `sales.void` |
| GET | `/caja` | `cash-sessions.current` |
| GET/POST | `/caja/abrir` | `cash-sessions.create` / `.store` |
| GET/POST | `/caja/cerrar` | `cash-sessions.close` / `.close.store` |
| GET | `/caja/historial` | `cash-sessions.index` |
| GET | `/caja/{cashSession}` | `cash-sessions.show` |
| GET | `/caja/{cashSession}/imprimir` | `cash-sessions.print` |

**Administración** — grupo + `role:admin`, `mode:admin`, prefijo `/admin`, nombres `admin.*`

| URL | Recurso |
|---|---|
| `/admin` | Dashboard: ingresos por día, por sucursal o total. |
| `/admin/reportes/ingresos`, `/admin/reportes/productos` | Reportes (filtros sucursal / rango). |
| `/admin/cajas`, `/admin/cajas/{cashSession}`, `POST /admin/cajas/{cashSession}/reabrir` | Sesiones de todas las sucursales. |
| `/admin/ventas`, `POST /admin/ventas/{sale}/anular` | Ventas de todas las sucursales. |
| `/admin/sucursales` | Resource (sin destroy). |
| `/admin/usuarios` + `POST {user}/reset-password`, `POST {user}/reset-2fa`, `PATCH {user}/estado` | Usuarios. |
| `/admin/productos`, `/admin/tamanos`, `/admin/toppings` | Catálogo (sin destroy; desactivar). |
| `GET/PUT /admin/precios` | Matriz base (tamaño × modalidad, extras). |
| `GET/PUT /admin/precios/sucursales/{branch}` | Overrides de una sucursal. |
| `POST /admin/precios/aplicar-base` | Aplicar precio base a todas (alcance: una combinación o todo). |
| `/admin/sitio/sliders`, `/admin/sitio/galeria` | Resource con reordenamiento. |
| `GET/PUT /admin/sitio/ajustes` | Logo, redes, WhatsApp, Nosotros, mostrar precios. |
| `/admin/bitacora/accesos`, `/admin/bitacora/actividad` | Solo lectura con filtros. |

## 5. Contexto de sucursal y modos

`BranchContext` (singleton por request, registrado en `AppServiceProvider`) expone:
- `branch(): ?Branch` — sucursal activa.
- `mode(): AppMode` — `Admin` | `Sale`.
- `set(Branch $branch, AppMode $mode)` / `clear()`.

Se persiste en la sesión (`active_branch_id`, `app_mode`) y se hidrata en el middleware `EnsureActiveBranch`, que además **revalida en cada request** que el usuario siga teniendo acceso a esa sucursal y que esté activa.

Reglas:
- **Staff**: modo siempre `Sale`. La sucursal activa debe estar en `branch_user`. Cambiar de sucursal = volver a `/sucursal` (solo si tiene varias).
- **Admin**: entra en `Admin` sin sucursal. En `Sale` elige cualquier sucursal activa. Al volver a `Admin` se limpia la sucursal.
- `BranchScope` usa `BranchContext`. Sin sucursal activa: `whereRaw('1 = 0')` (falla cerrado). Los servicios de reportes de administración usan `withoutGlobalScope(BranchScope::class)` de forma explícita y aplican su propio filtro de sucursal.
- `BelongsToBranch` asigna `branch_id` al crear y lanza excepción si se intenta escribir en una sucursal distinta de la activa.

## 6. Roles y permisos

Dos roles en `users.role` (enum `Role`). Autorización con Gates/Policies; sin paquete de permisos (YAGNI).

| Capacidad | Staff | Admin (modo Venta) | Admin (modo Administración) |
|---|---|---|---|
| Iniciar sesión | sí | sí (2FA obligatorio) | sí (2FA obligatorio) |
| Elegir sucursal | solo asignadas | cualquier activa | — |
| Vender en sucursal activa | sí | sí | no |
| Aplicar descuento | sí (con límite, P-05) | sí | — |
| Abrir / cerrar caja de sucursal activa | sí | sí | — |
| Reabrir caja cerrada | no | no | sí |
| Ver ventas / cortes | sucursal activa | sucursal activa | todas |
| Reimprimir ticket | sucursal activa | sucursal activa | todas |
| Anular venta | sesión abierta (P-10) | sí | sí |
| Reportes / dashboard | no | no | sí |
| Sucursales, usuarios | no | no | sí |
| Catálogo y precios | no (solo lectura en POS) | no | sí |
| Sitio público | no | no | sí |
| Bitácoras | no | no | sí |

Middleware de rol (`role:admin`) para grupos de rutas; Policies para cada modelo (p. ej. `SalePolicy::void` verifica rol, sucursal y estado de la sesión).

## 7. Flujos clave

### 7.1 Completar una venta

```mermaid
sequenceDiagram
    participant UI as POS (Alpine)
    participant C as SaleController
    participant R as StoreSaleRequest
    participant A as CompleteSale
    participant Calc as OrderCalculator
    participant F as FolioGenerator
    participant DB as MariaDB
    UI->>C: POST /ventas (líneas, descuento, pago, idempotency_key)
    C->>R: validar (ids existen y activos, límites de toppings, pago)
    C->>A: handle(OrderInput, user, BranchContext)
    A->>DB: BEGIN
    A->>DB: sesión de caja abierta (CashSessionScope) FOR UPDATE
    A->>Calc: calcular con PriceResolver (precios efectivos de la sucursal)
    Calc-->>A: CalculatedOrder (subtotales, descuento prorrateado, totales)
    A->>F: next(branch) [SELECT ... FOR UPDATE]
    A->>DB: INSERT sales, sale_items, sale_item_toppings
    A->>DB: COMMIT
    A-->>A: event(SaleCompleted)
    C-->>UI: redirect a ticket (tipo=cliente)
    UI->>UI: window.print() y luego ofrecer copia de caja
```

- El cliente solo envía **identificadores y cantidades**; todos los importes se recalculan en servidor.
- Si `idempotency_key` ya existe, se devuelve la venta existente (no se duplica).
- `SaleCompleted` lleva el `Sale` con líneas y toppings cargados; se despacha **después del commit** (`ShouldDispatchAfterCommit`).

### 7.2 Reglas de cálculo (`OrderCalculator`, `DiscountAllocator`)
1. `unit_price` = override de sucursal o base (`PriceResolver`).
2. Extras: cada topping `kind=extra` cobra el precio efectivo de su categoría.
3. `subtotal_línea = unit_price × quantity + extras`.
4. Descuento total: porcentaje → `round(subtotal × pct / 100)`; monto → `round(min(valor, subtotal))`. Redondeo a pesos, `PHP_ROUND_HALF_UP` (igual que `Math.round` del legacy para positivos).
5. Prorrateo: `round(subtotal_línea / subtotal × descuento)` por línea; residuo a la última línea.
6. Pago: `cash` → todo efectivo; `card` → todo tarjeta; `mixed` → valores capturados, deben sumar exactamente el total.

Estas funciones son puras (sin BD) y tienen pruebas unitarias con los casos del legacy.

### 7.3 Sesión de caja y regla de alcance

```php
interface CashSessionScope
{
    public function key(Branch $branch, User $user): string;   // valor de scope_key
    public function businessDate(CarbonImmutable $now): CarbonImmutable;
}
```

- `PerBranchDailyScope` (vigente): `branch:{id}`.
- `PerCashierDailyScope` (futura): `branch:{id}:user:{id}`.
- Se elige en `config/buza.php` (`cash_session.scope`) y se enlaza en `AppServiceProvider`. Cambiar la regla = cambiar la configuración; las constraints `UNIQUE(open_scope_key)` y `UNIQUE(scope_key, business_date)` siguen siendo válidas.
- `OpenCashSession` captura el `QueryException` de clave duplicada y lo traduce a un mensaje ("Ya hay una caja abierta en esta sucursal").
- `CloseCashSession` usa `CashSessionSummaryBuilder` para congelar totales y `summary` JSON, y dispara `CashSessionClosed`.

### 7.4 Inventario futuro
Sin cambios de esquema en ventas: se agregan tablas de stock y listeners `DecrementStockOnSaleCompleted` / `RestoreStockOnSaleVoided`, que leen `sale_items` (producto, tamaño, cantidad, sucursal) y `sale_item_toppings`.

## 8. Impresión de tickets

- Vistas Blade en `resources/views/tickets/*` con layout `ticket.blade.php` y CSS `@page { size: <ancho> auto; margin: 0 }`; el ancho (58/80 mm) viene de configuración (P-01).
- Ruta `sales.ticket` renderiza el ticket y ejecuta `window.print()` en `onload`; al terminar (`afterprint`) pregunta en la misma página si imprimir la copia de caja (sin `confirm()` nativo: botón visible) y registra cada impresión con `POST sales.prints.store`.
- Reimpresión: misma vista con `tipo=reimpresion` (leyenda "REIMPRESIÓN").
- Si se adopta QZ Tray (P-01), solo cambia la capa JS de envío; las vistas generan el mismo contenido (o comandos ESC/POS desde un servicio `TicketFormatter`).

## 9. Imágenes del sitio

- `ImageProcessor` con `intervention/image` v3 (driver GD, disponible en Hostinger; Imagick si existe).
- Al subir: validar `image|mimes:jpg,jpeg,png,webp|max:8192`, orientar por EXIF, redimensionar sin ampliar (sliders 1920 px de ancho, galería 1600 px, productos 1000 px, miniatura 400 px), convertir a WebP calidad ~80, nombre aleatorio, guardar en disco `public` (`storage/app/public/site/...`).
- Al reemplazar o eliminar, borrar los archivos anteriores.

## 10. Seguridad (implementación)

| Requisito | Implementación |
|---|---|
| Login, rate limit, bloqueo | Laravel Fortify. `RateLimiter::for('login')`: 5/min por `username|ip` + 20/min por IP. Bloqueo de 15 min registrando evento `locked`. |
| 2FA admin | Fortify TOTP + códigos de recuperación. Middleware `RequireTwoFactorForAdmins` redirige a `/seguridad/2fa` si `two_factor_confirmed_at` es nulo. |
| Contraseña temporal | `must_change_password` + middleware `EnsurePasswordChanged`. |
| Expiración | `SESSION_LIFETIME` + verificación de inactividad por rol en middleware; `session()->regenerate()` en login y al cambiar de modo. |
| Cookies | `SESSION_SECURE_COOKIE=true`, `http_only=true`, `same_site=lax`, `SESSION_DOMAIN=<gestión>`. |
| HTTPS | Redirección en `.htaccess` + `URL::forceScheme('https')` fuera de local + HSTS. |
| Cabeceras | Middleware `SecurityHeaders`: HSTS, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, CSP. |
| No indexar gestión | Middleware `NoIndex` (`X-Robots-Tag`), meta en layout, `robots.txt` propio. |
| Bitácora de logins | Listeners de eventos de auth (`Login`, `Failed`, `Lockout`, `Logout`) → `LoginLogger`. |
| Aislamiento por sucursal | `BranchScope` + Policies + revalidación de sucursal en cada request. |
| Auditoría | `ActivityLogger::log($action, $subject, $properties)` llamado desde Actions. |
| Desactivar usuario | Invalida sesiones (driver `database`: borrar filas de `sessions` del usuario). |

## 11. Configuración y entornos

`config/buza.php`:
```php
return [
    'domains' => [
        'site' => env('SITE_DOMAIN', 'buza.localhost'),
        'gestion' => env('GESTION_DOMAIN', 'gestion.buza.localhost'),
    ],
    'cash_session' => ['scope' => env('CASH_SESSION_SCOPE', 'per_branch_daily')],
    'session_idle_minutes' => ['admin' => 30, 'staff' => 120],
    'ticket' => ['paper_width_mm' => env('TICKET_PAPER_WIDTH', 80)],
    'images' => ['slider' => 1920, 'gallery' => 1600, 'product' => 1000, 'thumb' => 400],
];
```

| Variable | Local | Staging | Producción |
|---|---|---|---|
| `APP_ENV` | local | staging | production |
| `APP_DEBUG` | true | false | false |
| `APP_URL` | `http://gestion.buza.localhost` | `https://<gestión staging>` | `https://gestion.buza.click` |
| `APP_TIMEZONE` | America/Mexico_City | ídem | ídem |
| `SITE_DOMAIN` / `GESTION_DOMAIN` | ver sección 4 | | |
| `SESSION_DRIVER` | database | database | database |
| `SESSION_SECURE_COOKIE` | false | true | true |
| `QUEUE_CONNECTION` | sync | sync | sync |
| `CACHE_STORE` | database | database | database |
| `LOG_CHANNEL` | stack | daily | daily |
| `DB_*` | MariaDB local (misma versión que Hostinger) | BD staging | BD producción |
| `MAIL_*` | log | SMTP Hostinger | SMTP Hostinger |

- Staging usa su propia base de datos y nunca datos de producción sin anonimizar.
- Staging: sitio con `noindex` y `robots.txt` `Disallow: /`; opcionalmente HTTP Basic Auth en `.htaccess`.
- Local: MariaDB instalado en WSL (o contenedor) con la versión de Hostinger (P-04).

## 12. Ramas y flujo de publicación

```mermaid
flowchart LR
    F[feature/* o bugfix/*] -->|PR + pruebas verdes| D[develop]
    D -->|deploy automático o manual| ST[Staging<br/>dev.buza.click]
    ST -->|validación manual| M[main]
    M -->|deploy| PR[Producción<br/>buza.click]
```

- `main` solo recibe merges desde `develop` después de validar en staging. Nunca se despliega a producción desde una rama de funcionalidad ni desde la PC local.
- Etiquetas de versión (`vX.Y.Z`) en `main`.

## 13. Despliegue en Hostinger (hosting compartido)

Restricciones: sin root, sin procesos permanentes, sin Node garantizado en el servidor. Pendiente confirmar SSH, Composer y Git en el plan (P-04).

**Estructura propuesta en el servidor**
```
~/apps/buza-production/
    releases/20261129-1530/   código de cada versión
    shared/.env               secretos (no versionado)
    shared/storage/           storage persistente (imágenes, logs, framework)
    current -> releases/…     symlink a la versión activa
~/apps/buza-staging/          misma estructura
~/domains/buza.click/public_html          -> symlink a ~/apps/buza-production/current/public
~/domains/<gestión>/public_html (o carpeta del subdominio) -> mismo public
```
Ambos dominios apuntan al mismo `public/`; Laravel distingue por host. Si Hostinger no permite reemplazar `public_html` por symlink, alternativa: `public_html/.htaccess` con rewrite a `../apps/.../public` o copiar `public/` y ajustar `index.php` (documentar la que funcione en staging primero).

**Proceso de deploy (GitHub Actions, propuesta)**
1. Disparo: push a `develop` → staging; push/tag en `main` → producción (con aprobación manual del environment).
2. CI: `composer install`, `npm ci && npm run build`, `php artisan test` (Pest contra MariaDB de servicio).
3. Empaquetar artefacto (código + `public/build`, sin `node_modules`, sin `.env`).
4. Subir por SSH (puerto de Hostinger) a `releases/<timestamp>`.
5. En el servidor: enlazar `shared/.env` y `shared/storage`; `composer install --no-dev --optimize-autoloader` (o subir `vendor` ya construido si no hay Composer); `php artisan migrate --force`; `php artisan config:cache route:cache view:cache event:cache`; `php artisan storage:link` (primera vez).
6. Cambiar symlink `current` (atómico) y conservar las últimas 3 releases para rollback.
7. Respaldo de BD antes de migrar en producción.

Alternativa sin SSH: deploy manual por Git de hPanel + build de assets commiteado en una rama `deploy`. Se documenta solo si P-04 lo requiere.

**Cron (hPanel)**
```
* * * * * /usr/bin/php ~/apps/buza-production/current/artisan schedule:run >> /dev/null 2>&1
```

**Tareas del scheduler (`routes/console.php`)**
| Tarea | Frecuencia |
|---|---|
| Marcar sesiones de caja abiertas de días anteriores como pendientes y notificar en dashboard | diaria 03:00 |
| Purga de `login_logs` / `activity_logs` según retención (P-16) | mensual |
| Dump de BD a `storage/app/backups` con rotación (si `mysqldump` está disponible; si no, depender del respaldo de Hostinger) | diaria |
| `model:prune` / limpieza de `sessions` y `cache` expirados | diaria |

## 14. Pruebas

- Pest + `pest-plugin-laravel`. BD de pruebas MariaDB (para validar `CHECK`, columnas generadas y bloqueos); SQLite en memoria solo para pruebas unitarias que no tocan BD.
- `tests/Unit`: `OrderCalculator`, `DiscountAllocator`, `PriceResolver`, enums.
- `tests/Feature`: un archivo por caso de uso (`CompleteSaleTest`, `OpenCashSessionTest`, `BranchIsolationTest`, `LoginThrottleTest`, `AdminRequiresTwoFactorTest`, …).
- Pruebas obligatorias de aislamiento: un staff no puede leer ni escribir ventas/cajas de otra sucursal.
- Factories para todos los modelos; estados (`->admin()`, `->staff()`, `->closed()`, `->voided()`).

## 15. Dependencias previstas

| Paquete | Uso |
|---|---|
| `laravel/fortify` | Login, throttling, 2FA TOTP, cambio de contraseña (vistas propias en Blade). |
| `intervention/image` (v3) | Redimensionar y convertir a WebP. |
| `pestphp/pest`, `pestphp/pest-plugin-laravel` | Pruebas. |
| `laravel/pint` | Estilo de código. |
| `alpinejs` (npm) | Interactividad del POS. |
| `tailwindcss` (npm) | Estilos (propuesta; confirmar). |

Cualquier dependencia adicional se propone y justifica antes de instalarla.
