# CLAUDE.md — BUZA web

POS multi-sucursal y sitio público de BUZA (Greek Frozen Yogurt), reescritura en Laravel del sistema Flask/SQLite.

## Documentación de referencia
Leer antes de implementar cualquier funcionalidad:
- `docs/inventario-legacy.md` — qué hace hoy el sistema y qué bugs no replicar.
- `docs/requisitos.md` — requerimientos (RF/RNF), historias de usuario, **decisiones** (sección 6) y **preguntas abiertas** (sección 7).
- `docs/modelo-datos.md` — tablas, constraints, índices y migración del legacy.
- `docs/arquitectura.md` — capas, carpetas, rutas por dominio, permisos, impresión, deploy.

Si una tarea depende de una pregunta abierta `P-xx` sin resolver, se señala y se pregunta antes de implementar; no se asume.

## Sistema legacy
- `/mnt/c/buza` es **solo lectura**. Nunca modificar, mover ni ejecutar nada ahí. Para probar la migración se usa una copia de `buza.db`.

## Stack
- Laravel 12, PHP 8.3, MariaDB. Desarrollo local con MariaDB LTS estable; el código se limita a funciones de **MariaDB ≥ 10.6**.
- Blade + Vite + **Tailwind CSS** + **Alpine.js con el build `@alpinejs/csp`**.
- Hosting compartido Hostinger (SSH, Composer y Git disponibles): sin root, sin procesos permanentes, sin websockets, sin colas persistentes. Scheduler vía cron. Eventos síncronos (`QUEUE_CONNECTION=sync`).
- Hostinger tiene deshabilitados `proc_open`/`exec`: toda tarea programada corre **en proceso** con `Schedule::call()` + `Artisan::call()`. Nunca `Schedule::command()`, `Schedule::exec()` ni llamadas a shell desde la app.
- `SESSION_DRIVER=database` (necesario para invalidar sesiones de usuarios desactivados).
- Dominios: `buza.click` (sitio) y `gestion.buza.click` (gestión); staging `dev.buza.click` y `gestion-dev.buza.click`. Un solo proyecto con rutas por dominio.
- Entornos: local (WSL) → staging → producción. **Nunca se publica de local a producción.**

## Arquitectura y principios
- Laravel MVC + capa de **Actions** (casos de uso con efecto, un `handle()`) y **Services** (lógica reutilizable sin estado de request).
- Sin Repository salvo justificación explícita: Eloquent cumple ese rol; preferir query scopes.
- KISS, YAGNI, DRY, SoC. Nada de abstracciones "por si acaso".
- Archivos pequeños con una sola responsabilidad. Controladores delgados.
- Multi-sucursal con `branch_id` y `BranchScope` (falla cerrado). Nunca una tabla por sucursal.
- Dinero en `DECIMAL(10,2)` y cálculos centralizados en `app/Services/Pricing`. Nunca `float` para dinero.
- Ningún precio nuevo en código ni semillas; los precios se capturan desde la app. Los seeders nunca sobrescriben datos existentes (nada de `updateOrCreate` sobre precios) y `CatalogSeeder` solo corre en local y testing.
- Los importes, folios, fechas y horas los calcula siempre el servidor; nunca confiar en valores del cliente.
- Cortes de caja cerrados nunca se sobrescriben: los cambios posteriores generan ajustes (`cash_session_adjustments`) y el corte se muestra como "Ajustado".
- Tickets y cortes: un solo `TicketDocument` renderizado a HTML y a ESC/POS; los drivers de impresión (navegador, RawBT, QZ Tray futuro) viven en `resources/js/printing` y son intercambiables. iPad/iOS fuera de alcance.

## Alpine y CSP
- Usar siempre `@alpinejs/csp`, nunca `alpinejs`. La CSP no permite `unsafe-eval` ni scripts inline.
- En Blade, los atributos Alpine solo referencian propiedades o métodos de componentes registrados con `Alpine.data()` en `resources/js/components/`. Sin expresiones JS inline.
- Datos iniciales por `data-*` o `<script type="application/json">`; nunca `<script>` inline ejecutable ni atributos `style=`.

## Flujo por funcionalidad
Orden obligatorio, una funcionalidad a la vez:
1. Migración
2. Modelo (relaciones, casts, scopes, factory)
3. Service / Action
4. FormRequest
5. Controlador
6. Vista
7. Prueba (Pest)

## Pruebas
- Pest. Cada caso de uso tiene al menos una prueba.
- Reglas de dinero (precios, descuentos y tope, prorrateo, pago mixto, movimientos de efectivo), folios (regular, manual, legacy), generación ESC/POS y aislamiento por sucursal con pruebas exhaustivas.
- Las pruebas deben pasar antes de dar una funcionalidad por terminada.

## Git
- Ramas: `main` (producción), `develop` (integración / staging), `feature/<nombre>` y `bugfix/<nombre>` creadas desde `develop`.
- **Nunca hacer commit ni push a `main`.** Todo trabajo se hace en `feature/*` o `bugfix/*` desde `develop`; `main` solo recibe merges desde `develop` tras validar en staging.
- **Regla permanente: Claude Code nunca ejecuta `git commit`, `git push`, `git merge` ni `git rebase`.** Solo puede usar `git status`, `git diff` y `git log` para revisar.
- Al terminar cada tarea, Claude Code propone el mensaje de commit (Conventional Commits) y el usuario hace el commit y el push.
- Conventional Commits: `feat:`, `fix:`, `docs:`, `refactor:`, `test:`, `chore:`, `style:`, `perf:`.
- Commits pequeños y enfocados. No commitear `.env` ni secretos.

## Seguridad
- Desde el inicio, no "después": autorización en servidor (Policies/Gates), CSRF, validación con FormRequest, escape en Blade (`{{ }}`; `{!! !!}` prohibido salvo justificación).
- Rate limiting y bloqueo en login, 2FA para admin configurable (Ajustes > Seguridad, desactivado por defecto; P-44) y opcional para staff, contraseña mínima de 12 caracteres para admin y 10 para staff, sin recuperación por correo (la contraseña la restablece un admin o buza:reset-password), sesiones con expiración, HTTPS forzado, cookies `Secure`/`HttpOnly`, CSP estricta, bitácora de logins.
- `gestion.buza.click` siempre `noindex` y bloqueado en `robots.txt`. El sitio público nunca enlaza a la gestión.
- Optimización solo después de que funcione y esté probado.

## Forma de trabajo
- Cambios incrementales: **proponer → esperar confirmación → aplicar**.
- Antes de agregar una dependencia, proponerla con su justificación.
- Si algo es ambiguo, preguntar o registrarlo como pregunta abierta en `docs/requisitos.md`.
- Mantener la documentación de `docs/` al día cuando una decisión cambie (resueltas pasan a "Decisiones" con fecha).

## Idioma y UI
- Código (clases, métodos, variables, tablas, columnas, nombres de rutas) en **inglés**.
- Interfaz, mensajes al usuario, URLs visibles y documentación en **español**.
- **Sin emojis** en la interfaz.
- Vocabulario: "Mixto" para la modalidad de toppings de ambas categorías, "pago mixto" para efectivo + tarjeta, "Combinado" solo para el tipo de helado.
