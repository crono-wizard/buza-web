# Arquitectura — BUZA web

> Complementa `docs/requisitos.md` (qué) y `docs/modelo-datos.md` (datos). Aquí: cómo se organiza el código, cómo se enrutan los dominios, quién puede hacer qué, cómo se imprime y cómo se despliega.

## 1. Visión general

```mermaid
flowchart LR
    V[Visitante] -->|HTTPS| S[buza.click]
    PC[PC Windows] -->|HTTPS| G[gestion.buza.click]
    TA[Tablet Android] -->|HTTPS| G
    S --> L[Laravel 12 - un solo proyecto]
    G --> L
    L --> DB[(MariaDB)]
    L --> FS[storage/app/public<br/>imágenes WebP]
    C[Cron Hostinger<br/>cada minuto] -->|schedule:run| L
    PC -->|Driver navegador: HTML + diálogo, USB| P[Easytime MP210<br/>58 mm ESC/POS]
    TA -->|Driver RawBT: ESC/POS, Bluetooth| P
    PC -.->|Driver QZ Tray - futuro| P
```

- Monolito Laravel 12 (PHP 8.3), vistas Blade, assets con Vite + Tailwind CSS. Interactividad con Alpine.js usando el build **`@alpinejs/csp`** (sección 10.1).
- Sin API pública ni SPA: formularios y peticiones `fetch` a rutas web con CSRF.
- Todo síncrono: eventos y listeners corren en la misma petición (`QUEUE_CONNECTION=sync`). Las tareas periódicas van en el scheduler disparado por cron.

## 2. Capas y responsabilidades

| Capa | Ubicación | Responsabilidad | No hace |
|---|---|---|---|
| Rutas | `routes/site.php`, `routes/gestion.php` | Dominio, middleware, nombre de ruta. | Lógica. |
| Middleware | `app/Http/Middleware` | Contexto (sucursal activa, modo), 2FA de admin si el ajuste lo exige, cambio de contraseña, cabeceras, `noindex`. | Reglas de negocio. |
| FormRequest | `app/Http/Requests` | Validación de entrada y `authorize()` básico. | Cálculos. |
| Controlador | `app/Http/Controllers` | Orquesta: recibe request validado → llama Action/Service → devuelve vista/redirect/JSON. Delgado. | Consultas complejas, reglas. |
| Action | `app/Actions` | Un caso de uso con efecto (crear venta, abrir caja). Un método público `handle()`. Maneja transacción, bitácora y eventos. | Presentación. |
| Service | `app/Services` | Lógica reutilizable sin estado de request (precios, prorrateo, folios, resumen de caja, render de tickets, reportes). | Acceso a request/sesión. |
| Modelo | `app/Models` | Eloquent: relaciones, casts, scopes, accessors. Es el repositorio. | Reglas de negocio de varios modelos. |
| Policy | `app/Policies` | Autorización por modelo. | Validación de datos. |
| Evento / Listener | `app/Events`, `app/Listeners` | Puntos de extensión (inventario futuro). | — |
| Vista | `resources/views` | Presentación en español. | Consultas. |
| JS | `resources/js` | Estado de la orden en el POS, drivers de impresión. | Cálculos autoritativos. |

Sin capa Repository: Eloquent cumple ese rol. Se justificaría solo si una consulta compleja se repite en varios servicios; antes de crearla se usa un *query scope* del modelo.

## 3. Estructura de carpetas

```
app/
  Actions/
    Auth/            SelectActiveBranch, SwitchToAdminMode (a Venta se entra eligiendo sucursal)
    Branches/        CreateBranch, UpdateBranch
    Users/           CreateUser, UpdateUser, ResetPassword, SetTemporaryPassword, ResetTwoFactor, DeactivateUser,
                     ReactivateUser
    Catalog/         CreateProduct, CreateSize (con sus 4 precios base), SaveTopping (alta y edición con categorías);
                     editar producto o tamaño es un update directo en el controlador
    Pricing/         UpdateBasePrices, SetBranchPrices, ApplyBasePriceToAllBranches
    CashSessions/    OpenCashSession, CloseCashSession, ReopenCashSession, AdjustCashSession,
                     RecordCashMovement
    Sales/           CompleteSale, VoidSale
    Printing/        RecordPrint
    ManualSales/     IssueManualFolioBatch, CaptureManualSale
    Settings/        UpdateSiteSettings, UpdateTicketSettings, UpdatePosSettings
    Site/            StoreSlider, UpdateSlider, StoreGalleryImage
  Console/Commands/  CreateAdmin, ResetPassword, ResetTwoFactor, UnlockLogin, ImportLegacyCatalog, ImportLegacySales
  Data/              Objetos inmutables (readonly): PriceQuote, PriceRow, OrderLineInput, OrderInput, CalculatedLine,
                     CalculatedOrder, TicketDocument
  Enums/             Role, AppMode, ToppingMode, PaymentMethod, DiscountType, SaleStatus, PrintType,
                     PrintDriver, CashMovementType, CashSessionOrigin, LoginEvent
  Events/            SaleCompleted, SaleVoided, CashSessionOpened, CashSessionClosed
  Listeners/         RecordAuthenticationEvents, ClearLoginThrottle, RevokeTrustedDevicesOnTwoFactorDisabled;
                     futuro: DecrementStockOnSaleCompleted, RestoreStockOnSaleVoided
  Http/
    Controllers/
      RobotsController  robots.txt de ambos dominios
      Auth/          Pantallas y reemplazos de Fortify: TwoFactorSetupController, TwoFactorAuthenticationController,
                     TrustedDeviceController
      Site/          HomeController, ProductController, BranchController, GalleryController, AboutController
      Gestion/
        Auth/        BranchSelectionController, ModeController
        PrinterSettingsController (/impresion)
        Pos/         PosController, SaleController, SalePrintController, CashSessionController,
                     CashPrintController, CashMovementController
        Admin/       DashboardController, ReportController, BranchController, UserController,
                     UserStatusController, UserPasswordResetController, UserTwoFactorResetController,
                     ProductController, SizeController, ToppingController, PriceController,
                     BranchPriceController, ApplyBasePriceController, ManualFolioBatchController, ManualSaleController, SalePrintController, CashPrintController,
                     TicketSettingsController,
                     SliderController, GalleryController, SiteSettingsController, PosSettingsController,
                     LoginLogController, ActivityLogController, CashSessionAdminController
    Middleware/      ResolveBranchContext, EnsureActiveBranch, EnsureMode, EnsureRole, RequireTwoFactorForAdmins,
                     EnsurePasswordChanged, EnsureUserIsActive, EnforceIdleTimeout, NoIndex, SecurityHeaders
    Requests/        Por caso de uso (SelectBranchRequest, Admin/BranchRequest, Admin/UserRequest,
                     StoreSaleRequest, …)
  Models/
    Concerns/        BelongsToBranch (trait: scope + asignación de branch_id)
    Scopes/          BranchScope
  Policies/          TrustedDevicePolicy, SalePolicy, CashSessionPolicy, CashMovementPolicy, BranchPolicy, UserPolicy, …
  Services/
    Auth/            LoginLogger, LoginRateLimiter, TrustedDevices
    Branches/        BranchContext (sucursal activa; el modo se deriva de ella; scoped por request)
    Users/           AdminGuard (nunca sin un admin activo)
    Pricing/         Money (centavos enteros), PriceResolver, OrderCalculator, DiscountAllocator, DiscountLimit
    Sales/           FolioGenerator, ManualFolioGenerator
    CashSessions/    CashSessionScope (interfaz), PerBranchDailyScope, PerCashierDailyScope,
                     CashSessionSummaryBuilder
    Printing/        TicketDocumentBuilder (venta → TicketDocument), CashReportDocumentBuilder (corte),
                     SaleDocuments, TicketLayout, TicketLogo, HtmlTicketRenderer, EscPosTicketRenderer,
                     PrintJob; futuro: ManualPadPdfRenderer
    Legacy/          LegacyDatabase (copia en solo lectura), LegacyName (normalización), LegacyCatalogImporter,
                     LegacyCatalogReport, LegacySalesReader, LegacySalePlanner, LegacyFolioAssigner,
                     LegacySalesImporter, LegacySalesReport
    Reports/         CompletedSales, SalesReport, ProductMixReport, DiscountReport, CashSessionsReport, SalesCsvExporter
    Images/          ImageProcessor
    Audit/           ActivityLogger
  Providers/         AppServiceProvider (bindings: CashSessionScope, BranchContext), FortifyServiceProvider
  Support/           UniqueSlug (slug único para sucursales y productos)
  View/Components/   GestionNav (navegación de gestión: sucursal, modo y menú por rol)
bootstrap/app.php    Registro de rutas por dominio y middleware
config/buza.php      Dominios, regla de caja, tiempos de inactividad, tamaños de imagen, ticket
database/
  migrations/  seeders/  factories/
resources/
  css/app.css        Tailwind
  js/
    app.js           Arranque de Alpine (build CSP) y registro de componentes
    components/      Alpine.data(): posOrder, discountForm, paymentForm, cashMovementForm, …
    printing/        index.js (elige driver), browser-driver.js, rawbt-driver.js, qztray-driver.js (futuro)
  css/ticket.css     Hoja de las páginas de ticket (sin Tailwind)
  views/
    layouts/         site.blade.php, gestion.blade.php (base), app.blade.php (gestión con navegación), ticket.blade.php (sin JS)
    components/      Componentes Blade reutilizables
    errors/          layout + 403, 404, 419, 429, 500, 503, 4xx, 5xx (layout según dominio, §10)
    site/            home, products, branches, gallery, about
    gestion/
      auth/          select-branch (login, 2FA y contraseña viven en views/auth)
      pos/           index, partials/
      cash/          current, history, show, movements
      sales/         index, show
      printing/      settings
      admin/         dashboard, reports/, branches/, users/, catalog/, prices/, manual-sales/, site/,
                     settings/, logs/
    tickets/         document (HTML de cualquier TicketDocument)
    pdf/             manual-pad (talonario)
routes/  site.php, gestion.php, console.php
tests/
  Unit/              Services y Enums (precios, descuentos, prorrateo, folios, ESC/POS, legacy)
  Feature/           Auth/, Pos/, Cash/, Printing/, ManualSales/, Admin/, Site/, Legacy/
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
| Staging | `dev.buza.click` | `gestion-dev.buza.click` |
| Producción | `buza.click` | `gestion.buza.click` |

- La cookie de sesión es **host-only** (`SESSION_DOMAIN=null`): el navegador solo la envía al host que la emitió, así que la sesión de `gestion.*` nunca viaja al sitio público ni a otros subdominios. El sitio público no necesita sesión de usuario.
- `www.buza.click` redirige 301 a `buza.click`.
- El sitio nunca genera URLs al dominio de gestión.
- URLs en español (lo ve el usuario), nombres de ruta en inglés: `Route::get('/caja/abrir', …)->name('cash-sessions.create')`.

### 4.1 Rutas del sitio (`routes/site.php`)

| Método | URL | Nombre | Descripción |
|---|---|---|---|
| GET | `/` | `site.home` | Sliders, productos destacados, sucursales. |
| GET | `/productos` | `site.products` | Productos con `show_on_website`; precios si `site.show_prices` (precio base o "desde $X"). |
| GET | `/galeria` | `site.gallery` | |
| GET | `/sucursales` | `site.branches.index` | Sucursales con `show_on_website`. |
| GET | `/sucursales/{branch:slug}` | `site.branches.show` | Dirección, horario, mapa, teléfono, WhatsApp. |
| GET | `/nosotros` | `site.about` | |
| GET | `/robots.txt` | `site.robots` | `RobotsController@site`. Producción: permite todo (la línea `Sitemap:` se agrega con `site.sitemap`). Fuera de producción: `Disallow: /`. No hay `public/robots.txt` estático: Apache lo serviría en ambos dominios antes de llegar a Laravel. |
| GET | `/sitemap.xml` | `site.sitemap` | |

### 4.2 Rutas de gestión (`routes/gestion.php`)

Middleware global (ambos dominios, incluidos `/up`, errores y 404), registrado con `append` en `bootstrap/app.php`: `SecurityHeaders` y `NoIndex`. `NoIndex` marca siempre la gestión y, fuera de producción, también el sitio.

**Autenticación** (Fortify con vistas Blade propias)

| Método | URL | Nombre | Middleware |
|---|---|---|---|
| GET/POST | `/login` | `login` | `guest`; bloqueo AUT-02 en el pipeline de Fortify (§10.2) |
| POST | `/logout` | `logout` | `auth` |
| GET/POST | `/two-factor-challenge` | `two-factor.login` / `two-factor.login.store` | `guest`, throttle `two-factor` (5/min por usuario retado; al pasarlo, vuelve al reto con `auth.throttle`). Casilla `remember_device` "Confiar en este dispositivo 30 días" (§10, P-29) |
| GET | `/seguridad/2fa` | `two-factor.setup` | `auth`, `gestion.session`, `password.confirm` (para admin, obligatoria solo si el ajuste de seguridad lo exige, P-44; opcional para staff). Incluye la lista de dispositivos de confianza |
| DELETE | `/seguridad/dispositivos/{trustedDevice}` | `trusted-devices.destroy` | `auth`, `gestion.session`, `password.confirm`, `can:delete,trustedDevice` (`TrustedDevicePolicy`: solo los propios; ajeno → 403) |
| DELETE | `/seguridad/dispositivos` | `trusted-devices.destroy-all` | `auth`, `gestion.session`, `password.confirm` (revoca todos los del usuario) |
| GET/POST | `/user/confirm-password` | `password.confirm` / `password.confirm.store` | `auth` (Fortify; vista propia) |
| POST/DELETE | `/user/two-factor-authentication`, `/user/confirmed-two-factor-authentication`, `POST /user/two-factor-recovery-codes` | (Fortify) | `auth`, `password.confirm`. `DELETE` (desactivar) exige el gate `disable-own-two-factor`: 403 para admin solo con el ajuste de seguridad activado (P-44) |
| GET | `/contrasena` | `password.change` | `auth`, `gestion.session` (vista; el formulario envía a `PUT /user/password` de Fortify, `user-password.update`) |
| GET/POST | `/sucursal` | `branch.select` / `branch.select.store` | `auth`, `gestion.session` (`SelectBranchRequest`; sucursal ajena o inactiva → 403). Staff con varias sucursales; el admin entra aquí a modo Venta. Regenera la sesión |
| POST | `/modo/administracion` | `mode.admin` | `auth`, `gestion.session`, `role:admin`. Regenera la sesión |
| GET | `/robots.txt` | `gestion.robots` | `RobotsController@gestion`: `Disallow: /` en todo entorno |

Grupo base de la app: `auth` y `gestion.session` (que incluye el 2FA de admin cuando el ajuste lo exige, P-44).

`gestion.session` (grupo definido en `bootstrap/app.php`), en este orden: `EnsureUserIsActive` (AUT-09), `EnforceIdleTimeout` (AUT-06), `EnsurePasswordChanged` (AUT-08), `RequireTwoFactorForAdmins` (AUT-03), `ResolveBranchContext` (AUT-04, AUT-05; §5). Los cinco van en la lista de prioridad de middleware **antes de `SubstituteBindings`** (`prependToPriorityList` en `bootstrap/app.php`): `{sale}` y `{cashSession}` se resuelven con `BranchScope`, que necesita la sucursal activa ya cargada; sin eso, en producción (contexto vacío en cada petición) todo modelo con scope daba 404 (corregido el 2026-12-03, `RouteBindingTest`). Se aplica también a todas las rutas de Fortify (`fortify.middleware = ['web', 'gestion.session']`), así que un usuario con contraseña temporal no puede usar ni las rutas de 2FA de Fortify; cada middleware no hace nada con invitados. Con `must_change_password` solo se permiten `password.change`, `user-password.update` y `logout`. Con `security.require_admin_two_factor` activado (P-44; desactivado, el middleware no hace nada), un admin sin 2FA confirmado solo accede a `two-factor.setup`, a las rutas 2FA de Fortify (salvo `two-factor.disable`), a la confirmación de contraseña, a `password.change`/`user-password.update` y a `logout`; todo lo demás redirige a `/seguridad/2fa`.

**Dispositivo** — grupo base (cualquier rol, sin sucursal requerida)

| Método | URL | Nombre |
|---|---|---|
| GET | `/impresion` | `printing.settings` (elige driver; guarda en `localStorage`) |
| GET | `/impresion/prueba` | `printing.test` (`?formato=html|escpos`; ancho de la sucursal activa o 58; no se registra) |

**Operación** — grupo + `branch.active`, `mode:sale`

| Método | URL | Nombre |
|---|---|---|
| GET | `/` | `gestion.home` → `PosController@index` en modo Venta (pide abrir caja si no hay sesión; bloquea si la abierta es de un día anterior); en Administración, el panel (REP-01/02) |
| POST | `/ventas` | `pos.sales.store` (JSON; responde folio, ticket y la siguiente clave de idempotencia) |
| GET | `/ventas` | `pos.sales.index` (de la sesión abierta) |
| GET | `/ventas/{sale}` | `pos.sales.show` |
| GET | `/ventas/{sale}/ticket` | `pos.sales.ticket` (HTML, `?tipo=cliente|caja|reimpresion`, default `reimpresion`; sin efectos) |
| POST | `/ventas/{sale}/impresiones` | `pos.sales.prints.store` (JSON `{job: original|customer|reprint, driver: browser|rawbt, feed?: 0..10}`; registra `print_logs` y responde URLs HTML o ESC/POS base64; con `customer`, además `copy` sin registrar, P-48) |
| GET | `/ventas/{sale}/impresiones/copia` | `pos.sales.prints.copy.show` (`?driver=&feed=`; la copia de caja pendiente tras una recarga, sin registrar; 409 si ya está registrada, P-48) |
| POST | `/ventas/{sale}/impresiones/copia` | `pos.sales.prints.copy` (JSON `{outcome: printed|skipped, driver}`; registra `cash_copy` o `cash_copy_skipped` una sola vez por venta, 409 si ya estaba, P-48) |
| POST | `/ventas/{sale}/anular` | `pos.sales.void` |
| GET | `/caja` | `pos.cash.current` (corte en curso, movimientos y cierre) |
| POST | `/caja/abrir` | `pos.cash.open` |
| POST | `/caja/cerrar` | `pos.cash.close` |
| POST | `/caja/movimientos` | `pos.cash.movements.store` |
| GET | `/caja/historial` | `pos.cash.history` |
| GET | `/caja/{cashSession}` | `pos.cash.show` |
| GET | `/caja/{cashSession}/corte` | `pos.cash.print` (HTML del corte; sin efectos) |
| POST | `/caja/{cashSession}/impresiones` | `pos.cash.prints.store` (`job: cash_report`) |

`{sale}` y `{cashSession}` se resuelven con `BranchScope`: de otra sucursal = 404. Las rutas de admin usan `{anySale}` y `{anyCashSession}` (`Route::bind` con `acrossBranches()`), explícitamente sin el scope.

**Administración** — grupo + `role:admin`, `mode:admin`, prefijo `/admin`, nombres `admin.*`

| URL | Recurso |
|---|---|
| `/` en modo Administración | Panel: ingresos por día y métricas del periodo, por sucursal o total (`?from&to&branch_id`, default mes en curso). |
| `/admin/reportes` (`admin.reports.index`), `/admin/reportes/productos` (`.products`), `/admin/reportes/descuentos` (`.discounts`) | Reportes (`?from&to&branch_id`; solo ventas completadas): índice con enlaces y descargas CSV; productos, tamaños, modalidades, top de toppings y por categoría (REP-03); descuentos por usuario y motivo y anulaciones (REP-05). `include_legacy=0` excluye las ventas legacy (REP-06, P-45; por defecto se incluyen), también en el panel, Ventas y el CSV. |
| `GET /admin/reportes/exportar?tipo=ventas\|dias` (`admin.reports.export`) | CSV (REP-07) en `StreamedResponse`, recorrido por id en bloques (`lazyById`). |
| `/admin/cajas`, `/admin/cajas/{anyCashSession}`, `/corte`, `POST /admin/cajas/{anyCashSession}/impresiones`, `POST /admin/cajas/{anyCashSession}/reabrir` (`admin.cash-sessions.*`) | REP-04: sesiones de todas las sucursales con la diferencia del corte vigente (`?filter=difference\|adjusted`) y resumen (faltantes, sobrantes, sin arqueo, ajustadas); reabrir solo la caja de hoy. |
| `/admin/ventas`, `/admin/ventas/{anySale}`, `/ticket`, `POST /admin/ventas/{anySale}/impresiones`, `POST /admin/ventas/{anySale}/anular` (`admin.sales.*`) | Ventas de todas las sucursales (incluye anular después del cierre). Las legacy se muestran con etiqueta "Legacy" y en solo lectura: anular, ticket e impresión las rechazan en el servidor (P-45). En el POS, `{sale}` nunca resuelve una venta legacy (404). |
| `/admin/talonarios`, `POST /admin/talonarios`, `GET /admin/talonarios/{batch}/pdf` | Emitir y descargar talonarios. |
| `/admin/ventas-manuales/capturar` (GET/POST) | Captura de ventas manuales. |
| `/admin/sucursales` (`admin.branches.*`) | Resource sin `show` ni destroy (`/crear`, `/{branch}/editar`); baja lógica con "Activa". |
| `/admin/usuarios` (`admin.users.*`) + `PATCH {user}/estado`, `POST {user}/restablecer-contrasena`, `POST {user}/quitar-2fa` | Usuarios sin `show` ni destroy (incluye sucursales y permiso de movimientos de efectivo). |
| `/admin/categorias` (`admin.categories.*`) | Categorías de producto (CAT-07, P-42): resource sin `show` ni destroy; nombre, orden, activa. Las nuevas son de precio por producto. |
| `/admin/productos` (`admin.products.*`, `?categoria={id}` al crear), `/admin/tamanos` (`admin.sizes.*`), `/admin/toppings` (`admin.toppings.*`, filtro `?categoria=sweet\|healthy`) | Catálogo: resource sin `show` ni destroy; desactivar. Productos agrupados por categoría con "Sin precio"; producto y tamaño con "Sucursales donde se vende" (CAT-09). Un tamaño nuevo trae el precio de cada modalidad que vende ("Se vende"); después se editan en `/admin/precios`. |
| `GET/PUT /admin/precios` (`admin.prices.edit` / `.update`) | Matriz base (precio, incluidos y "Se vende" por tamaño × modalidad: `size_prices[id][sold]`, `new_prices[size][mode]`), extras por categoría (nombre y precio), precio base de productos fijos (`product_prices[id]`, vacío = sin precio) y cuántas sucursales tienen precio propio de cada uno. Quitar una modalidad pide confirmación (`basePricesForm`). |
| `GET/PUT /admin/precios/sucursales/{branch}` (`admin.branch-prices.*`) | Base, precio de la sucursal y precio que se cobra (tamaños, extras y productos fijos disponibles en la sucursal); resalta los distintos. Vacío o igual al base = sin override. |
| `POST /admin/precios/aplicar-base` (`admin.prices.apply-base`) | Aplicar precio base a todas: `size_price_id` (una combinación), `topping_category_id` (un extra), `product_id` (un producto fijo; rechazado sin precio base) o nada (todos, salvo los overrides de productos sin precio base). Con confirmación (`confirmSubmit`). |
| `GET/PUT /admin/ajustes/pos` (`admin.settings.pos.*`) | Tope de descuento del staff (`settings.pos.discount_max_percent`; vacío = sin tope). |
| `GET/PUT /admin/ajustes/ticket` (`admin.settings.ticket.*`) | Mensaje de despedida, leyenda legal, razón social, RFC (vacío = no se imprime). |
| `GET/PUT /admin/ajustes/seguridad` (`admin.settings.security.*`) | "Exigir verificación en dos pasos a administradores" (`security.require_admin_two_factor`, desactivado por defecto; P-44). Con `password.confirm`. Avisa qué admins activos no tienen 2FA. |
| `/admin/sitio/sliders`, `/admin/sitio/galeria` | Resource con reordenamiento. |
| `GET/PUT /admin/sitio/ajustes` | Logo, redes, WhatsApp, Nosotros, mostrar precios. |
| `/admin/bitacora/actividad` (`admin.activity.index`), `/admin/bitacora/accesos` (`admin.logins.index`) | Solo lectura, 50 por página, en pestañas. Actividad: `?from&to&branch_id&user_id&entity&action`; accesos: `?from&to&branch_id&user_id&event`. |

## 5. Contexto de sucursal y modos

`BranchContext` (`scoped` en `AppServiceProvider`: una instancia por request) expone:
- `branch(): ?Branch` / `branchId(): ?int` — sucursal activa.
- `mode(): AppMode` — se **deriva** de la sucursal: con sucursal `Sale`, sin ella `Admin` (solo un admin puede estar sin sucursal).
- `set(Branch)` / `clear()` (escriben la sesión), `hydrate(?Branch)` (solo memoria, lo usa el middleware) y `runFor(Branch $branch, Closure $fn)` (para Actions de administración que operan en una sucursal concreta: captura manual, migración; restaura en `finally`).

En la sesión solo se guarda `active_branch_id`. El middleware `ResolveBranchContext` (último de `gestion.session`) lo hidrata y **revalida en cada request** con `User::canUseBranch()` (existe, está activa y, si es staff, está asignada); si ya no vale, la quita y avisa. Después aplica AUT-04 al staff sin sucursal válida:
- 0 sucursales activas asignadas → cierra la sesión y vuelve al login con "No tienes una sucursal asignada. Contacta al administrador."
- 1 → la elige automáticamente (`SelectActiveBranch`).
- varias → redirige a `/sucursal`; mientras tanto solo puede usar `/sucursal`, `logout`, cambio de contraseña, confirmación de contraseña y rutas de 2FA y dispositivos.

`SelectActiveBranch` escribe además la sucursal en la fila de `login_logs` del login actual (su id queda en la sesión como `login_log_id`).

Middlewares de ruta: `branch.active` (sin sucursal → `/sucursal`), `mode:sale|admin` (modo distinto → `/` con aviso) y `role:admin` (403).

Reglas:
- **Staff**: modo siempre `Sale`. La sucursal activa debe estar en `branch_user`. Cambiar de sucursal = volver a `/sucursal` (solo si tiene varias).
- **Admin**: entra en `Admin` sin sucursal y sin filas en `branch_user`. Pasa a `Sale` eligiendo cualquier sucursal activa en `/sucursal` (no hay `/modo/venta`) y usa (o abre) la sesión de caja de esa sucursal. `POST /modo/administracion` limpia la sucursal.
- `BranchScope` usa `BranchContext`. Sin sucursal activa: `whereRaw('1 = 0')` (falla cerrado). Los servicios de reportes de administración usan `withoutGlobalScope(BranchScope::class)` de forma explícita y aplican su propio filtro de sucursal.
- `BelongsToBranch` asigna `branch_id` al crear y lanza excepción si se intenta escribir en una sucursal distinta de la activa.

## 6. Roles y permisos

Dos roles en `users.role` (enum `Role`) más un permiso puntual por usuario (`can_record_cash_movements`). Autorización con Gates/Policies; sin paquete de permisos (YAGNI).

| Capacidad | Staff | Admin (modo Venta) | Admin (modo Administración) |
|---|---|---|---|
| Iniciar sesión | sí (2FA opcional) | sí (2FA según el ajuste de seguridad, P-44) | sí (2FA según el ajuste de seguridad, P-44) |
| Recuperar contraseña por correo | no (no existe, P-14) | no | no |
| Restablecer la contraseña de otro usuario | no | no | sí (módulo de usuarios; sin otro admin: `buza:reset-password` por SSH) |
| Elegir sucursal | solo asignadas | cualquier activa | — |
| Configurar driver de impresión del dispositivo | sí | sí | sí |
| Vender en sucursal activa | sí | sí | no |
| Aplicar descuento (motivo obligatorio) | sí, hasta el tope configurado | sí, sin tope | — |
| Abrir / cerrar caja de sucursal activa | sí | sí | — |
| Registrar retiro/gasto | solo con permiso | sí | — |
| Reabrir la última caja del día | no | no | sí |
| Ver ventas / cortes | sucursal activa | sucursal activa | todas |
| Reimprimir ticket / corte | sucursal activa | sucursal activa | todas |
| Anular venta | solo de la sesión abierta | sí | sí (también después del cierre) |
| Emitir talonarios / capturar ventas manuales | no | no | sí |
| Reportes / dashboard | no | no | sí |
| Sucursales, usuarios, permisos | no | no | sí |
| Catálogo, precios, ajustes de POS y ticket | no (solo lectura en POS) | no | sí |
| Sitio público | no | no | sí |
| Bitácoras | no | no | sí |

Middleware de rol (`role:admin`) para grupos de rutas; Policies para cada modelo (p. ej. `SalePolicy::void` verifica rol, sucursal y estado de la sesión; `CashMovementPolicy::create` verifica rol o `can_record_cash_movements` y sesión abierta).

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
    participant P as Driver de impresión
    UI->>C: POST /ventas (líneas, descuento + motivo, pago, idempotency_key)
    C->>R: validar (ids activos, límite de incluidos, un topping por extra, pago, motivo)
    C->>A: handle(OrderInput, user, BranchContext)
    A->>DB: BEGIN
    A->>DB: sesión de caja abierta de hoy (CashSessionScope) FOR UPDATE
    A->>Calc: calcular con PriceResolver (precios efectivos de la sucursal)
    Calc-->>A: CalculatedOrder (subtotales, descuento prorrateado, totales)
    A->>A: DiscountLimit (tope si el usuario es staff)
    A->>F: next(branch) [SELECT ... FOR UPDATE]
    A->>DB: INSERT sales, sale_items, sale_item_toppings
    A->>DB: INSERT activity_logs (venta y, si aplica, descuento)
    A->>DB: COMMIT
    A-->>A: event(SaleCompleted)
    C-->>UI: JSON {sale_id, folio}
    UI->>C: POST /ventas/{sale}/impresiones (original, o customer con pausa)
    UI->>P: imprimir cliente + caja según driver del dispositivo (con pausa: solo cliente)
    UI->>P: con pausa, al tocar "Imprimir copia": copia de caja
    UI->>C: con pausa: POST /ventas/{sale}/impresiones/copia (printed | skipped)
```

- El cliente solo envía **identificadores y cantidades**; todos los importes se recalculan en servidor.
- Si `idempotency_key` ya existe, se devuelve la venta existente (no se duplica).
- `SaleCompleted` lleva el `Sale` con líneas y toppings cargados; se despacha **después del commit** (`ShouldDispatchAfterCommit`).

### 7.2 Reglas de cálculo (`OrderCalculator`, `DiscountAllocator`, `DiscountLimit`)
1. `unit_price` = override de sucursal o base (`PriceResolver`). Incluidos: siempre el valor global.
2. Extras: cada topping `kind=extra` cobra el precio efectivo de su categoría; debe haber exactamente un topping por extra.
3. `subtotal_línea = unit_price × quantity + extras`.
4. Descuento total: porcentaje → `round(subtotal × pct / 100)`; monto → `round(min(valor, subtotal))`. Redondeo a pesos, `PHP_ROUND_HALF_UP`.
5. Tope: si el usuario es staff y `pos.discount_max_percent` no es nulo, `descuento_total ≤ floor(subtotal × tope / 100)`; si no, error de validación.
6. Prorrateo: `round(subtotal_línea / subtotal × descuento)` por línea; residuo a la última línea.
7. Pago: `cash` → todo efectivo; `card` → todo tarjeta; `mixed` → valores capturados, deben sumar exactamente el total.

Estas funciones son puras (sin BD) y tienen pruebas unitarias con los casos del legacy.

Implementado (módulo de caja y POS): `DiscountCalculator` (`total`, `allocate`, `cap`) reúne lo que aquí se llamaba `DiscountAllocator` y `DiscountLimit`; `CalculatedOrder::calculate()` es el `OrderCalculator`; `Payment::resolve()` aplica el punto 7 (en pago mixto ambas partes > 0). El porcentaje se calcula en centavos enteros: `intdiv(subtotal_centavos × pct_centésimas + 500000, 1000000)` pesos. `OrderBuilder` valida las líneas contra el catálogo activo y `CompleteSale` hace el flujo de §7.1 (sin bitácora ni impresión todavía). El componente `posOrder` repite el cálculo solo para mostrarlo.

Implementado (módulo de catálogo y precios):
- `Money` (`app/Services/Pricing`): importe en centavos enteros; se construye desde los `DECIMAL` como texto (`Money::of('85.50')`) y vuelve como `"85.50"` (`toDecimal()`) o `"$85.50"` (`format()`). Nunca `float`; el único redondeo desde `REAL` está en `LegacyDatabase::money()`.
- `PriceQuote::calculate()` (pura): precio de un helado = precio de tamaño × modalidad + Σ extras × precio de extra; rechaza extras de categorías que la modalidad no admite (`ToppingMode::extraCategoryCodes()`: `none` ninguna, las demás ambas, P-46) y cantidades negativas.
- `PriceResolver` (con BD): `quote(Branch, Size, ToppingMode, extras)` aplica override o base; `extraPrices()`, `sizeRows()` y `extraRows()` (filas base / override / efectivo de la pantalla PRE-04). Que el tamaño o topping estén activos lo valida el POS.
- Productos de precio fijo (P-42): `PriceResolver::productPrice(Branch, Product): ?Money` (override, si no base, si no `null` = no se vende), `productPrices()` (varios) y `productRows()` (pantalla de la sucursal; `PriceRow::$base` puede ser nulo). Una línea fija es un `FixedQuote` (precio × cantidad, sin extras); `CalculatedOrder::calculate()` recibe `PriceQuote|FixedQuote` y el descuento se prorratea igual entre todas las líneas (`DiscountCalculator` sin cambios). `itemsCount()` cuenta solo helados (`sales.items_count`) y `otherPiecesCount()` las piezas fijas. `OrderBuilder` acepta líneas `kind: fixed` (`product_id`, `quantity` 1–99, nota opcional) y valida para toda línea producto y categoría activos y disponibles en la sucursal (`availableIn`), y para helados además que el producto sea de Helados y el tamaño esté disponible. `PosCatalog` envía `tabs` (una por categoría activa; las fijas con sus productos y precio efectivo o `null`). `CompleteSale` guarda `kind`, `category_id` y `category_name` en cada línea.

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
- Se enlaza en `AppServiceProvider` (`CashSessionScope` → `PerBranchDailyScope`); `CurrentCashSession` busca la abierta y la del día. Cambiar la regla = cambiar la configuración; las constraints `UNIQUE(open_scope_key)` y `UNIQUE(scope_key, business_date)` siguen siendo válidas.
- `OpenCashSession`: exige fondo (≥ 0); traduce el `QueryException` de clave duplicada a un mensaje ("Ya hay una caja abierta en esta sucursal" / "La caja de hoy ya se cerró; solo un admin puede reabrirla").
- Bloqueo por sesión vieja: si existe una sesión abierta con `business_date` anterior a hoy, `pos.index` y `sales.store` responden con la pantalla "Cierra la caja del día anterior" (sin cierre automático).
- `RecordCashMovement`: bloquea la sesión (`FOR UPDATE`), verifica que esté abierta y la Policy, guarda el movimiento y la bitácora.
- `CloseCashSession`: `CashSessionSummaryBuilder` calcula totales, movimientos, `expected_cash`, arqueo opcional y `summary` JSON; dispara `CashSessionClosed`.
- `ReopenCashSession` (admin): solo la última sesión del día de la sucursal y solo si no hay otra abierta. En una sola transacción: inserta en `cash_session_adjustments` una fila inmutable `reason = 'reopened'` con los totales, `summary`, arqueo y quién/cuándo había cerrado; limpia `closed_at`/`closed_by`; pone `last_adjusted_at` en `NULL`; registra `reopened_*` y bitácora. Así el cierre reemplazado no depende de la bitácora (que se purga a 12 meses).
- `AdjustCashSession`: para sesiones cerradas que cambian (anulación posterior al cierre en `VoidSale`, venta manual capturada en `CaptureManualSale`). Recalcula con `CashSessionSummaryBuilder` e **inserta** una fila en `cash_session_adjustments` (motivo, venta, usuario, totales completos); actualiza `cash_sessions.last_adjusted_at`. Nunca modifica los totales del corte original. Bitácora `cash_session.adjusted` con la diferencia.
- Ajuste vigente = el más reciente con `reason <> 'reopened'` posterior al cierre actual.
- Vista del corte (admin): sección "Historial de cierres" con los cierres reemplazados por reaperturas (filas `reopened`).
- Vista e impresión del corte: si hay ajuste, se muestra la etiqueta "Ajustado", el corte original, el ajuste vigente y la diferencia por total (`ajuste − original`), más la lista de ajustes con motivo y venta. El ticket ESC/POS del corte incluye la misma sección.
- Implementado: anulada "después del cierre" = anulada que no estaba en el `summary` del corte original. `CashReport` arma lo que muestra la vista (en curso, original, ajuste vigente, cierres reemplazados). `CashSessionClosed` y la bitácora quedan para el módulo BIT.
- Sesiones `origin = manual_capture` no tienen corte original: `CaptureManualSale` actualiza sus totales directamente.

### 7.4 Talonario y captura de ventas manuales
- `IssueManualFolioBatch`: reserva el rango (sección `manual_folio_batches` del modelo de datos) y registra bitácora. `ManualPadPdfRenderer` genera el PDF con `barryvdh/laravel-dompdf` desde una vista Blade (`pdf/manual-pad`): hoja carta, 4 notas por hoja, solo original, 100 folios por defecto (editable al emitir).
- `CaptureManualSale` (admin, `BranchContext::runFor($branch)`):
  1. Valida que el folio pertenezca a un talonario emitido de esa sucursal y no esté capturado (`UNIQUE(branch_id, is_manual, folio_number)` como respaldo).
  2. Determina la sesión del día de la venta (P-19): abierta → suma; cerrada → agrega la venta sin reabrir y llama `AdjustCashSession`; inexistente → crea una sesión cerrada `origin = manual_capture` con el fondo capturado por el admin.
  3. Reutiliza `OrderCalculator` (mismas reglas que el POS, precios vigentes).
  4. Guarda con `is_manual = 1`, `sold_at` real, `captured_by`, bitácora, y dispara `SaleCompleted`.

### 7.5 Inventario futuro
Sin cambios de esquema en ventas: se agregan tablas de stock y listeners `DecrementStockOnSaleCompleted` / `RestoreStockOnSaleVoided`, que leen `sale_items` (producto, tamaño, cantidad, sucursal) y `sale_item_toppings` (todas las ventas nuevas tienen `topping_id`).

## 8. Impresión de tickets

### 8.1 Generación en servidor
- `App\Data\TicketDocument` (título, ancho de papel 58|80, `columns()` 32|48) con una lista de `TicketBlock`: logo, texto (izquierda o centrado, negrita), fila (etiqueta a la izquierda, valor a la derecha) y separador (`-` o `=`). Los textos se normalizan a una línea y a signos de CP850 (`−` → `-`, `·` → `-`).
- `App\Services\Printing\TicketDocumentBuilder`: `customer(sale, reprint)` (logo, BUZA, sucursal, dirección, teléfono, razón social y RFC opcionales, `** REIMPRESIÓN **`, `** ANULADA **`, folio, fecha y hora, Atendió, líneas numeradas con modalidad e incluidos, toppings, extras con importe, nota y subtotal; subtotal, descuento con % si aplica, TOTAL, pago con desglose de pago mixto y recibido/cambio; despedida y leyenda legal desde `settings`), `cashCopy(sale)` (copia de caja condensada del legacy: `CAJA  folio  hora`, `Nx Tamaño Producto`, toppings y extras por categoría, notas, pago, totales con motivo del descuento, Atendió; sin logo) y `testPage(ancho)`. `CashReportDocumentBuilder` arma el corte a partir de `CashReport`. `SaleDocuments` elige el documento por `PrintType`.
- `HtmlTicketRenderer` → `tickets/document.blade.php` sobre `layouts/ticket.blade.php`: solo `resources/css/ticket.css` (entrada propia de Vite, sin Tailwind ni JS): `@page { margin: 0 }`, contenido de 48 mm (58) o 72 mm (80), Courier 9 pt. No fija `@page size` (P-40). Responde con `X-Frame-Options: SAMEORIGIN`; `SecurityHeaders` lo respeta y usa `frame-ancestors 'self'` solo en esas respuestas.
- `EscPosTicketRenderer` → bytes ESC/POS con `mike42/escpos-php` sobre un `MemoryPrintConnector`: `initialize`, `ESC t 2` (CP850 en el perfil `default`), `TicketLayout` (filas con relleno exacto a 32/48 columnas contando caracteres, envoltura de palabras conservando la sangría), negrita/centrado, logo `GS v 0`, avance de papel y corte. El avance (`render(doc, feed)`, `DEFAULT_FEED` = 4, `MAX_FEED` = 10; P-48) va al final de cada documento: 0 no avanza, 1 es un `LF`, más es `ESC d n`. `renderMany()` concatena documentos (cliente, corte, caja) y `base64()` los entrega. `TicketLogo` prepara el logo: invierte `public/images/logo.jpg` (líneas blancas → puntos negros) a 224 puntos y lo cachea en `storage/framework/cache`; sin GD o sin archivo, se omite.
- **Página de códigos (pendiente de validar en hardware)**: los acentos se codifican en CP850 (á=`A0`, Ó=`E0`, É=`90`, Ñ=`A5`, ¿=`A8`, ¡=`AD`). Que la MP210 los imprima bien se valida con la página de prueba de `/impresion` antes de dar por cerrada la impresión. Si la impresora usa otra página, se cambia `EscPosTicketRenderer::CODE_PAGE` o el perfil de capacidades.
- **Compatibilidad de `mike42/escpos-php`**: validada el 2026-11-29 con la **v5.0** en PHP 8.3 (`tests/Unit/Printing/EscPosLibraryTest.php` pasa con `--fail-on-deprecation`; requiere `ext-intl`, `ext-zlib` y GD para el logo). Se vuelve a validar en cada actualización mayor de la librería. Si en algún momento deja de ser compatible, se reemplaza por un generador ESC/POS propio en `app/Services/Printing` detrás de la misma interfaz del renderer.
- Ambos renderers consumen el mismo `TicketDocument` (DRY); `HtmlTicketTest` compara el texto del HTML con el de `TicketLayout`.
- Registro (TIC-04): `PrintJob` recibe `{job, driver, feed}` (`PrintRequest`), registra un `print_logs` por documento con `RecordPrint` y responde `{driver, urls}` (navegador) o `{driver, escpos}` (RawBT). Se registra al pedir la impresión (P-40). Trabajos: `original` → `customer` + `cash_copy`; `customer` → `customer` y, en `copy`, la copia de caja **sin registrar** (`PrintJobType::deferredTypes()`, P-48); `reprint` → `reprint`; `cash_report` (solo en rutas de caja). La copia diferida la registra el POS con `pos.sales.prints.copy` (`CashCopyRequest`: `printed` → `cash_copy`, `skipped` → `cash_copy_skipped`). La página de prueba ESC/POS acepta `?avance=` (se acota a 0–10).

### 8.2 Drivers en el cliente (`resources/js/printing`)
`index.js`: `currentDriver()` / `setDriver()` (`localStorage['buza.printer.driver']`; si falta o falla, `browser`), `pauseBetweenCopies(driver)` / `setPause()` (`buza.printer.pause.<driver>`; sin valor, `DRIVERS[driver].pause`: RawBT sí, navegador no), `feedLines()` / `setFeed()` (`buza.printer.feed`, 0–10, default 4), `print(url, job, csrf)` (POST de impresión con el avance, despacho al driver y devuelve la respuesta, con `copy` si el job es `customer`), `printPayload(payload)` (con RawBT lanza el intent de forma síncrona) y `recordCashCopy(url, outcome, driver, csrf)` (P-48).

| Driver | Dispositivo | Cómo imprime | Impresión doble |
|---|---|---|---|
| `browser` (default, `browser-driver.js`) | PC Windows (Chrome/Edge), impresora USB | Carga cada URL HTML en un iframe oculto del mismo origen (`.print-frame`) y llama `print()`. En Chrome y Edge `print()` bloquea hasta cerrar el diálogo: al volver, esa impresión terminó. No se usa `afterprint` (Edge no siempre lo dispara en iframes). Si la página no carga en 15 s falla; el iframe se quita siempre. | Dos diálogos seguidos: el siguiente al cerrar el anterior. |
| `rawbt` (`rawbt-driver.js`) | Tablet Android, Bluetooth | Navega a `intent:base64,<datos>#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;` con el base64 del servidor; RawBT imprime sin diálogo. | Un solo payload: cliente, corte, caja. |
| `qztray` (futuro) | PC | WebSocket local de QZ Tray con datos raw ESC/POS. Requiere instalar QZ Tray y firmar peticiones con certificado propio. | Dos trabajos seguidos. |

- Componentes Alpine: `printButton` (`<x-print-button :url job label>`: reimprimir en Ventas, imprimir corte en Caja/Cortes y en Administración), `printerSettings` (`/impresion`: elegir driver y página de prueba) y `posOrder` (tras cobrar llama `print(printUrl, 'original')` sin bloquear: la orden nueva ya está lista; al terminar o fallar cierra el panel y deja el aviso "Última venta" con folio, total, cambio y, si falló, el error para reimprimir desde Ventas. Cada impresión lleva un número para que una anterior que termine tarde no pise el estado de la actual). Con pausa (P-48), `posOrder` pide `customer`, guarda `copy` en memoria (`copySale`, `copyPayload`) y el panel espera: `printCopy()` llama `printPayload(copy)` antes de cualquier `await` y después `recordCashCopy(copyUrl, 'printed')`; `skipCopy()` registra `skipped`; `endSale()` cierra el panel. `printerSettings` agrega el interruptor de pausa y el avance (visible solo con RawBT) y manda `?avance=` a la página de prueba.
- La petición de impresión tiene tope de 20 s (`AbortController`). Si falla la petición o el driver, se muestra el error; la venta ya quedó guardada (POS-08).
- Fuera de alcance: iPad/iOS.

## 9. Imágenes del sitio

- `ImageProcessor` con `intervention/image` v3 (driver GD; Imagick si existe).
- Al subir: validar `image|mimes:jpg,jpeg,png,webp|max:8192`, orientar por EXIF, redimensionar sin ampliar (sliders 1920 px de ancho, galería 1600 px, productos 1000 px, miniatura 400 px), convertir a WebP calidad ~80, nombre aleatorio, guardar en disco `public` (`storage/app/public/site/...`).
- Al reemplazar o eliminar, borrar los archivos anteriores.

## 10. Seguridad (implementación)

| Requisito | Implementación |
|---|---|
| Login, rate limit, bloqueo | Laravel Fortify con login por `username` (normalizado a minúsculas), sin registro público y solo en el dominio de gestión. `AuthenticateUser` rechaza usuarios inactivos con el mismo mensaje genérico. Sin "recordarme" (`DisableRememberMe` en el pipeline de login). AUT-02 con `App\Services\Auth\LoginRateLimiter`, que reemplaza al limitador de Fortify (ver 10.2). |
| 2FA | Fortify TOTP (con confirmación por código) + 8 códigos de recuperación de un solo uso. Para admin, configurable (P-44): con el ajuste `security.require_admin_two_factor` activado (Ajustes > Seguridad; desactivado por defecto), el middleware `RequireTwoFactorForAdmins` (de `gestion.session`) redirige a `/seguridad/2fa` si el 2FA no está confirmado; desactivado, no hace nada y quien tiene 2FA sigue pasando por el reto. Opcional para staff. `/seguridad/2fa` pide confirmar la contraseña y muestra el QR como data URI (`img-src data:`) y la clave manual; los códigos de recuperación se muestran una sola vez, al confirmar o al regenerar. Un admin no puede desactivar su propio 2FA si el ajuste lo exige (gate `disable-own-two-factor`, que lee el ajuste): el controlador de Fortify se reemplaza en el contenedor por `App\Http\Controllers\Auth\TwoFactorAuthenticationController`, que exige el gate `disable-own-two-factor` (la regla no va en la Action `DisableTwoFactorAuthentication` porque USR-04 la reutiliza para resetear el 2FA de otro usuario). Reto fallido → `two_factor_failed` en `login_logs`. |
| Dispositivos de confianza (P-29, provisional) | Casilla "Confiar en este dispositivo 30 días" en el reto. Con un código válido (TOTP o de recuperación), `App\Http\Responses\TwoFactorLoginResponse` (ligada al contrato de Fortify) llama a `App\Services\Auth\TrustedDevices::trust()`: token aleatorio de 64 caracteres; en `trusted_devices` solo su SHA-256; en el navegador la cookie `buza_trusted_device` (cifrada y autenticada por `EncryptCookies`, `HttpOnly`, `SameSite=Lax`, `Secure` si `SESSION_SECURE_COOKIE` o producción, host-only → solo el dominio de gestión, 30 días). Una cookie por navegador: confiar de nuevo (cualquier usuario) reemplaza y borra el token anterior. En el login, `App\Actions\Fortify\RedirectIfTwoFactorAuthenticatableUnlessTrusted` (en lugar del paso de Fortify) valida siempre la contraseña; si el usuario tiene 2FA confirmado y la cookie corresponde a un dispositivo **suyo** y vigente, omite el reto; al terminar el login marca `last_used_at` y registra `trusted_device_used` (además de `success`). Vencimiento fijo (no se renueva con el uso); UA e IP solo se muestran, no se validan. Revocación de todos los del usuario (`TrustedDevices::revokeAll`) en `UpdateUserPassword`, `SetTemporaryPassword` (también vía `ResetPassword` / `buza:reset-password`), `ResetTwoFactor` (`buza:reset-2fa`), `DeactivateUser` y el listener `RevokeTrustedDevicesOnTwoFactorDisabled` (evento `TwoFactorAuthenticationDisabled`). En `/seguridad/2fa`: lista (navegador, IP, último uso, vencimiento, "Este dispositivo"), "Revocar" por fila y "Revocar todos"; revocar el actual borra la cookie. Purga diaria de vencidos (`prune-trusted-devices`, `model:prune` en proceso). |
| Recuperación de contraseña | **No hay recuperación por correo** (P-14, 2026-12-02): sin `Features::resetPasswords()`, sin rutas `/recuperar` ni `/restablecer`, sin broker propio (`fortify.passwords` queda en el `users` por defecto, sin uso). El login dice "Si olvidaste tu contraseña, pide al administrador que la restablezca." Un admin la restablece con contraseña temporal (AUT-08, módulo de usuarios). Último recurso por SSH: `php artisan buza:reset-password {username}` → muestra el usuario, pide confirmación (sin interacción no hace nada) y llama a `App\Actions\Users\ResetPassword`: `SetTemporaryPassword` (14 caracteres, letras y números, `must_change_password = 1`, revoca dispositivos de confianza), rota `remember_token`, borra sus sesiones y registra `password_reset` en `login_logs` (`user_agent = 'consola: buza:reset-password'`). No toca el 2FA (si también se perdió el teléfono: `buza:reset-2fa`). La contraseña temporal se muestra una sola vez. Se recomienda tener al menos dos admins. `MAIL_MAILER=log` en todos los entornos. |
| Contraseña temporal | `must_change_password` + middleware `EnsurePasswordChanged`. El cambio (Fortify `UpdateUserPassword`) exige la contraseña actual, mínimo 12 caracteres para admin y 10 para staff (`Role::minPasswordLength()`, P-44), confirmación y que sea distinta de la actual; al guardar pone `must_change_password = 0` y redirige al inicio. |
| Sesiones | `SESSION_DRIVER=database`; expiración por `SESSION_LIFETIME` + inactividad por rol en `EnforceIdleTimeout` (`buza.idle_timeout`, marca `auth.last_activity_at` en la sesión; cada petición autenticada cuenta como actividad; al vencer cierra sesión, invalida y redirige al login con aviso). `SESSION_LIFETIME` debe ser ≥ al mayor tiempo de inactividad. `session()->regenerate()` en login y al cambiar de modo. `DeactivateUser` pone `is_active = 0`, rota `remember_token` y borra sus filas en `sessions`; `EnsureUserIsActive` cierra la sesión en la siguiente petición si aun así quedara una. |
| Cookies | `SESSION_SECURE_COOKIE=true`, `http_only=true`, `same_site=lax`, `SESSION_DOMAIN=null` (host-only). |
| HTTPS | Redirección 301 en `public/.htaccess` si `%{HTTPS}` no es `on` y `X-Forwarded-Proto` no es `https` (excepto hosts `*.localhost`/`127.0.0.1` y `/.well-known/acme-challenge/`; `php artisan serve` no lee `.htaccess`) + `URL::forceHttps()` **solo en producción** (`AppServiceProvider`) + HSTS. Proxies de confianza: ninguno (ver 10.3). |
| Cabeceras | Middleware global `SecurityHeaders`: HSTS `max-age=31536000` solo en peticiones HTTPS (sin `includeSubDomains` ni `preload`), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, CSP (10.1). |
| No indexar gestión | Middleware global `NoIndex` (`X-Robots-Tag: noindex, nofollow` en la gestión siempre y en ambos dominios fuera de producción), meta en el layout de gestión, `robots.txt` por ruta. |
| Recuperación de 2FA | `php artisan buza:reset-2fa {username} [--temp-password]`, solo por consola (SSH): muestra el usuario, pide confirmación (sin interacción no hace nada), quita secreto/códigos/confirmación, rota `remember_token`, borra sus sesiones y registra `two_factor_reset` en `login_logs` (`user_agent = 'consola: buza:reset-2fa'`). Con `--temp-password` asigna una contraseña temporal de 14 caracteres (letras y números) mostrada una vez y `must_change_password = 1`. Si el ajuste de seguridad lo exige, el admin vuelve a configurar el 2FA al entrar (el comando solo lo avisa en ese caso). La lógica está en `App\Actions\Users\ResetTwoFactor`, que reutilizará USR-04. |
| Primer admin | `php artisan buza:create-admin {username} [--name=] [--email=]`: nombre por opción o pregunta; correo opcional (P-30) por opción o pregunta, vacío = sin correo; la contraseña solo se teclea de forma interactiva (oculta y con confirmación), nunca como argumento. Username: `^[a-z0-9._-]{3,50}$`. Contraseña de al menos 12 caracteres (P-44). Crea admin activo sin contraseña temporal; al entrar debe configurar el 2FA solo si el ajuste de seguridad lo exige. Los seeders no crean usuarios. |
| Bitácora de logins | Listeners de eventos de auth (`Login`, `Failed`, `Lockout`, `Logout`, `PasswordReset`) → `LoginLogger`. `two_factor_reset` lo registra `ResetTwoFactor`; `password_reset`, `ResetPassword` (el listener de `PasswordReset` se conserva, pero ya nada dispara ese evento); `trusted_device_used`, el paso de login que omite el reto con un dispositivo de confianza. |
| Páginas de error | Vistas propias en `resources/views/errors` (403, 404, 419, 429, 500, 503 y los genéricos `4xx`/`5xx`), todas sobre `errors/layout`, en español, sin detalles técnicos (nunca el mensaje de la excepción) y sin código inline (cumplen la CSP con el CSS de Vite). Un view composer en `AppServiceProvider` elige el layout: el de gestión solo si el host es `GESTION_DOMAIN`; cualquier otro host (sitio, `www`, IP) usa el del sitio (azul BUZA y logo) y nunca enlaza a la gestión. 419 en gestión ofrece "Volver a iniciar sesión"; 429 muestra `auth.throttle`. Con `APP_DEBUG=true` (solo local) los 5xx siguen mostrando la página de depuración. |
| Aislamiento por sucursal | `BranchScope` + Policies + revalidación de sucursal en cada request. |
| Auditoría | `ActivityLogger::log($action, $subject, $properties)` llamado desde Actions. |

### 10.1 CSP y Alpine
- Se usa el paquete npm **`@alpinejs/csp`** en lugar de `alpinejs`. El build estándar evalúa expresiones con `new Function()` y obligaría a `unsafe-eval`; el build CSP no.
- Consecuencia de diseño: los atributos Alpine en Blade solo referencian **propiedades y métodos** de componentes registrados con `Alpine.data()` en `resources/js/components/*`. Nada de expresiones JS inline (`x-on:click="count++"`, operadores, llamadas con lógica): se escribe `x-on:click="increment"` y la lógica vive en el componente.
- Los datos iniciales de un componente se pasan por atributos `data-*` o un `<script type="application/json">` leído por el componente (no ejecutable), nunca con `<script>` inline.
- CSP base (ambos dominios): `default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'`.
- Excepciones implementadas: en local con `npm run dev` se agrega el origen del servidor de Vite (y `ws:`) y `style-src 'unsafe-inline'` para los estilos que inyecta; la página de depuración de errores 5xx (solo con `APP_DEBUG`) se envía sin CSP. Las vistas de error por defecto de Laravel usan `<style>` inline: se reemplazaron por vistas propias en `resources/views/errors` (fila "Páginas de error" de §10). Ajustes previstos: iframe de mapas de Google en el sitio público (`frame-src https://www.google.com`), `connect-src wss://localhost.qz.io:8181` cuando llegue QZ Tray. Las páginas HTML de ticket (`HtmlTicketRenderer`) se sirven con `X-Frame-Options: SAMEORIGIN` y `frame-ancestors 'self'` para el iframe del driver Navegador; el resto de las respuestas sigue con `DENY` / `'none'`. La URL `intent:base64,…#Intent;scheme=rawbt;…` de RawBT es navegación, no requiere excepción de CSP.
- Tailwind genera CSS estático vía Vite: no hay estilos inline que requieran `unsafe-inline` (evitar atributos `style=`; usar clases).

### 10.2 Bloqueo de login (AUT-02) e IP compartida

**Funcionamiento** (`App\Services\Auth\LoginRateLimiter`, registrado en el contenedor en lugar del `LoginRateLimiter` de Fortify; `fortify.limiters.login = null` para que Fortify use `EnsureLoginIsNotThrottled` en el pipeline):
- Solo cuentan los intentos **fallidos** (Fortify llama a `increment()` al fallar). Contadores con ventana de 60 s: usuario+IP (máx. 5) e IP (máx. 20).
- Al alcanzar un máximo se crea un bloqueo de 15 min sobre esa clave. Mientras dura, toda petición de login de esa clave se rechaza antes de validar la contraseña, con el mensaje genérico `auth.throttle` (sin tiempo restante) y un registro `locked` en `login_logs`.
- Un login exitoso limpia el contador y el bloqueo de usuario+IP (`PrepareAuthenticatedSession` y, para logins que pasan por 2FA, el listener `ClearLoginThrottle`). El contador de IP nunca se limpia con un éxito.
- Contadores y bloqueos viven en el store de caché por defecto (`CACHE_STORE=database`).
- `php artisan buza:unlock {ip|username}`: con una IP quita el bloqueo de IP y los de usuario+IP desde esa IP; con un username quita sus bloqueos en todas las IP. Los pares usuario+IP se obtienen de `login_logs` (fallos/bloqueos de los últimos 16 min), porque la caché no permite listar claves.

**Riesgo: varios dispositivos comparten la IP pública de la sucursal**
- 20 fallos en un minuto desde una sucursal (sumando todos sus dispositivos y usuarios) bloquean el login de **toda la sucursal** durante 15 minutos, incluidos usuarios que no se equivocaron. Puede provocarlo un error repetido de varias personas o un dispositivo con una contraseña guardada incorrecta reintentando.
- Mitigaciones: solo cuentan fallos; el éxito limpia el contador usuario+IP; el límite por usuario+IP (5) suele activarse antes que el de IP; `buza:unlock` por SSH para desbloquear de inmediato; la bitácora de accesos permite ver qué usuario/dispositivo provocó el bloqueo.
- Las sesiones ya abiertas no se ven afectadas: el bloqueo solo impide **nuevos** logins.
- **Verificar en staging que `request()->ip()` es la IP real del cliente** (procedimiento en §10.3). Si Hostinger (o un CDN/proxy delante) entrega la IP del proxy, todas las sucursales compartirían una sola IP y el límite de 20 sería global; en ese caso se configura `trustProxies` con los rangos del proxy antes de producción.
- Si el bloqueo por IP resulta disruptivo en la operación, la alternativa a evaluar es subir el límite por IP o excluir IPs fijas de sucursal (configurable), no eliminarlo.

### 10.3 HTTPS, proxies e IP real

**Estado actual**
- `public/.htaccess` redirige `http → https` (301) cuando ni `%{HTTPS}` es `on` ni `X-Forwarded-Proto` es `https`. Esa cabecera la puede mandar cualquier cliente; si la falsea solo evita su propia redirección (la app no la cree: ver abajo) y HSTS la vuelve irrelevante tras la primera visita.
- `URL::forceHttps()` solo en producción: allí todas las URLs generadas son `https` aunque Laravel no detecte el esquema. En staging las URLs siguen el esquema de la petición.
- **Proxies de confianza: ninguno** (default de Laravel; comentario en `bootstrap/app.php`). Laravel ignora `X-Forwarded-For`/`X-Forwarded-Proto` (prueba en `tests/Feature/HttpsTest.php`). Nunca se configura `trustProxies(at: '*')`: cualquiera podría falsear su IP y saltarse el bloqueo por IP de AUT-02 y ensuciar `login_logs`.

**Qué verificar en staging (y repetir en producción tras el primer deploy)**
1. Redirección: `curl -sI http://gestion-dev.buza.click/login` → un solo `301` con `Location: https://gestion-dev.buza.click/login`. Si hay bucle de redirecciones, el proxy de Hostinger termina TLS sin enviar `X-Forwarded-Proto`: revisar con soporte qué cabecera envía.
2. Esquema visto por Laravel: `curl -sI https://gestion-dev.buza.click/login` debe traer `Strict-Transport-Security` (`SecurityHeaders` solo la envía si `request()->isSecure()`), y en el HTML del login el `action` del formulario debe empezar con `https://`. Si falta HSTS, Laravel recibe la petición como `http` desde un proxy.
3. IP real: iniciar sesión y comparar la `ip` de la fila nueva en `login_logs` con la IP pública del equipo (un servicio de "cuál es mi IP"). Repetir desde otra red (datos del celular). Deben coincidir y ser distintas entre sí; si ambas salen iguales o son de un rango privado/del proveedor, hay un proxy o CDN delante.
4. Si 2 o 3 fallan: obtener de Hostinger los rangos de IP de su proxy/CDN y configurar `$middleware->trustProxies(at: [rangos])` en `bootstrap/app.php` (con `headers` limitados a `X-Forwarded-For`, `-Proto`, `-Host`, `-Port`); volver a verificar 1–3 y agregar una prueba con esos rangos. Hacerlo antes de producción.
5. Mientras tanto, no activar el CDN de Hostinger sin repetir esta verificación.

## 11. Configuración y entornos

`config/buza.php`:
```php
return [
    'domains' => [
        'site' => env('SITE_DOMAIN', 'buza.localhost'),
        'gestion' => env('GESTION_DOMAIN', 'gestion.buza.localhost'),
    ],
    'cash_session' => ['scope' => env('CASH_SESSION_SCOPE', 'per_branch_daily')],
    'idle_timeout' => [
        'admin' => (int) env('BUZA_IDLE_ADMIN', 30),
        'staff' => (int) env('BUZA_IDLE_STAFF', 120),
    ],
    'trusted_devices' => ['days' => 30, 'cookie' => 'buza_trusted_device'],
    'ticket' => [
        'paper' => [
            58 => ['dots' => 384, 'columns' => 32, 'printable_mm' => 48],
            80 => ['dots' => 576, 'columns' => 48, 'printable_mm' => 72],
        ],
        'default_paper_width' => 58,
    ],
    'manual_pad' => ['default_folios' => 100, 'paper' => 'letter', 'per_page' => 4],
    'images' => ['slider' => 1920, 'gallery' => 1600, 'product' => 1000, 'thumb' => 400],
];
```
El ancho efectivo de cada ticket es `branches.ticket_paper_width`.

| Variable | Local | Staging | Producción |
|---|---|---|---|
| `APP_ENV` | local | staging | production |
| `APP_DEBUG` | true | false | false |
| `APP_URL` | `http://gestion.buza.localhost` | `https://gestion-dev.buza.click` | `https://gestion.buza.click` |
| `APP_TIMEZONE` | America/Mexico_City | ídem | ídem |
| `SITE_DOMAIN` | `buza.localhost` | `dev.buza.click` | `buza.click` |
| `GESTION_DOMAIN` | `gestion.buza.localhost` | `gestion-dev.buza.click` | `gestion.buza.click` |
| `SESSION_DRIVER` | database | database | database |
| `SESSION_LIFETIME` | 120 | 120 | 120 (≥ mayor `BUZA_IDLE_*`) |
| `BUZA_IDLE_ADMIN` / `BUZA_IDLE_STAFF` | 30 / 120 | 30 / 120 | 30 / 120 |
| `SESSION_DOMAIN` | `null` (host-only) | `null` (host-only) | `null` (host-only) |
| `SESSION_SECURE_COOKIE` | false | true | true |
| `QUEUE_CONNECTION` | sync | sync | sync |
| `CACHE_STORE` | database | database | database |
| `LOG_CHANNEL` | stack | daily | daily |
| `DB_*` | MariaDB LTS local | BD staging | BD producción |
| `MAIL_*` | log | log | log (sin buzón SMTP; no se envían correos, P-14) |

- Staging usa su propia base de datos y nunca datos de producción sin anonimizar (para probar la migración legacy se usa una copia de `buza.db`).
- Staging: sitio con `noindex` y `robots.txt` `Disallow: /`; opcionalmente HTTP Basic Auth en `.htaccess`.
- Antes del primer deploy a staging: verificar la versión de MariaDB de Hostinger y confirmar que no se usa nada fuera de MariaDB ≥ 10.6.

## 12. Ramas y flujo de publicación

```mermaid
flowchart LR
    F[feature/* o bugfix/*<br/>desde develop] -->|PR + pruebas verdes| D[develop]
    D -->|scripts/deploy.sh<br/>DEPLOY_BRANCH=develop| ST[Staging<br/>dev.buza.click<br/>gestion-dev.buza.click]
    ST -->|validación manual| M[main]
    M -->|scripts/deploy.sh<br/>DEPLOY_BRANCH=main| PR[Producción<br/>buza.click<br/>gestion.buza.click]
```

- Todo trabajo se hace en `feature/*` o `bugfix/*` creados desde `develop`. Nunca commits ni push directos a `main`.
- `main` solo recibe merges desde `develop` después de validar en staging.
- Nunca se despliega una rama de funcionalidad ni código sin commit: el deploy publica únicamente el commit de `develop` (staging) o `main` (producción) que ya está en `origin`. El flujo temporal se lanza desde WSL (§13.1), pero el código que llega al servidor siempre sale del repositorio, no de la copia de trabajo.
- Etiquetas de versión (`vX.Y.Z`) en `main`.

## 13. Despliegue en Hostinger (hosting compartido)

Plan Unlimited con SSH, Composer y Git disponibles. Sin root ni procesos permanentes.

### 13.1 Flujo vigente (temporal): deploy manual desde WSL

`scripts/deploy.sh`, ejecutado desde WSL. Se usa mientras no exista el flujo de §13.2.

**Estructura en el servidor**
```
~/apps/buza-prod/            clon de git del repo (rama main), con su .env y storage/
~/apps/buza-staging/         clon de git del repo (rama develop), con su .env y storage/
~/backups/                   respaldos de BD (700), fuera de cualquier carpeta pública
~/.my.cnf                    credenciales de MariaDB para mysqldump (600)
~/domains/buza.click/public_html                -> ~/apps/buza-prod/public
~/domains/buza.click/public_html/gestion        (raíz de gestion.buza.click; resuelve a ~/apps/buza-prod/public/gestion -> public)
~/domains/buza.click/public_html/dev            (raíz de dev.buza.click; resuelve a ~/apps/buza-prod/public/dev -> ~/apps/buza-staging/public)
~/domains/buza.click/public_html/gestion-dev    (raíz de gestion-dev.buza.click; resuelve a ~/apps/buza-prod/public/gestion-dev -> ~/apps/buza-staging/public)
```
`public_html` apunta a `public/` de Laravel (symlink). Ambos dominios de cada entorno sirven el mismo `public/`; Laravel distingue por host.

**Enlace simbólico del subdominio de gestión**

Hostinger fija la raíz de un subdominio dentro del `public_html` del dominio padre (`gestion.buza.click` → `~/domains/buza.click/public_html/gestion`) y no permite apuntarla a otra ruta. Como `public_html` ya es un enlace a `~/apps/buza-prod/public`, esa carpeta es en realidad `~/apps/buza-prod/public/gestion`. Para que el subdominio sirva el mismo `public/` se crea en el servidor, una sola vez por clon:

```bash
cd ~/apps/buza-prod/public
ln -s ../public gestion        # public/gestion -> public
ls -l gestion                  # verificación: gestion -> ../public
```

- `public/gestion` está en `.gitignore`: el enlace existe solo en el servidor y `git pull` no lo toca ni lo borra.
- El enlace es relativo, así que sigue siendo válido aunque cambie la ruta absoluta del clon.
- Efecto colateral inofensivo: `buza.click/gestion/...` también llega a `index.php`, pero con host `buza.click`, que solo atiende las rutas del sitio; las rutas de gestión exigen el host `gestion.buza.click`.
- Con releases atómicos (§13.2) cada release es un directorio nuevo: crear el enlace pasa a ser un paso del deploy, antes de cambiar `current`.

**Subdominios de staging (estructura prevista, pendiente de verificar)**

Staging aún no existe en Hostinger. Se asume el mismo comportamiento: `dev.buza.click` y `gestion-dev.buza.click` son subdominios de `buza.click`, así que sus raíces quedarán en `public_html/dev` y `public_html/gestion-dev`, es decir, **dentro de `~/apps/buza-prod/public/`**. Ahí, las carpetas que cree hPanel se reemplazan por enlaces al `public/` del clon de staging:

```bash
cd ~/apps/buza-prod/public
rmdir dev gestion-dev          # carpetas vacías creadas por hPanel (no usar rm -rf)
ln -s ~/apps/buza-staging/public dev
ln -s ~/apps/buza-staging/public gestion-dev
ls -l dev gestion-dev          # verificación
```

- `public/dev` y `public/gestion-dev` están en `.gitignore`, igual que `public/gestion`.
- Aquí el enlace es absoluto porque apunta fuera del clon de producción.
- Consecuencia a tener en cuenta: el clon de producción aloja la entrada de staging. `buza.click/dev/...` llega al `index.php` de staging con host `buza.click`, que staging no atiende (sus rutas exigen `dev.buza.click` / `gestion-dev.buza.click`), por lo que responde 404.
- **Se verificará al crear staging**: carpeta real que asigna hPanel a cada subdominio y que ambas URLs respondan con la app de staging (`/up` en `gestion-dev`).

**Guardas (el script se detiene si alguna falla)**
1. La rama local es `DEPLOY_BRANCH` (`main` por defecto; `develop` para staging).
2. El árbol de trabajo está limpio (sin cambios sin commit, ni preparados).
3. El HEAD local coincide con `origin/<rama>` (así los assets compilados corresponden al código que publicará el servidor).
4. Tras el `git pull`, el servidor queda exactamente en ese mismo commit.
5. El respaldo de la BD se generó y verificó; sin respaldo no se migra.
6. `set -euo pipefail`: cualquier comando fallido detiene el deploy.

**Pasos**
1. Local: guardas 1–3, `php artisan view:clear` (Tailwind escanea las vistas compiladas y las viejas inflan el CSS) y `npm run build`.
2. `rsync` de `public/build/` al servidor (sin `--delete`, para no romper páginas servidas por el código anterior durante el deploy).
3. SSH: `git pull --ff-only` + guarda 4; `composer install --no-dev --optimize-autoloader --no-scripts`; `php artisan package:discover`.
4. SSH: respaldo de BD (abajo).
5. SSH: `php artisan migrate --force`; `config:cache`, `route:cache`, `view:cache`.
6. Local: `curl --fail` a `/up` del dominio de gestión.

**Uso**
```bash
# Staging
DEPLOY_ENV=staging DEPLOY_BRANCH=develop DEPLOY_PATH=apps/buza-staging \
HEALTH_URL=https://gestion-dev.buza.click/up scripts/deploy.sh

# Producción (desde main, después de validar en staging)
scripts/deploy.sh
```
Requisitos locales: alias SSH `buza-hostinger` en `~/.ssh/config` con llave (sin contraseña interactiva), `rsync`, dependencias npm instaladas. En el servidor: `php` de consola en 8.3 y `composer` en el `PATH`.

**Respaldo antes de migrar**
- `mysqldump --single-transaction --quick --routines --triggers --no-tablespaces <DB_DATABASE> | gzip -9` a `~/backups/buza-<entorno>-<AAAAMMDD-HHMMSS>.sql.gz` (permisos 600). `--no-tablespaces` porque el usuario de hosting compartido no tiene el privilegio `PROCESS`.
- El nombre de la base se lee de `DB_DATABASE` en el `.env` del entorno; las credenciales, de `~/.my.cnf`.
- Se escribe primero a un archivo temporal `.partial`, se verifica (`gzip -t` y contenido no vacío) y solo entonces se renombra. Si algo falla, se borra únicamente el temporal y el deploy se detiene antes de `migrate`.
- Se conservan los últimos 14 respaldos por entorno (`BACKUP_KEEP`); los de otros entornos no se tocan.
- Restaurar: `gunzip -c ~/backups/buza-prod-<fecha>.sql.gz | mysql --defaults-extra-file=~/.my.cnf <DB_DATABASE>`.

**Crear `~/.my.cnf` en el servidor (una vez por cuenta)**
```bash
umask 077
cat > ~/.my.cnf <<'EOF'
[client]
user=<usuario de MariaDB de hPanel>
password=<contraseña>
host=localhost
EOF
chmod 600 ~/.my.cnf
mysql --defaults-extra-file=~/.my.cnf -e 'SELECT 1'   # verificación
```
Si producción y staging usan usuarios distintos, cada entorno necesita su propio archivo. El script solo admite `~/.my.cnf`, así que en ese caso hay que usar un solo usuario con permisos sobre ambas bases, o ampliar el script.

**Limitaciones conocidas del flujo temporal**
- No es atómico: durante `composer install` y `migrate` el código nuevo y el viejo pueden convivir unos segundos.
- Sin rollback automático: se revierte con `git checkout <commit anterior>` en el servidor + restaurar el respaldo si la migración cambió datos.
- Las pruebas no corren en el servidor ni en CI: se ejecutan en local antes del merge.

### 13.2 Meta obligatoria antes de operar las tiendas en producción: GitHub Actions + releases atómicos

Este flujo debe estar funcionando **antes de que Pádel o Reforma operen con el sistema en producción**. A partir de ahí, `scripts/deploy.sh` deja de usarse para producción.

**Estructura en el servidor**
```
~/apps/buza-production/
    releases/20261129-1530/   código de cada versión
    shared/.env               secretos (no versionado)
    shared/storage/           storage persistente (imágenes, logs, framework)
    current -> releases/…     symlink a la versión activa
~/apps/buza-staging/          misma estructura
public_html (ambos dominios)  -> ~/apps/buza-<entorno>/current/public
```

**Proceso**
1. Disparo: push a `develop` → staging; tag en `main` → producción (con aprobación manual del environment).
2. CI: `composer install`, `npm ci && npm run build`, `php artisan test` (Pest contra MariaDB de servicio).
3. Empaquetar artefacto (código + `public/build`, sin `node_modules`, sin `.env`).
4. Subir por SSH a `releases/<timestamp>`.
5. En el servidor: enlazar `shared/.env` y `shared/storage`; crear `public/gestion -> ../public` (§13.1); `composer install --no-dev --optimize-autoloader`; respaldo de BD (mismo procedimiento que §13.1); `php artisan migrate --force`; `php artisan config:cache route:cache view:cache event:cache`; `php artisan storage:link` (primera vez).
6. Cambiar symlink `current` (atómico), verificar `/up` y conservar las últimas 3 releases para rollback.

**Puesta en marcha de producción**
1. Deploy inicial, `buza:create-admin`, seeders de catálogo y sucursales.
2. Importación del historial legacy según el runbook de §13.3 (ensayado antes en staging con el mismo archivo).
3. Confirmar que el flujo de §13.2 está activo para producción.

**Cron (hPanel)**

Un solo cron por entorno, con la frecuencia mínima que permita hPanel (cada minuto si está disponible). El `cd` es necesario para que `artisan` resuelva rutas relativas y el `.env` del clon:
```
# Flujo vigente (§13.1)
* * * * * cd ~/apps/buza-prod && php artisan schedule:run >> /dev/null 2>&1
# Con releases atómicos (§13.2)
* * * * * cd ~/apps/buza-production/current && php artisan schedule:run >> /dev/null 2>&1
```
Si hPanel no permite cada minuto, las tareas se definen con frecuencias que sean múltiplo del intervalo real (las actuales son diarias o mensuales). Verificar en hPanel que `php` del cron es 8.3 (`php -v` en la misma línea de cron la primera vez); si no, usar la ruta absoluta del binario 8.3.

**Tareas en proceso (obligatorio)**

Hostinger tiene deshabilitados `proc_open`/`exec`. `Schedule::command()` lanza el comando como subproceso (`php artisan …`) y fallaría, igual que `Schedule::exec()`. Toda tarea se registra en proceso:
```php
Schedule::call(fn () => Artisan::call('model:prune', ['--model' => [LoginLog::class]]))
    ->name('prune-login-logs')
    ->monthly();
```
Nunca `Schedule::command()`, `Schedule::exec()`, `runInBackground()` ni llamadas a shell. Una prueba (`tests/Feature/SchedulerTest.php`) falla si se registra una tarea que no sea en proceso.

**Tareas del scheduler (`routes/console.php`)**
| Tarea | Frecuencia |
|---|---|
| Detectar sesiones de caja abiertas de días anteriores y avisar en el dashboard | diaria 03:00 |
| Purga de `login_logs` (`prune-login-logs`) y de `activity_logs` (`prune-activity-logs`) con más de 12 meses (`cash_session_adjustments` nunca se purga) | mensual |
| Dump de BD a `storage/app/backups` con rotación. **Pendiente** (no puede usar `mysqldump` desde el scheduler: requiere `exec`). Por ahora basta el respaldo previo a cada deploy (§13.1) más los respaldos diarios automáticos de Hostinger. | diaria |
| Limpieza de `sessions` y `cache` expirados | diaria |

### 13.3 Runbook: importación del historial legacy en producción (P-45)

La copia de `buza.db` se sube fuera del proyecto (por ejemplo `~/legacy-data/buza.db`), nunca dentro del repo ni de `public/`. Cada comando la copia a `storage/app/legacy`, la lee en solo lectura y borra su copia.

**Ahora (antes del lanzamiento)**
1. Respaldo de BD (§13.1).
2. `php artisan buza:import-legacy-catalog ~/legacy-data/buza.db` y revisar el reporte.
3. `php artisan buza:import-legacy-sales ~/legacy-data/buza.db --dry-run`: debe terminar sin "Abortado", con "Sin mapear: ninguno." y la conciliación por mes igual a la del sistema anterior.
4. `php artisan buza:import-legacy-sales ~/legacy-data/buza.db`, confirmar, y guardar el reporte (folios `LEG`, usuarios, conciliación). Queda un registro `legacy.sales_imported` con el SHA-256 de la copia e `import_type = initial`.
5. Revisar el panel con y sin "Incluir ventas legacy".

**Día del lanzamiento, ANTES de la primera venta en `PAD`**
1. Cerrar el sistema anterior (ya no se vende ahí) y tomar una copia nueva de su `buza.db`.
2. Respaldo de BD.
3. `buza:import-legacy-catalog` con la copia nueva solo si se agregaron toppings o tamaños desde la importación anterior (si no, el `--dry-run` lo dirá en "Sin mapear").
4. `buza:import-legacy-sales <copia nueva> --dry-run` y luego sin `--dry-run`: solo agrega lo nuevo (incremental por `id_ext`; `import_type = incremental`). Revisar "Cambios detectados": son filas ya importadas que cambiaron en el origen y no se tocaron.
5. Comprobar en `PAD` que el consecutivo quedó en el máximo folio conservado (lo muestra el reporte: "Consecutivo de PAD: a → b"). Solo entonces abrir la caja y vender.

**Si aborta por el chequeo fail-closed** ("PAD ya tiene ventas que no son del sistema anterior con folio ≤ N (…)")
- No se escribió nada. Significa que ya se vendió en `PAD` con el sistema nuevo y que esos folios chocarían con números del historial.
- Detener las ventas en `PAD` y no borrar ni editar esas ventas ni el consecutivo a mano (anularlas no basta: el chequeo cuenta toda venta regular).
- Anotar los folios del mensaje y registrar el caso como pregunta abierta en `docs/requisitos.md`; se decide el tratamiento (por ejemplo, que las ventas del historial con esos números reciban `LEG`), se implementa y prueba en `feature/*`, se valida en staging y solo entonces se reintenta desde el `--dry-run`. Nunca se modifica el comando directamente en producción.

**Cualquier otro aborto** (sin mapear, filas ilegibles, conciliación) tampoco escribe nada: corregir la causa (normalmente, importar el catálogo de la misma copia) y repetir desde el `--dry-run`.

## 14. Pruebas

- Pest + `pest-plugin-laravel`. BD de pruebas MariaDB (para validar `CHECK`, columnas generadas y bloqueos); SQLite en memoria solo para pruebas unitarias que no tocan BD.
- `tests/Unit`: `Money`, `PriceQuote`, `OrderCalculator`, `DiscountAllocator`, `DiscountLimit`, `PriceResolver`, `TicketDocumentBuilder`, `EscPosTicketRenderer` y `TicketLayout` (bytes esperados, CP850, ancho de 32/48 columnas), `LegacyFolioClassifier`, `LegacyToppingMapper`, enums.
- `tests/Feature`: un archivo por caso de uso (`BranchContextTest`, `BranchManagementTest`, `BranchSeederTest`, `UserManagementTest`, `NavigationTest`, `CompleteSaleTest`, `OpenCashSessionTest`, `RecordCashMovementTest`, `ReopenCashSessionTest` (el cierre anterior queda como fila `reopened` y sobrevive a la purga de bitácora), `AdjustCashSessionTest` (el corte original no cambia), `CaptureManualSaleTest`, `IssueManualFolioBatchTest`, `ImportLegacyTest`, `ImportLegacyCatalogTest` (genera un `buza.db` de prueba en SQLite), `PriceResolverTest`, `PriceManagementTest`, `CatalogManagementTest`, `CatalogAccessTest`, `CatalogDataTest`, `BranchIsolationTest`, `LoginThrottleTest`, `UnlockLoginCommandTest`, `AdminRequiresTwoFactorTest`, `ResetPasswordCommandTest`, `TrustedDeviceTest`, `ErrorPagesTest`, `HttpsTest`, …).
- Pruebas obligatorias de aislamiento: un staff no puede leer ni escribir ventas, cajas ni movimientos de otra sucursal. `BranchIsolationTest` ya cubre la selección (formulario y sesión manipulados) y el `BranchScope`/`BelongsToBranch` mediante el modelo de prueba `tests/Fixtures/BranchScopedRow` (sobre `branch_user`: crear tablas dentro de una prueba rompería la transacción de `RefreshDatabase` en MariaDB). Cada modelo con `BelongsToBranch` agrega sus propios casos.
- `ImportLegacyTest` usa un `buza.db` de muestra con folios `undefined`, `NaN` y duplicados.
- Factories para todos los modelos; estados (`->admin()`, `->staff()`, `->closed()`, `->voided()`, `->manual()`, `->legacy()`).
- JavaScript: `npm run test:js` (runner integrado de Node, sin dependencias) en `tests/js`: driver Navegador con un `document` simulado (nunca se queda esperando) y flujo de cobro e impresión de `posOrder`.
- Los drivers JS de impresión se prueban además manualmente con la Easytime MP210 en PC (USB) y tablet (RawBT) usando la página de prueba, antes de cada release que toque impresión.

## 15. Dependencias previstas

| Paquete | Uso |
|---|---|
| `laravel/fortify` | Login, throttling, 2FA TOTP, cambio de contraseña (vistas propias en Blade). Sin recuperación por correo (P-14). Desde la v1.44 instala como dependencia obligatoria `laravel/passkeys` (pre-1.0) y librerías WebAuthn; la feature `passkeys()` **no** se habilita y su tabla no se crea. |
| `intervention/image` (v3) | Redimensionar y convertir a WebP. |
| `mike42/escpos-php` | Generar bytes ESC/POS (incluido logo rasterizado) en memoria. Validar compatibilidad con PHP 8.3 al instalar; si falla, generador propio en `app/Services/Printing` (sección 8.1). |
| `barryvdh/laravel-dompdf` | PDF del talonario. |
| `pestphp/pest`, `pestphp/pest-plugin-laravel` | Pruebas. |
| `laravel/pint` | Estilo de código. |
| `@alpinejs/csp` (npm) | Interactividad compatible con CSP estricta. |
| `tailwindcss` (npm, vía Vite) | Estilos. |

Cualquier dependencia adicional se propone y justifica antes de instalarla.

## 16. Bitácora de actividad (BIT, P-41)

- `App\Services\Audit\ActivityLogger::log(ActivityAction, ?Model $subject, array $properties, ?User $user, ?int $branchId)` es el único que escribe `activity_logs`. Usuario: el dado o el autenticado (nulo en consola). Sucursal: la dada, el `branch_id` del sujeto o el sujeto si es una sucursal. IP: `request()->ip()`, igual que `login_logs`. Filtra por nombre, en cualquier nivel, claves con `password`, `token`, `secret`, `two_factor`, `recovery`.
- `diff($before, $after)` deja solo lo que cambió; `snapshot($model, $keys)` toma atributos sin los `$hidden`.
- Se llama desde las Actions, dentro de su transacción. Excepciones: `App\Actions\Fortify\UpdateUserPassword` (`user.password_changed`) y el listener `RecordOwnTwoFactorChanges` (eventos de Fortify `TwoFactorAuthenticationConfirmed`/`Disabled`, solo si el autenticado es el mismo usuario).
- Acciones en `App\Enums\ActivityAction` (`entidad.verbo`, con etiqueta en español); el filtro "entidad" es el prefijo. `subject_type` usa el `morphMap` de `AppServiceProvider` (`user`, `branch`, `product`, `size`, `topping`, `topping_category`, `sale`, `cash_session`, `cash_movement`); precios y ajustes no tienen sujeto.
- Retención: `ActivityLog` es `MassPrunable` (12 meses), tarea `prune-activity-logs` mensual con `Schedule::call()` + `Artisan::call('model:prune')`.

## 17. Catálogo por categorías (P-42)

- **Modelos:** `ProductCategory` (`kind` = `CategoryKind::IceCream|Fixed`, `iceCream()`, scopes `active`/`ordered`), `Product` (`category`, `price`, `money()`, `branchPrices`, scopes `fixedPrice`/`iceCream`), `BranchProductPrice`, trait `AvailableInBranches` (`branches()`, `isAvailableIn()`, scope `availableIn(Branch)`) en `Product` y `Size`. `SaleItem::$kind` usa el mismo enum.
- **Actions** (todas registran en la bitácora con antes/después): `Catalog/CreateCategory`, `Catalog/UpdateCategory` (`category.created|updated|activated|deactivated`), `CreateProduct`/`UpdateProduct` (categoría y disponibilidad; `product.availability_updated` aparte), `CreateSize` (solo las modalidades que se venden) y `UpdateSize` (`size.availability_updated`). La disponibilidad la guarda `Services/Catalog/BranchAvailability`; los formularios la validan con el trait `ValidatesAvailability` y la parcial `catalog/_availability`. Precios: `UpdateBasePrices` (también "Se vende" y precios fijos), `SetBranchPrices` (también overrides de productos), `ApplyBasePriceToAllBranches` (también un producto).
- **POS:** `posOrder` muestra pestañas por categoría (`tabs`), agrega productos fijos (`addFixed`, suma si ya están en la orden), cantidad con `incrementLine`/`decrementLine` y envía `kind` en cada línea. Sin expresiones inline (build CSP).
- **Ticket y corte:** las líneas fijas se imprimen "2 x Brownie" con el importe de la línea y "$35.00 c/u" debajo si hay más de una pieza; la copia de caja agrupa por producto. `CashSessionSummaryBuilder` agrega `summary.categories` (piezas e importe por categoría); tamaños y modalidades solo de helados; "Helados" cuenta solo helados.
- **Reportes:** `SalesReport` agrega `other_items`, `categories` y calcula el promedio por helado con el neto de las líneas de helado; `ProductMixReport` agrega `pieces`, `product_categories` y la categoría de cada producto; tamaños y modalidades solo de helados. CSV: detalle "2 x Brownie" y columna "Otras piezas" en ventas y por día.
- **Seeders:** `CatalogSeeder` solo en local y testing; ninguno sobrescribe datos existentes ni agrega precios nuevos.

## 18. Historial de ventas legacy (P-45)

- **Comando:** `buza:import-legacy-sales {ruta} [--dry-run] [--force]` (`Console/Commands/ImportLegacySales`); pide confirmación salvo `--dry-run` o `--force`; sale con error si aborta. Runbook de producción en §13.3.
- **Servicios** (`app/Services/Legacy`): `LegacySalesReader` (lee y valida las filas), `LegacySalePlanner` (plan sin escribir: agrupación, mapeo, toppings, importes, cambios), `LegacyFolioAssigner` (folios `PAD`/`LEG`), `LegacySalesImporter` (fail-closed, transacción con `BranchContext::runFor(PAD)`, usuarios, inserción, consecutivo, conciliación y bitácora) y `LegacySalesReport` (reporte y resumen para la bitácora). `--dry-run` corre todo menos la transacción.
- **Modelo:** `Sale::isLegacy()` y scope `notLegacy()`; `User::LEGACY_USERNAME_PREFIX` (`legacy.` reservado en `UserRequest` y `buza:create-admin`).
- **REP-06:** `ReportRequest::includeLegacy()` (`include_legacy`, verdadero si no viene); `CompletedSales::query(..., $includeLegacy)` lo aplica para `SalesReport`, `ProductMixReport`, `DiscountReport` y `SalesCsvExporter`; la casilla vive en la parcial `gestion/admin/_filters` (oculto `0` + casilla `1`).
- **Solo lectura:** `VoidSale` rechaza una venta legacy; el controlador de impresión del admin responde 403; el binding `{sale}` del POS usa `Sale::notLegacy()` (404).

## 19. Toppings sueltos (P-47)

- **Tipo de línea:** `App\Enums\SaleLineKind` (`IceCream`, `Fixed`, `Topping`) es el cast de `SaleItem::$kind`; `CategoryKind` queda para las categorías de producto. `SaleItem::isIceCream()` ahora es estricto (antes, "todo lo que no sea fijo"); `isFixed()`, `isTopping()`, `standaloneTopping()` y `standaloneLabel()` ("Kiwi (extra endulzado)", con `ToppingCategory::extraLabel()`).
- **Camino de la línea:** `StoreSaleRequest` acepta `{kind: 'topping', topping_id, category, quantity}` → `OrderBuilder::toppingLine()` (topping activo de esa categoría, precio de extra efectivo > $0 vía `PriceResolver::extraPrices()`, cantidad 1–99) → `PricedLine` sin producto con `standalone` y un `FixedQuote(…, SaleLineKind::Topping)` → `CalculatedOrder` (el descuento se prorratea igual; `standaloneToppingsCount()`) → `CompleteSale::storeLine()` guarda la línea y su único hijo `standalone`; `ensureOneStandalone()` lanza `LogicException` si no.
- **POS:** `PosCatalog` agrega la pestaña sintética `TOPPINGS_TAB` después de Helados y, por categoría, `standalone` (precio > $0) y `extraLabel`. `posOrder.js`: `standaloneSections`, `addStandalone()`, `standaloneLine()`, encabezados plegables (`openStandalone`, se repliegan en `resetOrder()`) y `isQuantityLine()` (fijo o topping) para los botones de cantidad.
- **Ticket y corte:** `TicketDocumentBuilder::quantityItemBlocks()` sirve a fijos y sueltos; la copia de caja los agrupa aparte y no los suma a "Toppings". `CashSessionSummaryBuilder` agrega `summary.standalone` (`count`, `total`) y `standalone`/`standalone_total` por topping; los cortes anteriores sin esas llaves se muestran igual. `ticket.css` deja que la etiqueta de una fila se parta (`min-width: 0`) sin mover el importe.
- **Reportes:** `SalesReport` agrega `topping_items`; `ProductMixReport` cuenta `standalone` (por la cantidad de la línea) y `standalone_total`, y deja los sueltos fuera de "por producto"; `SalesCsvExporter` agrega la columna "Toppings sueltos" en ventas y por día.

