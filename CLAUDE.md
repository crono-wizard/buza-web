# CLAUDE.md — BUZA web

POS multi-sucursal y sitio público de BUZA (Greek Frozen Yogurt), reescritura en Laravel del sistema Flask/SQLite.

## Documentación de referencia
Leer antes de implementar cualquier funcionalidad:
- `docs/inventario-legacy.md` — qué hace hoy el sistema y qué bugs no replicar.
- `docs/requisitos.md` — requerimientos (RF/RNF), historias de usuario y **preguntas abiertas `P-xx`**.
- `docs/modelo-datos.md` — tablas, constraints e índices.
- `docs/arquitectura.md` — capas, carpetas, rutas por dominio, permisos, deploy.

Si una tarea depende de una pregunta abierta `P-xx` sin resolver, se señala y se pregunta antes de implementar; no se asume.

## Sistema legacy
- `/mnt/c/buza` es **solo lectura**. Nunca modificar, mover ni ejecutar nada ahí.

## Stack
- Laravel 12, PHP 8.3, MariaDB (misma versión que Hostinger), Blade + Vite.
- Hosting compartido Hostinger: sin root, sin procesos permanentes, sin websockets, sin colas persistentes. Scheduler vía cron. Eventos síncronos (`QUEUE_CONNECTION=sync`).
- Dominios: `buza.click` (sitio público) y `gestion.buza.click` (aplicación), un solo proyecto con rutas por dominio.
- Entornos: local (WSL) → staging (`dev.buza.click`) → producción. **Nunca se publica de local a producción.**

## Arquitectura y principios
- Laravel MVC + capa de **Actions** (casos de uso con efecto, un `handle()`) y **Services** (lógica reutilizable sin estado de request).
- Sin Repository salvo justificación explícita: Eloquent cumple ese rol; preferir query scopes.
- KISS, YAGNI, DRY, SoC. Nada de abstracciones "por si acaso".
- Archivos pequeños con una sola responsabilidad. Controladores delgados.
- Multi-sucursal con `branch_id` y `BranchScope` (falla cerrado). Nunca una tabla por sucursal.
- Dinero en `DECIMAL(10,2)` y cálculos centralizados en `app/Services/Pricing`. Nunca `float` para dinero.
- Los importes, folios, fechas y horas los calcula siempre el servidor; nunca confiar en valores del cliente.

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
- Reglas de dinero (precios, descuentos, prorrateo, pago mixto), folios y aislamiento por sucursal con pruebas exhaustivas.
- Las pruebas deben pasar antes de dar una funcionalidad por terminada.

## Git
- Ramas: `main` (producción), `develop` (integración / staging), `feature/<nombre>`, `bugfix/<nombre>` desde `develop`.
- Conventional Commits: `feat:`, `fix:`, `docs:`, `refactor:`, `test:`, `chore:`, `style:`, `perf:`.
- Commits pequeños y enfocados. No commitear `.env` ni secretos.
- No hacer commit, push ni merge sin que se pida.

## Seguridad
- Desde el inicio, no "después": autorización en servidor (Policies/Gates), CSRF, validación con FormRequest, escape en Blade (`{{ }}`; `{!! !!}` prohibido salvo justificación).
- Rate limiting y bloqueo en login, 2FA obligatorio para admin, sesiones con expiración, HTTPS forzado, cookies `Secure`/`HttpOnly`, bitácora de logins.
- `gestion.buza.click` siempre `noindex` y bloqueado en `robots.txt`. El sitio público nunca enlaza a la gestión.
- Optimización solo después de que funcione y esté probado.

## Forma de trabajo
- Cambios incrementales: **proponer → esperar confirmación → aplicar**.
- Antes de agregar una dependencia, proponerla con su justificación.
- Si algo es ambiguo, preguntar o registrarlo como pregunta abierta en `docs/requisitos.md`.
- Mantener la documentación de `docs/` al día cuando una decisión cambie.

## Idioma y UI
- Código (clases, métodos, variables, tablas, columnas, nombres de rutas) en **inglés**.
- Interfaz, mensajes al usuario, URLs visibles y documentación en **español**.
- **Sin emojis** en la interfaz.
- Vocabulario: "Mixto" para la modalidad de toppings de ambas categorías, "pago mixto" para efectivo + tarjeta, "Combinado" solo para el tipo de helado.
