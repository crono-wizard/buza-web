# Inventario del sistema legacy (BUZA Flask/SQLite)

> Fuente: `/mnt/c/buza` (solo lectura). Archivos revisados: `server.py`, `auth.py`, `usuarios.py`, `toppings.py`, `ventas.py`, `tamanos.py`, `sync.py`, `db.py`, `utils.py`, `recuperar.py`, `index.html`, `login.html`, `js/script.js`, `BUZA.bat`, `instalar.bat`, `.env.example`, `README.txt`, `requirements.txt`.
>
> Marcadores usados en este documento:
> - **[DESAPARECE]**: no existirá en la versión web.
> - **[CAMBIA]**: existe en la versión web pero con otro comportamiento.
> - **[BUG]**: defecto detectado en el legacy que no debe replicarse.

---

## 1. Resumen

Sistema de punto de venta de una sola sucursal (la que en la versión web será Pádel, `PAD`, destino de la migración del historial) que corre en la PC de la tienda:

- Backend Flask en `127.0.0.1:5000` con blueprints `auth`, `usuarios`, `toppings`, `ventas`, `tamanos`; `sync` empuja ventas a Supabase.
- Base de datos SQLite (`buza.db`), creada y migrada al arrancar (`db.init_db()`).
- Frontend estático (`index.html` + `js/script.js`, ~1700 líneas de JS vanilla) servido por el mismo Flask. Comunicación vía `fetch` JSON con cookie de sesión.
- Impresión de tickets con `window.print()` sobre un `<div id="print-area">`.
- Respaldo offline en `localStorage` del navegador.
- Arranque diario con `BUZA.bat`.

## 2. Componentes de infraestructura

| Componente | Qué hace | Estado en la web |
|---|---|---|
| `server.py` | Registra blueprints, sirve archivos estáticos, `/ping`, `/tiempo`, `/logs`, arranca hilo de sync periódico. | [CAMBIA] Laravel. |
| `db.py` | Conexión SQLite, `.env` loader casero, `SECRET_KEY` (si falta, genera una temporal), creación/migración de tablas, semillas de toppings y tamaños, `log_action()`. | [CAMBIA] Migraciones y seeders de Laravel. |
| `utils.py` | `now_cdmx()` con offset fijo UTC-6; `hash_pw()` = SHA-256 sin sal. | [CAMBIA] Zona `America/Mexico_City`; bcrypt/argon2 de Laravel. |
| `sync.py` | Cola `sync_queue`, hilo por venta + hilo periódico cada 60 s, upsert a Supabase `ventas?on_conflict=id_ext`, máximo 50 intentos. | [DESAPARECE] |
| `recuperar.py` | Script manual: compara `ventas` locales vs Supabase por `id_ext` y reenvía faltantes (`--listar`, `--forzar`). | [DESAPARECE] |
| Dashboard Netlify | Referido en el encargo; **no está en `/mnt/c/buza`**. Se asume que leía de Supabase para consulta remota de ventas. | [DESAPARECE] Lo reemplaza el modo Administración. |
| `BUZA.bat` | Arranca `python server.py` minimizado y abre `http://localhost:5000`. | [DESAPARECE] |
| `instalar.bat` | `pip install flask flask-cors requests tzdata`. | [DESAPARECE] |
| `.env` | `SUPABASE_URL`, `SUPABASE_KEY`, `BUZA_DB`, `BUZA_SYNC`, `SECRET_KEY`. | [CAMBIA] `.env` de Laravel (sin Supabase). |
| `localStorage` offline | Guarda cada venta en `buza_ventas_<fecha>` y el folio en `buza_folio`; botón "Sync (n pendientes)". | [DESAPARECE] La web requiere conexión. Plan B: talonario físico y captura posterior de ventas manuales (decisión P-07, requisitos MAN-01 a MAN-06). |
| Indicador de servidor | Punto verde/rojo en el header, `ping` cada 10 s. | [DESAPARECE] (o se reduce a aviso de "sin conexión"). |
| Reloj de servidor | `/tiempo` devuelve hora CDMX; el cliente calcula un offset y lo usa para fecha/hora de ventas. | [CAMBIA] La fecha/hora la pone siempre el servidor. |

## 3. Pantallas

### 3.1 Login (`login.html`)
- Campos usuario y contraseña. Enter en usuario pasa a contraseña; Enter en contraseña envía.
- Usuario se normaliza a minúsculas y sin espacios.
- Errores: "Completa usuario y contraseña", "Usuario o contraseña incorrectos", "No se pudo conectar al servidor".
- Sin límite de intentos, sin bloqueo, sin 2FA. **[CAMBIA]**

### 3.2 Header (`index.html`)
- Logo, marca "BUZA Greek Frozen Yogurt", estado del servidor, botón de sync, nombre del vendedor, "Cambiar PW", "Salir", etiqueta "Uso interno".
- El fallback del logo inserta un emoji. **[CAMBIA]** (regla: sin emojis en la interfaz).

### 3.3 Pestañas
| Pestaña | Visible para | Contenido |
|---|---|---|
| Nueva Orden | todos | Configurador de helado + orden actual + vista previa de ticket. |
| Corte de Caja | todos | Resumen y tabla de ventas de una fecha, desglose, imprimir corte, reimprimir, borrar día (admin). |
| Toppings | todos | CRUD de toppings con filtro por categoría. |
| Estadísticas | admin | Métricas del mes. |
| Tamaños | admin | CRUD de tamaños, precios por categoría y precios de extras. |
| Usuarios | admin | CRUD de usuarios + log de actividad (últimos 100). |

La visibilidad de pestañas admin se controla solo ocultando botones en el cliente; los endpoints sí validan rol (salvo toppings, ver 5.4).

### 3.4 Nueva Orden — configurador
1. **Tipo de helado** (radio, fijo en HTML): `Natural`, `Sabor`, `Combinado`.
2. **Tamaño** (radio, generado desde `/tamanos`): por defecto `Chico`, `Grande`.
3. **Modalidad de toppings** (radio): `sin`, `endulzados`, `sanisimos`, `combinados`.
4. Al elegir modalidad con toppings:
   - Se muestra "N incluidos" según tamaño + modalidad (`precios_tam.incluidos`).
   - Chips de toppings de la categoría (en `combinados` se muestran **todos** los toppings activos).
   - Se bloquean chips al alcanzar el número de incluidos.
   - Contadores de extras: endulzado (+$10 c/u) y sanísimo (+$15 c/u), rango 0–10 cada uno.
   - Si un contador > 0 aparece una sección de chips para elegir qué extras; el número seleccionable se limita al contador.
5. **Nota del helado** (texto libre: alergias, indicaciones).
6. **Desglose** en vivo: precio base, toppings elegidos, extras, subtotal.
7. Botones "Agregar a orden" (exige tipo y tamaño) y "Limpiar selección".

### 3.5 Nueva Orden — orden actual
- Lista multi-helado con botón para quitar cada línea.
- Badge `FOLIO #NNN` con el próximo folio.
- Descuento opcional por orden: tipo `porcentaje` o `monto`, valor, botón "Quitar descuento".
- Muestra Subtotal / Descuento / TOTAL ORDEN.
- Método de pago: `efectivo` (default), `tarjeta`, `combinado`. En combinado, dos campos (efectivo y tarjeta) que se autocompletan: al teclear uno, el otro = total − tecleado.
- "Generar e Imprimir Ticket" y "Cancelar orden" (con confirmación).
- Vista previa del ticket en texto monoespaciado.

### 3.6 Corte de Caja
- Selector de fecha (default hoy), botones Ver, Imprimir corte, Borrar día (solo admin).
- Tarjetas: Total bruto y Descuentos (solo si hubo descuentos), Total del día, Órdenes, Ticket promedio, Extras vendidos, Efectivo, Tarjeta.
- Tabla por **línea** de venta: Folio, Hora, Tipo, Tamaño, Topping, Pago, Vendedor, Total y botón Reimprimir (solo en la última línea de cada folio).
- Panel de desglose: conteo por tipo de helado, por tamaño, por modalidad de topping.
- Si el servidor no responde, toma las ventas de `localStorage`.

### 3.7 Toppings
- Tabla ID / Nombre / Categoría / Acciones (Editar, Eliminar).
- Filtros: Todos, Sanísimos, Endulzados.
- Modal agregar/editar: nombre + categoría (`sanisimos` | `endulzados`).

### 3.8 Estadísticas (admin)
- Selector de mes (`YYYY-MM`).
- Tarjetas: Total del mes, Órdenes, Ticket promedio, Extras vendidos.
- Top 15 toppings más vendidos (barra proporcional).
- Distribución por tipo de helado, tamaño y modalidad de topping con porcentaje.

### 3.9 Tamaños (admin)
- Tabla: Nombre, Precio base, Endulzados, Sanísimos, Combinados (precio + incluidos), Acciones (Editar, Desactivar/Reactivar).
- Filtros: Activos, Inactivos, Todos.
- Modal: nombre, precio base (sin toppings), orden, y para cada modalidad precio + incluidos. Advierte si dos tamaños activos comparten "orden".
- Sección Extras: precio del extra endulzado y del extra sanísimo (globales, no dependen del tamaño).

### 3.10 Usuarios (admin)
- Tabla: Usuario, Rol, Estado, Creado, Acciones (Desactivar/Reactivar, Reset PW). El usuario `admin` no tiene acciones.
- Modal nuevo usuario: username + rol (`user` | `admin`). Contraseña temporal fija `buza1234`, se muestra en un `alert`.
- Log de actividad: Fecha/Hora, Usuario, Acción, Detalle.

### 3.11 Modal Cambiar contraseña
- Actual, nueva, confirmar. Mínimo 4 caracteres. **[CAMBIA]**

## 4. Reglas de negocio

### 4.1 Precios
- **Sin toppings**: `tamanos.precio_base` (Chico 75, Grande 80).
- **Con toppings**: `precios_tam.precio` según tamaño y modalidad:

  | Tamaño | Endulzados | Sanísimos | Combinados |
  |---|---|---|---|
  | Chico | $85 (2 incl.) | $95 (2 incl.) | $95 (2 incl.) |
  | Grande | $105 (3 incl.) | $115 (2 incl.) | $115 (2 incl.) |

- **Extras**: `config.extra_dul` = 10 y `config.extra_san` = 15 por unidad; solo aplican si la modalidad no es `sin`.
- `subtotal_línea = precio_modalidad + qty_extra_dul × extra_dul + qty_extra_san × extra_san`.
- El **tipo de helado** (Natural/Sabor/Combinado) **no afecta el precio**.
- Hay una tabla de precios de respaldo hardcodeada en `script.js` (`P`) usada si `/tamanos` falla. **[DESAPARECE]**

### 4.2 "Combinado": tres significados distintos
El legacy usa la misma palabra para tres cosas. La versión web debe distinguirlas con nombres diferentes:

| Contexto | Valor legacy | Significado |
|---|---|---|
| Tipo de helado | `Combinado` | Mezcla de yogurt natural + sabor. |
| Modalidad de toppings | `combinados` | Toppings de ambas categorías (precio como sanísimos). |
| Método de pago | `combinado` | Parte efectivo, parte tarjeta. |

### 4.3 Toppings incluidos y extras
- Los incluidos se toman de `precios_tam.incluidos`. El cliente bloquea la selección al alcanzar el límite, pero **puede elegir menos** sin restricción.
- En `combinados` se muestran todos los toppings activos; como los toppings "ambos" existen dos veces (una por categoría), aparecen duplicados. **[BUG]**
- Los extras se cobran por contador, no por toppings seleccionados: se puede cobrar un extra sin elegir cuál. El servidor no valida nada de esto.
- `qty_top` se guarda con el número de incluidos permitidos, no con los realmente elegidos.

### 4.4 Descuentos (por orden, prorrateados por línea)
- Porcentaje: `round(subtotal_orden × pct / 100)`; `pct` acotado a 0–100.
- Monto: `round(min(valor, subtotal_orden))`.
- El descuento total siempre queda en **pesos enteros**.
- Prorrateo (`prorratearDescuento`): cada línea recibe `round(subtotal_línea / subtotal_orden × descuento_total)`; el residuo de redondeo se suma a la **última línea** para que la suma cuadre exacta.
- Cada línea guarda `descuento_tipo`, `descuento_valor` (el capturado, repetido en todas las líneas) y `descuento_monto` (su parte prorrateada). `total_línea = subtotal_línea − descuento_monto`.
- No hay restricción de quién puede aplicar descuentos ni motivo. **[CAMBIA]** Motivo obligatorio y tope configurable para staff (decisión P-05, requisito POS-05).

### 4.5 Pago
- `pago` se guarda en cada línea.
- Efectivo: `pago_efectivo = total_línea`; tarjeta: `pago_tarjeta = total_línea`.
- Combinado: cada línea recibe `round(pago_x / total_orden × total_línea, 2)` (centavos). La suma por línea **puede no cuadrar** con lo capturado. **[BUG]**
- No se valida que efectivo + tarjeta = total. No se captura monto recibido ni cambio.

### 4.6 Folios
- `config.ultimo_folio` es un contador global entero.
- `GET /folio` devuelve `ultimo + 1` (el "próximo") sin reservarlo; `POST /folio/confirmar` incrementa.
- El folio se muestra con 3 dígitos (`#001`) y se guarda como **texto** en `ventas.folio`.
- Secuencia al imprimir: `window.print()` → callback inmediato → `confirmarFolio` → guardar líneas → pedir próximo folio. El folio se incrementa **aunque el usuario cancele el diálogo de impresión**.
- **[BUG] Folios duplicados**: el folio se lee antes y se confirma después, sin reserva atómica. Dos navegadores (o un navegador con folio viejo) usan el mismo número. Explica el folio 1440 duplicado.
- **[BUG] Folios `undefined`/`NaN`**: si `obtenerProximoFolio` falla o la sesión expira, `folioActual` queda `null/undefined`; también el fallback offline (`parseInt(localStorage.buza_folio)`) puede producir `NaN`. El valor se guarda tal cual porque el servidor no valida.
- **[BUG] Folios divergentes offline**: el contador offline en `localStorage` no se sincroniza con el del servidor.
- Tratamiento en la migración (decisión P-02): los folios inválidos y todas las ocurrencias de folios repetidos reciben folio `LEG-…`, conservando el original en `legacy_folio`.

### 4.7 Identificador externo y deduplicación
- `id_ext = fecha_folio_línea` (ej. `2025-06-01_123_0`). `ventas.id_ext` es `UNIQUE` y se inserta con `INSERT OR IGNORE`.
- **[BUG] Pérdida silenciosa de ventas**: si un folio se repite el mismo día, las líneas de la segunda venta se descartan sin error. Esas líneas nunca llegaron a `buza.db` y **no son recuperables** en la migración (requisito MIG-10).
- Existía para que el upsert a Supabase fuera idempotente. [DESAPARECE]

### 4.8 Impresión
- **Ticket cliente**: logo circular (60 px), folio, fecha, hora, "Atendió", por línea: tamaño + tipo, modalidad y "(N inc.)", toppings, extras con importe, nota, subtotal; al final subtotal/descuento/total, método de pago (con desglose si es combinado), "¡Gracias por tu preferencia! / ¡Vuelve pronto!".
- Ancho del texto: `46mm` en `Courier New 9pt`, consistente con la impresora actual (Easytime MP210, papel de 58 mm, 48 mm imprimibles). **[CAMBIA]** Ticket en HTML y ESC/POS con drivers navegador / RawBT / QZ Tray futuro (decisión P-01, requisitos TIC-06 a TIC-09).
- **Copia de caja** (impresión doble): tras imprimir el cliente, a los 400 ms se pregunta "¿Imprimir copia para caja?". Formato condensado: `CAJA #folio hora`, conteo `Nx Tamaño Tipo`, total de toppings y extras, notas, pago, subtotal/descuento/total. Sin logo.
- **Reimpresión**: desde Corte de Caja, reconstruye el ticket a partir de las líneas guardadas con la leyenda `** REIMPRESION **`. Limitaciones: muestra como subtotal de cada línea el total ya descontado y no muestra la línea de descuento; no registra quién reimprimió. **[CAMBIA]**
- Las fechas y horas del ticket provienen del reloj del navegador corregido con el offset del servidor.

### 4.9 Corte de caja
- No es una entidad: es una **consulta por fecha** sobre `ventas`. No hay apertura, fondo, cierre ni responsable. **[CAMBIA]**
- Métricas (`cargarCorte`, `imprimirCorte`):
  - Total del día = Σ `total`.
  - Descuentos = Σ `descuento_monto`; Total bruto = total + descuentos.
  - Órdenes = número de **líneas** (no de folios). **[BUG]** (el ticket promedio resulta por helado, no por orden).
  - Ticket promedio = total / líneas.
  - Extras = Σ `extra_monto`.
  - Efectivo = Σ `pago_efectivo`; Tarjeta = Σ `pago_tarjeta`.
  - Conteos por tipo de helado, por tamaño (con `Chico` y `Grande` hardcodeados aunque estén inactivos) y por modalidad.
- Impresión del corte: fecha, hora de impresión, "Generó", totales, desglose por tipo/tamaño/modalidad, por método de pago, bruto/descuentos y TOTAL DEL DÍA.
- **Borrar día** (admin): `DELETE FROM ventas WHERE fecha=?` + borra `localStorage`. Borrado físico e irreversible. **[CAMBIA]** (se sustituye por anulación de ventas individuales con motivo).

### 4.10 Usuarios y sesión
- Roles: `admin` y `user`.
- Username único en minúsculas. Contraseña temporal `buza1234` al crear y al resetear.
- El usuario `admin` no puede desactivarse; nadie puede desactivarse a sí mismo.
- "Eliminar" es baja lógica (`activo=0`); "Reactivar" la revierte.
- Login: valida `activo=1`; guarda `usuario` y `rol` en la sesión de Flask (cookie firmada).
- Sesión sin expiración explícita; si `SECRET_KEY` no está en `.env`, todas las sesiones mueren al reiniciar.
- Cambio de contraseña: requiere la actual; mínimo 4 caracteres.

### 4.11 Toppings
- Categorías `sanisimos` y `endulzados` (CHECK en BD).
- Los toppings que aplican a ambas categorías (Kiwi, Fresa, Arándanos, Uvas, Zarzamora, Mango, Cerezas) se insertan **dos veces**, una por categoría.
- Cualquier usuario autenticado puede crear, editar y eliminar (baja lógica). **[CAMBIA]** (solo admin).

### 4.12 Tamaños
- Solo admin crea/edita/desactiva/reactiva.
- Al crear o editar deben venir las tres modalidades con precio ≥ 0 e incluidos enteros ≥ 0.
- Nombre único (incluye inactivos; el error sugiere reactivar el existente).
- **[BUG]** `script.js` define `cargarTamanosDB()` dos veces; la segunda (pide `?incluir=todos`) sobrescribe a la primera, así que el configurador de Nueva Orden **muestra también tamaños inactivos**.

### 4.13 Bitácora (`logs`)
Acciones registradas: `LOGIN`, `LOGOUT`, `CAMBIO_PW`, `CREAR_USUARIO`, `ELIMINAR_USUARIO`, `REACTIVAR_USUARIO`, `RESET_PW`, `AGREGAR_TOPPING`, `EDITAR_TOPPING`, `ELIMINAR_TOPPING`, `CREAR_TAMANO`, `EDITAR_TAMANO`, `ELIMINAR_TAMANO`, `REACTIVAR_TAMANO`, `EDITAR_EXTRAS`, `VENTA` (por línea), `BORRAR_VENTAS`.
No se registra IP, intentos fallidos ni reimpresiones.

### 4.14 Fecha y hora
- Offset fijo UTC-6 (México Centro sin horario de verano).
- `fecha` (`YYYY-MM-DD`) y `hora` (`HH:MM`) se guardan como texto y **los envía el cliente**. **[CAMBIA]**

## 5. API HTTP legacy

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| GET | `/` | público | Redirige a `/login.html`. |
| GET | `/<archivo>` | público | Sirve cualquier archivo de la carpeta raíz. **[BUG]** expone `buza.db`, `.env` y código. |
| GET | `/ping` | público | Estado y usuario de sesión. |
| GET | `/tiempo` | público | Fecha/hora CDMX. |
| GET | `/logs?limit=` | admin | Últimos N logs. |
| POST | `/auth/login` | público | Inicia sesión. |
| POST | `/auth/logout` | público | Cierra sesión. |
| GET | `/auth/me` | público | Usuario actual y rol. |
| POST | `/auth/change-password` | login | Cambia contraseña. |
| GET/POST | `/usuarios` | admin | Lista / crea. |
| DELETE | `/usuarios/<username>` | admin | Desactiva. |
| POST | `/usuarios/<username>/reactivar` | admin | Reactiva. |
| POST | `/usuarios/<username>/reset-password` | admin | Resetea a `buza1234`. |
| GET/POST | `/toppings` | login | Lista activos / crea. |
| PUT/DELETE | `/toppings/<id>` | login | Edita / desactiva. |
| GET | `/tamanos[?incluir=todos]` | login | Tamaños con precios + extras. |
| POST | `/tamanos` | admin | Crea. |
| PUT/DELETE | `/tamanos/<id>` | admin | Edita / desactiva. |
| POST | `/tamanos/<id>/reactivar` | admin | Reactiva. |
| PUT | `/tamanos/extras` | admin | Precios de extras. |
| GET | `/folio` | login | Próximo folio. |
| POST | `/folio/confirmar` | login | Incrementa folio. |
| POST | `/venta` | login | Guarda **una línea** de venta (los importes los calcula el cliente). |
| GET | `/ventas?fecha=` | login | Líneas de una fecha. |
| GET | `/ventas/mes?mes=` | admin | Líneas de un mes. |
| DELETE | `/ventas?fecha=` | admin | Borra todas las ventas de la fecha. |

## 6. Esquema SQLite

### `ventas` (una fila por **línea** de helado)
| Campo | Tipo | Notas |
|---|---|---|
| id | INTEGER PK AI | |
| id_ext | TEXT UNIQUE | `fecha_folio_línea`. [DESAPARECE] |
| folio | TEXT NOT NULL | Folio con padding, repetido en cada línea. |
| linea | INTEGER | Índice 0..n dentro del folio. |
| tipo | TEXT NOT NULL | Natural / Sabor / Combinado. |
| tam | TEXT NOT NULL | Nombre del tamaño (texto, no FK). |
| tipo_top | TEXT NOT NULL | sin / endulzados / sanisimos / combinados. |
| qty_top | INTEGER | Incluidos permitidos. |
| qty_extra_dul | INTEGER | Extras endulzados. |
| qty_extra_san | INTEGER | Extras sanísimos. |
| extra_monto | REAL | Importe de extras. |
| total | REAL NOT NULL | Total de la línea ya descontado. |
| nota | TEXT | |
| toppings | TEXT | Nombres separados por coma (incluidos + extras mezclados). |
| hora | TEXT NOT NULL | `HH:MM`. |
| fecha | TEXT NOT NULL | `YYYY-MM-DD`. |
| vendor | TEXT | Username (texto, no FK). |
| pago | TEXT | efectivo / tarjeta / combinado. |
| pago_efectivo | REAL | Parte prorrateada. |
| pago_tarjeta | REAL | Parte prorrateada. |
| descuento_tipo | TEXT | '' / porcentaje / monto. |
| descuento_valor | REAL | Valor capturado. |
| descuento_monto | REAL | Parte prorrateada. |

Observaciones: no hay cabecera de venta; precio unitario y subtotal antes de descuento no se guardan (se deducen); nombres en texto libre sin FK; `REAL` para dinero.

### `config` (clave/valor)
| clave | valor inicial |
|---|---|
| ultimo_folio | 0 |
| extra_dul | 10 |
| extra_san | 15 |

### `usuarios`
`id`, `username` (UNIQUE), `pw_hash` (SHA-256), `rol` (`admin`/`user`), `activo` (0/1), `creado_en` (texto). Semilla: `admin`/`admin`.

### `toppings`
`id`, `nombre`, `categoria` (CHECK `sanisimos`/`endulzados`), `activo`. Semilla: 23 sanísimos + 24 endulzados (7 compartidos duplicados).

### `tamanos`
`id`, `nombre` (UNIQUE), `precio_base`, `orden`, `activo`.

### `precios_tam`
`id`, `tamano_id` (sin FK declarada), `categoria` (CHECK `endulzados`/`sanisimos`/`combinados`), `precio`, `incluidos`; `UNIQUE(tamano_id, categoria)`.

### `logs`
`id`, `ts` (texto), `usuario` (texto), `accion`, `detalle`.

### `sync_queue` [DESAPARECE]
`id`, `payload` (JSON), `enviado`, `intentos`, `creado_en`, `enviado_en`.

## 7. Deficiencias de seguridad del legacy (no replicar)

1. Contraseñas con SHA-256 sin sal; contraseña temporal fija conocida.
2. Admin inicial `admin`/`admin`.
3. Sin rate limiting ni bloqueo de login.
4. Sin CSRF; CORS con credenciales abierto a cualquier origen.
5. Ruta estática comodín que sirve `buza.db`, `.env` y `.py`.
6. Importes, fecha, hora y folio calculados por el cliente y aceptados sin validación.
7. Gestión de toppings abierta a cualquier usuario.
8. XSS potencial: nombres de toppings, usuarios y notas se insertan con `innerHTML` sin escapar.
9. Borrado físico de ventas de un día completo.

## 8. Lo que desaparece en la versión web

- Sincronización con Supabase (`sync.py`, `sync_queue`, `id_ext`, variables `SUPABASE_*`, `BUZA_SYNC`).
- `recuperar.py`.
- Dashboard en Netlify.
- `BUZA.bat`, `instalar.bat` y dependencia de Python en la PC de la tienda.
- Respaldo offline en `localStorage` y botón de sync.
- Indicador de servidor online/offline y endpoint `/tiempo`.
- Tabla de precios de respaldo hardcodeada en JS.
- Contador de folio global en `config` (pasa a consecutivo por sucursal).
- "Borrar día".
