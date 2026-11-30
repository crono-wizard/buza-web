# Requisitos — BUZA web

> Combina el comportamiento actual (`docs/inventario-legacy.md`) con las decisiones tomadas para la versión web.
> Las preguntas abiertas están al final (sección 6) con identificador `P-xx`; los requisitos que dependen de ellas lo indican.

## 1. Alcance

**Dentro de esta versión**
- Sitio público administrable en `buza.click`.
- Aplicación de gestión en `gestion.buza.click`: login seguro, POS multi-sucursal, sesiones de caja, tickets, reportes, administración de sucursales, usuarios, catálogo, precios y sitio web.

**Fuera de esta versión** (el diseño debe permitirlos sin rediseñar)
- Inventario / control de stock (se conectará a `SaleCompleted`).
- Operación offline.
- Facturación electrónica.
- Pedidos en línea desde el sitio público.

## 2. Glosario

| Término | Definición |
|---|---|
| Sucursal (`branch`) | Tienda física. Tiene código corto (ej. `CEN`) usado en el folio. |
| Sucursal activa | La sucursal sobre la que opera el usuario en su sesión actual. |
| Producto / tipo de helado | Natural, Sabor, Combinado. No afecta el precio (regla legacy). |
| Tamaño | Chico, Grande, … |
| Modalidad de toppings | `none` (sin toppings), `sweet` (Endulzados), `healthy` (Sanísimos), `mixed` (Mixto: de ambas categorías). En la UI se rotula "Mixto" para no confundir con el tipo "Combinado". |
| Categoría de topping | Endulzados o Sanísimos. Un topping puede pertenecer a ambas. |
| Extra | Topping adicional a los incluidos; su precio depende de la categoría. |
| Pago mixto | Parte efectivo, parte tarjeta (legacy: "combinado"). |
| Venta | Cabecera con folio, sucursal, usuario, sesión de caja, totales y pago. |
| Línea de venta | Un helado dentro de la venta, con sus toppings. |
| Sesión de caja | Periodo entre apertura y cierre de caja (corte). |
| Modo Administración / Modo Venta | Contextos de trabajo del admin. |

## 3. Requerimientos funcionales

### 3.1 Autenticación y sesión (AUT)
- **AUT-01** Login por nombre de usuario y contraseña en `gestion.buza.click` (P-14 para email).
- **AUT-02** Rate limiting: máximo 5 intentos por minuto por combinación usuario+IP y 20 por IP; tras superar el límite, bloqueo temporal de 15 minutos con mensaje genérico.
- **AUT-03** 2FA TOTP obligatorio para rol `admin`: un admin sin 2FA confirmado solo puede acceder a la pantalla de configuración de 2FA. Se entregan códigos de recuperación.
- **AUT-04** Tras autenticar: si el usuario tiene una sola sucursal asignada, entra directo con ella como activa; si tiene varias, elige sucursal; si no tiene ninguna y es staff, se rechaza el acceso con mensaje.
- **AUT-05** El admin entra por defecto en modo Administración (no requiere sucursal activa). Puede cambiar a modo Venta eligiendo sucursal.
- **AUT-06** Expiración de sesión por inactividad (propuesta: 120 min staff, 30 min admin; configurable) y cierre de sesión manual.
- **AUT-07** Cambio de contraseña propio (requiere la actual). Política mínima: 10 caracteres.
- **AUT-08** Usuarios creados o reseteados por un admin reciben contraseña temporal aleatoria (mostrada una sola vez) y deben cambiarla en el primer acceso.
- **AUT-09** Usuario desactivado no puede iniciar sesión; sus sesiones abiertas se invalidan.
- **AUT-10** Bitácora de logins: usuario (o username intentado), IP, user agent, sucursal elegida, resultado (éxito / fallo / bloqueo) y fecha.

### 3.2 Sucursales (SUC) — admin
- **SUC-01** CRUD de sucursales: nombre, código de folio (3 letras, único, inmutable una vez que tenga ventas), dirección, teléfono, WhatsApp, horario, URL/embebido de mapa, coordenadas opcionales, orden, activa, visible en sitio.
- **SUC-02** Desactivar una sucursal impide operar en ella (no se puede elegir como activa) sin borrar su historial.
- **SUC-03** Cada sucursal tiene su propio consecutivo de folio.

### 3.3 Usuarios (USR) — admin
- **USR-01** CRUD de usuarios: nombre, username único, rol (`admin` | `staff`), activo.
- **USR-02** Asignar una o varias sucursales a un usuario (muchos a muchos).
- **USR-03** Desactivar/reactivar (baja lógica). Un admin no puede desactivarse a sí mismo ni dejar el sistema sin ningún admin activo.
- **USR-04** Resetear contraseña (AUT-08) y resetear 2FA de otro usuario.
- **USR-05** Ver último acceso y bitácora de logins por usuario.

### 3.4 Catálogo (CAT) — admin
- **CAT-01** Productos (tipos de helado): nombre, descripción, imagen, orden, activo, "mostrar en sitio".
- **CAT-02** Tamaños: nombre, orden, activo. Nombre único.
- **CAT-03** Toppings: nombre, una o ambas categorías, activo. Elimina la duplicación legacy.
- **CAT-04** Categorías de topping fijas (Endulzados, Sanísimos) con precio base de extra.
- **CAT-05** Desactivar en lugar de borrar cualquier elemento referenciado por ventas.
- **CAT-06** El staff solo consulta el catálogo dentro del POS (cambio respecto al legacy, donde cualquiera editaba toppings).

### 3.5 Precios (PRE) — admin
- **PRE-01** Matriz de precio base por tamaño × modalidad, con número de toppings incluidos (modalidad `none` tiene 0 incluidos).
- **PRE-02** Precio base de extra por categoría de topping.
- **PRE-03** Override opcional por sucursal del precio de cada combinación tamaño × modalidad y del precio de extra por categoría. Sin override se usa el precio base (P-06 para incluidos).
- **PRE-04** Pantalla por sucursal que muestre precio base, override y precio efectivo, resaltando diferencias.
- **PRE-05** Acción "Aplicar precio base a todas": elimina los overrides (de un precio concreto o de todos) en todas las sucursales, con confirmación.
- **PRE-06** Cambios de precio no afectan ventas ya registradas (las líneas guardan precios congelados).

### 3.6 Punto de venta (POS) — staff y admin en modo Venta
- **POS-01** Requiere sucursal activa y sesión de caja abierta en esa sucursal (según la regla vigente, ver CAJ-07). Si no hay, ofrece abrirla.
- **POS-02** Configurar línea: producto, tamaño, modalidad; si la modalidad no es `none`, elegir toppings incluidos (hasta el número permitido; en `mixed` se listan toppings de ambas categorías sin duplicados), cantidad de extras por categoría (0–10) y cuáles (P-12), nota libre.
- **POS-03** Desglose en vivo con precios efectivos de la sucursal activa.
- **POS-04** Orden con varias líneas; quitar líneas; cancelar orden con confirmación.
- **POS-05** Descuento opcional por orden: porcentaje (0–100) o monto (≤ subtotal). El descuento total se redondea a pesos enteros y se prorratea entre líneas proporcionalmente al subtotal, redondeando a pesos y asignando el residuo a la última línea (regla legacy). Permisos y motivo: P-05.
- **POS-06** Método de pago: efectivo, tarjeta o mixto. En mixto, efectivo + tarjeta debe ser exactamente igual al total (validado en servidor). En efectivo se puede capturar el monto recibido y se muestra el cambio (opcional).
- **POS-07** Al confirmar la venta, **el servidor**: recalcula todos los importes a partir del catálogo (ignora importes del cliente), asigna folio atómicamente, fija fecha/hora, guarda cabecera + líneas + toppings en una transacción y dispara `SaleCompleted`.
- **POS-08** El folio se asigna al confirmar la venta (no al previsualizar). La venta queda guardada aunque la impresión falle o se cancele; se puede reimprimir.
- **POS-09** Protección contra doble envío (token de idempotencia por orden en el formulario): un doble clic no crea dos ventas.
- **POS-10** Mostrar el próximo folio es solo informativo; el definitivo es el asignado en POS-07.

### 3.7 Sesiones de caja (CAJ)
- **CAJ-01** Abrir sesión: usuario que abre, fecha/hora, fondo inicial (monto, P-09), sucursal.
- **CAJ-02** BD impide dos sesiones abiertas con la misma clave de alcance (hoy: misma sucursal).
- **CAJ-03** Regla vigente: una sesión por sucursal por día de negocio (turno vespertino). No se puede abrir una segunda sesión el mismo día en la misma sucursal salvo que un admin la reabra/autorice (P-11).
- **CAJ-04** Ver corte en curso: total bruto, descuentos, total neto, número de ventas (folios), número de helados (líneas), ticket promedio por venta, extras, efectivo, tarjeta, desglose por producto, tamaño, modalidad, topping y descuentos (por tipo y monto), listado de ventas con reimpresión.
- **CAJ-05** Cerrar sesión: usuario que cierra, fecha/hora, totales congelados y desglose guardado; efectivo esperado = fondo + efectivo vendido; opcionalmente efectivo contado y diferencia (P-09). Imprimir corte.
- **CAJ-06** Las ventas anuladas aparecen en el corte como anuladas y no suman.
- **CAJ-07** La regla de alcance (por sucursal / por cajero) se define en un único lugar de la aplicación; cambiarla no requiere migraciones.
- **CAJ-08** Consultar cortes cerrados (staff: los de su sucursal activa; admin: todos) y reimprimirlos.
- **CAJ-09** Una sesión que sigue abierta al día siguiente se marca como pendiente de cierre y bloquea nuevas ventas hasta cerrarla (P-11).

### 3.8 Tickets e impresión (TIC)
- **TIC-01** Ticket cliente con logo, nombre y dirección de sucursal, folio `CEN-000123`, fecha, hora, quién atendió, líneas (producto, tamaño, modalidad, incluidos, toppings, extras con importe, nota, subtotal), subtotal, descuento, total, método de pago (con desglose si es mixto), mensaje de despedida.
- **TIC-02** Impresión doble: tras el ticket cliente se ofrece la copia de caja (formato condensado como en el legacy).
- **TIC-03** Reimpresión desde el listado de ventas con leyenda "REIMPRESIÓN"; muestra el mismo contenido que el original (incluido el descuento).
- **TIC-04** Cada impresión (original, copia de caja, reimpresión) se registra con usuario y fecha.
- **TIC-05** Impresión de corte de caja.
- **TIC-06** Mecanismo de impresión: P-01. Requisito mínimo: vista de ticket con CSS para papel térmico vía diálogo del navegador.

### 3.9 Anulaciones (ANU)
- **ANU-01** Una venta no se borra: se anula con motivo obligatorio, usuario y fecha. El folio no se reutiliza.
- **ANU-02** Permisos de anulación: P-10 (propuesta: admin siempre; staff solo dentro de la sesión abierta y antes del cierre).
- **ANU-03** La anulación dispara `SaleVoided` (para revertir stock en el futuro).

### 3.10 Reportes (REP) — admin en modo Administración
- **REP-01** Panel inicial: ingresos por día, filtrable por sucursal o total de todas, en un rango de fechas (default: mes en curso).
- **REP-02** Métricas del periodo: total, ventas, helados, ticket promedio, extras, descuentos, efectivo/tarjeta.
- **REP-03** Top toppings, distribución por producto, tamaño y modalidad (equivalente a "Estadísticas" legacy), por sucursal o global.
- **REP-04** Listado de sesiones de caja con diferencias de efectivo.
- **REP-05** Exportar a CSV (propuesta; baja prioridad).

### 3.11 Sitio público (WEB) — gestión solo admin
- **WEB-01** Sliders: imagen, orden, activo, título/texto y botón (texto + URL) opcionales.
- **WEB-02** Galería: imágenes con pie opcional, orden, activa.
- **WEB-03** Productos visibles en el sitio según su toggle "mostrar en sitio".
- **WEB-04** Toggle global de mostrar/ocultar precios en el sitio (P-15 sobre qué precio mostrar).
- **WEB-05** Sucursales visibles en el sitio con dirección, horario, mapa y teléfono, tomados de la tabla de sucursales.
- **WEB-06** Datos generales: logo, redes sociales, WhatsApp, texto "Nosotros".
- **WEB-07** Toda imagen subida se valida (tipo y peso), se redimensiona (ancho máximo por uso) y se convierte a WebP.
- **WEB-08** El sitio no contiene enlaces ni referencias a la gestión.

### 3.12 Bitácora de actividad (BIT)
- **BIT-01** Registrar acciones relevantes: logins (AUT-10), cambios de usuarios, sucursales, catálogo, precios, sitio, apertura/cierre de caja, ventas, anulaciones, reimpresiones.
- **BIT-02** Cada registro: usuario, sucursal (si aplica), acción, entidad afectada, detalle (antes/después cuando aplique), IP, fecha.
- **BIT-03** Consulta con filtros por usuario, sucursal, acción y fechas (admin).

## 4. Requerimientos no funcionales

### 4.1 Plataforma
- **RNF-01** Laravel 12, PHP 8.3, MariaDB (versión de Hostinger, P-04), Blade + Vite.
- **RNF-02** Compatible con hosting compartido: sin root, sin procesos permanentes, sin websockets, sin colas persistentes. Tareas programadas vía un único cron de `schedule:run`. Eventos/listeners síncronos.
- **RNF-03** Entornos: local (WSL), staging (`dev.buza.click` + gestión de staging, P-03), producción (`buza.click`, `gestion.buza.click`). Nunca se publica de local a producción sin pasar por staging.
- **RNF-04** Un solo proyecto Laravel; rutas separadas por dominio.

### 4.2 Seguridad
- **RNF-05** HTTPS forzado (redirección + HSTS en producción).
- **RNF-06** Cookies `Secure`, `HttpOnly`, `SameSite=Lax`; cookie de sesión limitada al dominio de gestión.
- **RNF-07** Contraseñas con el hasher por defecto de Laravel (bcrypt).
- **RNF-08** CSRF en todos los formularios; escape de salida por defecto en Blade.
- **RNF-09** Autorización en servidor con Policies/Gates; nada se protege solo ocultando botones.
- **RNF-10** Aislamiento por sucursal mediante global scope que **falla cerrado**: sin sucursal activa no se devuelven registros de modelos con sucursal, salvo consultas explícitas de administración.
- **RNF-11** `gestion.buza.click` con `X-Robots-Tag: noindex, nofollow`, meta `noindex` y `robots.txt` con `Disallow: /`.
- **RNF-12** Cabeceras de seguridad: `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, CSP básica.
- **RNF-13** Secretos solo en `.env` del servidor, nunca en el repositorio. `APP_DEBUG=false` fuera de local.
- **RNF-14** Subida de archivos: validación de MIME real, tamaño máximo, nombres generados, sin ejecutar nada desde `storage`.

### 4.3 Integridad de datos
- **RNF-15** Dinero en `DECIMAL(10,2)`; nunca `float`. Reglas de redondeo centralizadas en un servicio.
- **RNF-16** Folio único por sucursal garantizado por constraint `UNIQUE(branch_id, folio_number)` y asignación bajo bloqueo de fila.
- **RNF-17** Ventas y su detalle se guardan en una sola transacción.
- **RNF-18** Las líneas de venta guardan copia de nombres y precios vigentes (snapshot).
- **RNF-19** Fecha/hora siempre del servidor, zona `America/Mexico_City`.
- **RNF-20** Respaldos automáticos de la BD (los de Hostinger + un dump programado propio, P-04).

### 4.4 Usabilidad
- **RNF-21** Interfaz en español, sin emojis.
- **RNF-22** POS usable en pantalla táctil y en resolución de laptop (≥ 1280×720); objetivos táctiles ≥ 44 px.
- **RNF-23** Registrar una venta típica (1–2 helados) en menos de 30 segundos.
- **RNF-24** Sitio público responsivo, imágenes WebP con `loading="lazy"`.

### 4.5 Rendimiento y operación
- **RNF-25** Confirmación de venta < 1 s en condiciones normales.
- **RNF-26** Sitio público con caché de consultas de contenido (invalidada al editar).
- **RNF-27** Logs de aplicación con rotación diaria.

### 4.6 Calidad
- **RNF-28** Pruebas con Pest; cada caso de uso con al menos una prueba; reglas de dinero (precio, descuento, prorrateo, pago mixto) y folios con pruebas unitarias exhaustivas.
- **RNF-29** Código en inglés; interfaz y documentación en español.

## 5. Historias de usuario

Formato: **HU-xx** Como *rol*, quiero *acción*, para *beneficio*. Criterios de aceptación (CA).

### Autenticación
**HU-01** Como staff, quiero iniciar sesión y entrar directo a mi sucursal, para empezar a vender sin pasos extra.
- CA1: con una sola sucursal asignada no se muestra selector.
- CA2: con varias sucursales se muestra el selector y la elegida queda como activa.
- CA3: con credenciales erróneas se muestra un mensaje genérico; al sexto intento en un minuto se bloquea temporalmente.

**HU-02** Como admin, quiero que se me exija 2FA, para proteger el acceso a la administración.
- CA1: sin 2FA configurado solo veo la pantalla de configuración.
- CA2: con 2FA configurado se pide código tras la contraseña.
- CA3: puedo usar un código de recuperación una sola vez.

**HU-03** Como admin, quiero cambiar entre modo Administración y modo Venta, para operar una caja cuando falte personal.
- CA1: al cambiar a Venta elijo sucursal y veo el POS de esa sucursal.
- CA2: las ventas quedan con mi usuario y esa sucursal.
- CA3: al volver a Administración veo los reportes globales.

### POS
**HU-04** Como staff, quiero armar una orden con varios helados y ver el total en vivo, para cobrar correctamente.
- CA1: el precio corresponde al tamaño, la modalidad y los extras con los precios de mi sucursal.
- CA2: no puedo elegir más toppings incluidos de los permitidos.
- CA3: en modalidad Mixto los toppings que pertenecen a ambas categorías aparecen una sola vez.

**HU-05** Como staff, quiero aplicar un descuento a la orden, para atender promociones.
- CA1: con 10 % sobre $185 el descuento es $19 (redondeado a pesos).
- CA2: el descuento se reparte entre las líneas y la suma de las partes es exactamente el descuento total.
- CA3: un monto mayor al subtotal no se acepta.

**HU-06** Como staff, quiero cobrar en efectivo, tarjeta o mixto, para registrar cómo pagó el cliente.
- CA1: en mixto el sistema rechaza la venta si efectivo + tarjeta ≠ total.
- CA2: el corte refleja exactamente lo capturado por método.

**HU-07** Como staff, quiero que al confirmar se imprima el ticket del cliente y luego se me ofrezca la copia de caja, para entregar comprobante y llevar control.
- CA1: el folio tiene el formato `CEN-000123` y es consecutivo en mi sucursal.
- CA2: si cancelo la impresión la venta queda registrada y puedo reimprimirla.
- CA3: dos cajeros vendiendo a la vez en la misma sucursal nunca obtienen el mismo folio.

**HU-08** Como staff, quiero reimprimir un ticket, para cuando el cliente lo pierda o falle la impresora.
- CA1: el ticket dice "REIMPRESIÓN" y es idéntico en contenido al original.
- CA2: la reimpresión queda registrada con mi usuario.

### Caja
**HU-09** Como staff, quiero abrir la caja con el fondo inicial, para empezar el turno.
- CA1: si ya hay una sesión abierta en la sucursal no puedo abrir otra.
- CA2: queda registrado quién abrió, cuándo y con cuánto.

**HU-10** Como staff, quiero cerrar la caja y obtener el corte, para entregar cuentas al final del turno.
- CA1: el corte muestra totales, desglose por método de pago, producto, tamaño, modalidad y descuentos.
- CA2: tras cerrar no se pueden registrar ventas en esa sesión.
- CA3: puedo imprimir el corte.

**HU-11** Como admin, quiero anular una venta con motivo, para corregir errores sin perder el rastro.
- CA1: la venta anulada no suma en corte ni reportes, pero sigue visible como anulada.
- CA2: el folio no se reutiliza.

### Administración
**HU-12** Como admin, quiero ver los ingresos por día de cada sucursal o del total, para seguir el negocio.
- CA1: puedo filtrar por sucursal y por rango de fechas.
- CA2: los totales coinciden con la suma de los cortes cerrados del periodo.

**HU-13** Como admin, quiero fijar precios distintos en una sucursal y luego regresarlos al precio base, para manejar diferencias por plaza.
- CA1: el POS de esa sucursal usa el override; las demás, el base.
- CA2: "Aplicar precio base a todas" elimina los overrides tras confirmar.
- CA3: ventas anteriores conservan su precio.

**HU-14** Como admin, quiero dar de alta usuarios y asignarles sucursales, para controlar quién opera dónde.
- CA1: el usuario nuevo recibe contraseña temporal y debe cambiarla al entrar.
- CA2: un staff no puede operar en una sucursal no asignada aunque manipule la URL o el formulario.

**HU-15** Como admin, quiero gestionar toppings, tamaños y productos, para mantener el catálogo al día.
- CA1: desactivar un elemento lo oculta del POS sin afectar el historial.
- CA2: un topping puede marcarse en ambas categorías.

**HU-16** Como admin, quiero consultar la bitácora de accesos y acciones, para auditar.
- CA1: veo usuario, IP, sucursal, acción y fecha, con filtros.

### Sitio público
**HU-17** Como admin, quiero administrar sliders, galería, productos visibles, sucursales y datos generales del sitio, para mantenerlo actualizado sin programador.
- CA1: las imágenes subidas se convierten a WebP y se redimensionan.
- CA2: el toggle de precios oculta o muestra precios en todo el sitio.

**HU-18** Como visitante, quiero ver productos, fotos y sucursales con horario y mapa, para decidir visitar la tienda.
- CA1: no hay enlaces a la gestión.
- CA2: el sitio se ve bien en celular.

## 6. Preguntas abiertas

| ID | Tema | Pregunta | Propuesta inicial |
|---|---|---|---|
| P-01 | Impresión | ¿Diálogo del navegador (CSS 80 mm) o impresión directa con QZ Tray? Además: el legacy imprime a 46 mm de ancho útil, lo que corresponde a papel de **58 mm**, no de 80 mm. ¿Qué impresora y qué papel hay en cada sucursal? | Fase 1 con diálogo del navegador y plantilla parametrizable de ancho (58/80). Evaluar QZ Tray después (requiere instalar app y certificado en cada PC; permite imprimir sin diálogo y las dos copias seguidas). |
| P-02 | Migración | ¿Se migra el historial de `buza.db` o se arranca de cero? Si se migra: ¿a qué sucursal se asigna?, ¿cómo se tratan folios `undefined`/`NaN` y el folio 1440 duplicado?, ¿cómo se mapean los `vendor` (texto) a usuarios?, ¿se agrupan líneas en ventas por (fecha, folio)? | Migrar como "ventas históricas" a la sucursal original, agrupando por (fecha, folio, vendor, hora); folios inválidos o duplicados reciben folio legacy marcado (`LEG-…`) y se conserva el original en una columna. Los nuevos consecutivos arrancan después del máximo válido. Decidir antes de la puesta en producción. |
| P-03 | Staging | ¿Qué dominio usa la gestión en staging? (`gestion.dev.buza.click`, `gestion-dev.buza.click`, …). Hostinger emite SSL por subdominio; un subdominio de segundo nivel puede complicarse. | `gestion-dev.buza.click` (sitio staging en `dev.buza.click`). |
| P-04 | Hosting | Versión exacta de MariaDB en Hostinger; disponibilidad de SSH, Composer y Git en el plan Unlimited; si permite cambiar el document root del dominio principal; política de respaldos. | Verificar en hPanel antes de crear el proyecto; el diseño se limita a funciones de MariaDB ≥ 10.6. |
| P-05 | Descuentos | ¿Staff puede aplicar descuentos? ¿Con tope? ¿Motivo obligatorio? ¿Descuentos predefinidos (empleado, promoción)? | Staff puede, con motivo obligatorio; tope configurable; admin sin tope. |
| P-06 | Precios | El override por sucursal, ¿solo cambia el precio o también los toppings incluidos? ¿Los extras también se sobrescriben por sucursal? | Override de precio de combinación y de extras; los incluidos son globales. |
| P-07 | Offline | El legacy guardaba en `localStorage` sin servidor. La web requiere internet. ¿Es aceptable? ¿Plan B ante caída (ticket manual de talonario y captura posterior)? | Aceptar dependencia de internet; plan B manual con captura posterior por admin indicando fecha/hora real. |
| P-08 | Folios | Código de cada sucursal (¿`CEN`?). ¿El consecutivo reinicia cada año? | Código de 3 letras por sucursal; no reinicia. |
| P-09 | Caja | ¿El fondo inicial es obligatorio? ¿Se hace arqueo (efectivo contado) al cierre? ¿Se registran retiros/gastos de caja durante el turno? | Fondo obligatorio (puede ser 0); arqueo opcional al cierre con diferencia; retiros fuera de esta versión. |
| P-10 | Anulaciones | ¿Quién puede anular? ¿Se permite anular después del cierre de caja? | Staff solo con sesión abierta; admin siempre; después del cierre solo admin y queda marcado en el corte. |
| P-11 | Caja | Si la sesión no se cierra, ¿se cierra automáticamente por cron o se bloquea la venta hasta cerrarla? ¿Se puede abrir una segunda sesión en el mismo día (p. ej. cierre por error)? | Bloquear y exigir cierre manual; solo admin puede reabrir la última sesión del día. |
| P-12 | Extras | Legacy permite cobrar extras sin elegir cuál topping. Para inventario futuro conviene exigirlo. ¿Se obliga? | Obligar a elegir un topping por cada extra cobrado. |
| P-13 | Productos | ¿"Sabor" requiere elegir un sabor concreto? ¿Habrá productos con precio propio (bebidas, para llevar)? | Mantener 3 productos sin efecto en precio; si aparecen productos con precio propio se agrega `product_id` a la matriz de precios. |
| P-14 | Usuarios | ¿Login por username o email? ¿Recuperación de contraseña por correo (SMTP de Hostinger)? ¿2FA opcional para staff? | Username; sin recuperación por correo para staff (la resetea el admin); recuperación por correo para admin. 2FA opcional para staff. |
| P-15 | Sitio | Con overrides por sucursal, ¿qué precio muestra el sitio? | Precio base, o "desde $X" si hay overrides menores. |
| P-16 | Bitácora | ¿Cuánto tiempo se conservan bitácoras de login y actividad? | 12 meses, purga mensual vía scheduler. |
| P-17 | Modo venta admin | Con la regla por sucursal, el admin en modo Venta usa la sesión de caja abierta de la sucursal. ¿Correcto? | Sí; si no hay sesión abierta, la abre él. |
| P-18 | Ticket | ¿Debe incluir datos fiscales (razón social, RFC) o leyenda "no es comprobante fiscal"? | Configurable desde datos generales. |
