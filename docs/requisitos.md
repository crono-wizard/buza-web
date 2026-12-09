# Requisitos — BUZA web

> Combina el comportamiento actual (`docs/inventario-legacy.md`) con las decisiones tomadas para la versión web.
> Las decisiones sobre las antiguas preguntas abiertas están en la sección 6 (`P-xx`); las preguntas que siguen abiertas, en la sección 7.

## 1. Alcance

**Dentro de esta versión**
- Sitio público administrable en `buza.click`.
- Aplicación de gestión en `gestion.buza.click`: login seguro, POS multi-sucursal, sesiones de caja con movimientos de efectivo, tickets en HTML y ESC/POS con drivers de impresión intercambiables, reportes, administración de sucursales, usuarios, catálogo, precios y sitio web.
- Plan B sin internet: talonario físico imprimible (PDF) y captura posterior de ventas manuales.
- Migración del historial de `buza.db` a la sucursal Pádel (`PAD`).

**Fuera de esta versión** (el diseño debe permitirlos sin rediseñar)
- Inventario / control de stock (se conectará a `SaleCompleted`).
- Operación offline de la aplicación (se cubre con el talonario físico).
- Impresión con QZ Tray (driver previsto como mejora futura).
- Impresión desde iPad / iOS (la impresora no soporta AirPrint).
- Facturación electrónica.
- Pedidos en línea desde el sitio público.

## 2. Glosario

| Término | Definición |
|---|---|
| Sucursal (`branch`) | Tienda física. Tiene código corto (`PAD`, `REF`) usado en el folio. |
| Sucursal activa | La sucursal sobre la que opera el usuario en su sesión actual. |
| Producto / tipo de helado | Natural, Sabor, Combinado. No afecta el precio. |
| Tamaño | Chico, Grande, … |
| Modalidad de toppings | `none` (sin toppings), `sweet` (Endulzados), `healthy` (Sanísimos), `mixed` (Mixto: de ambas categorías). En la UI se rotula "Mixto" para no confundir con el tipo "Combinado". |
| Categoría de topping | Endulzados o Sanísimos. Un topping puede pertenecer a ambas. |
| Extra | Topping adicional a los incluidos; su precio depende de la categoría. Cada extra cobrado corresponde a un topping elegido. |
| Pago mixto | Parte efectivo, parte tarjeta (legacy: "combinado"). |
| Venta | Cabecera con folio, sucursal, usuario, sesión de caja, totales y pago. |
| Línea de venta | Un helado dentro de la venta, con sus toppings. |
| Sesión de caja | Periodo entre apertura y cierre de caja (corte). |
| Movimiento de efectivo | Retiro o gasto registrado dentro de una sesión de caja; resta al efectivo esperado. |
| Folio regular | Consecutivo del sistema por sucursal: `PAD-000123`. |
| Folio manual | Folio preimpreso del talonario, serie separada por sucursal: `PAD-M-0001`. |
| Folio legacy | Folio asignado en la migración a ventas con folio inválido o duplicado: `LEG-000001`. |
| Venta manual | Venta hecha con talonario durante una caída y capturada después por un admin (`is_manual`). |
| Venta legacy | Venta migrada desde `buza.db` (`is_legacy`). |
| Driver de impresión | Mecanismo con el que un dispositivo imprime: diálogo del navegador, RawBT o QZ Tray. |
| Modo Administración / Modo Venta | Contextos de trabajo del admin. |

## 3. Requerimientos funcionales

### 3.1 Autenticación y sesión (AUT)
- **AUT-01** Login por nombre de usuario y contraseña en `gestion.buza.click`.
- **AUT-02** Rate limiting: máximo 5 intentos **fallidos** por minuto por combinación usuario+IP y 20 por IP; al alcanzar el límite, bloqueo temporal de 15 minutos con mensaje genérico. Los logins exitosos no cuentan y limpian el contador usuario+IP (nunca el de IP). El comando `buza:unlock {ip|username}` quita un bloqueo.
- **AUT-03** 2FA TOTP con códigos de recuperación. Para `admin` es **configurable** (P-44): el ajuste "Exigir verificación en dos pasos a administradores" (Ajustes > Seguridad, desactivado por defecto) lo vuelve obligatorio; activado, un admin sin 2FA confirmado solo puede acceder a la pantalla de configuración de 2FA y no puede desactivarlo; desactivado, es opcional como para staff (quien lo tiene activo lo sigue usando en el login y puede desactivarlo). Para `staff` es siempre opcional (lo activa el propio usuario). En el reto, el usuario puede marcar "Confiar en este dispositivo 30 días": en ese navegador no se le vuelve a pedir el código durante 30 días (la contraseña siempre); puede revocar sus dispositivos en `/seguridad/2fa` (P-29, provisional).
- **AUT-04** Tras autenticar: si el usuario tiene una sola sucursal asignada, entra directo con ella como activa; si tiene varias, elige sucursal; si no tiene ninguna y es staff, se rechaza el acceso con mensaje.
- **AUT-05** El admin entra por defecto en modo Administración (no requiere sucursal activa). Puede cambiar a modo Venta eligiendo sucursal.
- **AUT-06** Expiración de sesión por inactividad (120 min staff, 30 min admin; configurable) y cierre de sesión manual. Sesiones almacenadas en base de datos (`SESSION_DRIVER=database`).
- **AUT-07** Cambio de contraseña propio (requiere la actual). Política mínima: 12 caracteres para admin y 10 para staff (P-44), al crear, cambiar o restablecer; las contraseñas existentes no se invalidan.
- **AUT-08** Usuarios creados o reseteados por un admin reciben contraseña temporal aleatoria (mostrada una sola vez) y deben cambiarla en el primer acceso.
- **AUT-09** Usuario desactivado no puede iniciar sesión; sus sesiones abiertas se invalidan (borrado de sus filas en `sessions`).
- **AUT-10** Bitácora de logins: usuario (o username intentado), IP, user agent, sucursal elegida, resultado (éxito / fallo / bloqueo) y fecha.
- **AUT-11** No hay recuperación de contraseña por correo (P-14, 2026-12-02). La pantalla de login indica "Si olvidaste tu contraseña, pide al administrador que la restablezca." Un admin restablece la contraseña de cualquier usuario con una contraseña temporal (AUT-08, desde el módulo de usuarios). Si no hay otro admin disponible, se restablece por SSH con `php artisan buza:reset-password {username}`. Se recomienda tener al menos dos admins.

### 3.2 Sucursales (SUC) — admin
- **SUC-01** CRUD de sucursales: nombre, código de folio (3 letras, único, inmutable una vez que tenga ventas), dirección, teléfono, WhatsApp, horario, URL/embebido de mapa, coordenadas opcionales, orden, activa, visible en sitio, ancho de papel de ticket (58 u 80 mm, default 58), serie de folio manual (default `<código>-M`).
- **SUC-02** Desactivar una sucursal impide operar en ella (no se puede elegir como activa) sin borrar su historial.
- **SUC-03** Cada sucursal tiene su propio consecutivo de folio regular, que nunca reinicia, y su propia serie de folio manual.
- **SUC-04** Sucursales iniciales: Pádel (`PAD`) y Reforma (`REF`).

### 3.3 Usuarios (USR) — admin
- **USR-01** CRUD de usuarios: nombre, username único, email (opcional para todos los roles, P-30), rol (`admin` | `staff`), activo.
- **USR-02** Asignar una o varias sucursales a un usuario (muchos a muchos).
- **USR-03** Desactivar/reactivar (baja lógica). Un admin no puede desactivarse a sí mismo ni dejar el sistema sin ningún admin activo.
- **USR-04** Resetear contraseña (AUT-08) y resetear 2FA de otro usuario.
- **USR-05** Ver último acceso y bitácora de logins por usuario.
- **USR-06** Permiso por usuario "Puede registrar movimientos de efectivo" (toggle, solo aplica a staff; los admin siempre pueden).

### 3.4 Catálogo (CAT) — admin
- **CAT-01** Productos (tipos de helado): nombre, descripción, imagen, orden, activo, "mostrar en sitio". Los tres productos actuales (Natural, Sabor, Combinado) no afectan el precio.
- **CAT-02** Tamaños: nombre, orden, activo. Nombre único.
- **CAT-03** Toppings: nombre, una o ambas categorías, activo. Elimina la duplicación legacy.
- **CAT-04** Categorías de topping fijas (Endulzados, Sanísimos) con precio base de extra.
- **CAT-05** Desactivar en lugar de borrar cualquier elemento referenciado por ventas.
- **CAT-06** El staff solo consulta el catálogo dentro del POS.
- **CAT-07** Categorías de producto administrables (nombre, orden, activa): Helados (tamaño × modalidad × toppings) y categorías de precio por producto (Panadería, Cafetería y las que agregue el admin). Solo existe una categoría de helado; las nuevas siempre son de precio por producto. Una categoría inactiva oculta sus productos en el POS. Sin borrado (CAT-05). (P-42)
- **CAT-08** Productos de precio fijo: nombre, categoría, precio base opcional (sin precio = "Sin precio", no se vende), override por sucursal, activo, orden, "mostrar en sitio". Un producto no cambia entre Helados y una categoría de precio por producto. (P-42)
- **CAT-09** Disponibilidad por sucursal de productos y tamaños: "Todas las sucursales" (también las nuevas) o solo las elegidas. Lo no disponible no aparece ni se vende en esa sucursal. (P-42)

### 3.5 Precios (PRE) — admin
- **PRE-01** Matriz de precio base por tamaño × modalidad, con número de toppings incluidos (modalidad `none` tiene 0 incluidos). Los incluidos son globales: no varían por sucursal.
- **PRE-02** Precio base de extra por categoría de topping.
- **PRE-03** Override opcional por sucursal del **precio** de cada combinación tamaño × modalidad y del **precio de extra** por categoría. Sin override se usa el precio base.
- **PRE-04** Pantalla por sucursal que muestre precio base, override y precio efectivo, resaltando diferencias.
- **PRE-05** Acción "Aplicar precio base a todas": elimina los overrides (de un precio concreto o de todos) en todas las sucursales, con confirmación.
- **PRE-06** Cambios de precio no afectan ventas ya registradas (las líneas guardan precios congelados).
- **PRE-07** Precio base de los productos de precio fijo en `/admin/precios` (vacío = sin precio). Ningún precio viene de código ni de semillas: se capturan en la app. (P-42)
- **PRE-08** Override por sucursal del precio de un producto fijo (también para uno sin precio base: solo se vende donde tenga precio), en la pantalla de precios de la sucursal; "Aplicar precio base a todas" admite el producto y se rechaza si no tiene precio base. (P-42)
- **PRE-09** "Se vende" por tamaño × modalidad en la matriz: un tamaño puede venderse solo en algunas modalidades (p. ej. "Cono": Sin toppings y Endulzados). Quitar una modalidad pide confirmación y borra sus precios por sucursal; cada tamaño conserva al menos una. (P-42)

### 3.6 Punto de venta (POS) — staff y admin en modo Venta
- **POS-01** Requiere sucursal activa y sesión de caja abierta en esa sucursal. Si no hay, ofrece abrirla (staff y admin en modo Venta pueden abrirla). Si hay una sesión de un día anterior sin cerrar, el POS se bloquea hasta cerrarla (CAJ-09).
- **POS-02** Configurar línea: producto, tamaño, modalidad; si la modalidad no es `none`, elegir toppings incluidos (hasta el número permitido; en `mixed` se listan toppings de ambas categorías sin duplicados), cantidad de extras por categoría (0–10) y **obligatoriamente un topping por cada extra cobrado**; nota libre. Los extras de **las dos categorías** se pueden cobrar en toda modalidad con toppings (`sweet`, `healthy`, `mixed`); `none` no lleva extras. En el POS, cada categoría de extras es una sección plegada por defecto cuyo encabezado dice cuántos extras lleva y su importe ("Extra endulzados · 2 · +$20.00"); se repliegan al iniciar una orden nueva. Al cambiar de modalidad los incluidos se limpian y los extras se conservan; al pasar a Sin toppings se quitan con un aviso (P-46).
- **POS-03** Desglose en vivo con precios efectivos de la sucursal activa.
- **POS-04** Orden con varias líneas; quitar líneas; cancelar orden con confirmación.
- **POS-05** Descuento opcional por orden, para staff y admin:
  - Tipo porcentaje (0–100) o monto (≤ subtotal); **motivo obligatorio**.
  - El descuento total se redondea a pesos enteros y se prorratea entre líneas proporcionalmente al subtotal, redondeando a pesos y asignando el residuo a la última línea (regla legacy).
  - Tope configurable por el admin como porcentaje máximo del subtotal; por defecto sin tope. El tope aplica al staff; el admin no tiene tope.
  - Todo descuento queda en bitácora y en el corte (conteo, monto y motivo).
- **POS-06** Método de pago: efectivo, tarjeta o mixto. En mixto, efectivo + tarjeta debe ser exactamente igual al total (validado en servidor). En efectivo se puede capturar el monto recibido y se muestra el cambio (opcional).
- **POS-07** Al confirmar la venta, **el servidor**: recalcula todos los importes a partir del catálogo (ignora importes del cliente), asigna folio regular atómicamente, fija fecha/hora, guarda cabecera + líneas + toppings en una transacción y dispara `SaleCompleted`.
- **POS-08** El folio se asigna al confirmar la venta (no al previsualizar). La venta queda guardada aunque la impresión falle o se cancele; se puede reimprimir.
- **POS-09** Protección contra doble envío (token de idempotencia por orden): un doble clic no crea dos ventas.
- **POS-10** Mostrar el próximo folio es solo informativo; el definitivo es el asignado en POS-07.
- **POS-11** El admin en modo Venta usa la sesión de caja abierta de la sucursal; si no hay, la abre él.
- **POS-12** Pestañas por categoría activa con lo que vende la sucursal. Un producto de precio fijo agrega una línea con cantidad editable (1–99); tocarlo otra vez suma una pieza. Helados y productos fijos se mezclan en la misma venta; el descuento se prorratea entre todas las líneas con la regla de POS-05; folios e idempotencia no cambian. "Sin precio" se muestra deshabilitado y el servidor lo rechaza. (P-42) Pestaña **"Toppings"** (después de Helados) para vender toppings sueltos, sin helado: secciones Endulzados y Sanísimos plegables (patrón de P-46) con cuántos lleva la orden y su importe; tocar un topping agrega una línea "Kiwi (extra endulzado)" o suma una pieza (1–99); se cobra al precio de extra efectivo de la categoría de la sección en la sucursal; una categoría con precio de extra $0 se muestra "Sin precio" y deshabilitada, y el servidor la rechaza. (P-47)

### 3.7 Sesiones de caja (CAJ)
- **CAJ-01** Abrir sesión: usuario que abre, fecha/hora, sucursal y **fondo inicial obligatorio** (se permite 0).
- **CAJ-02** La BD impide dos sesiones abiertas con la misma clave de alcance (hoy: misma sucursal).
- **CAJ-03** Regla vigente: una sesión por sucursal por día de negocio (turno vespertino). No se puede abrir una segunda sesión el mismo día en la misma sucursal; solo un admin puede **reabrir la última sesión del día** si se cerró por error. Al reabrir, los totales del cierre anterior se guardan como registro inmutable del historial de cierres (no solo en la bitácora) y siguen consultables en el corte; el nuevo cierre pasa a ser el corte vigente.
- **CAJ-04** Ver corte en curso: total bruto, descuentos, total neto, número de ventas (folios), número de helados (líneas), toppings sueltos aparte (piezas e importe, P-47), ticket promedio por venta, extras, efectivo, tarjeta, movimientos de efectivo, efectivo esperado, desglose por producto, tamaño, modalidad, topping y descuentos (por tipo, monto y motivo), listado de ventas con reimpresión.
- **CAJ-05** Cerrar sesión: usuario que cierra, fecha/hora, totales congelados y desglose guardado; efectivo esperado = fondo + efectivo vendido − retiros − gastos; **arqueo opcional** (efectivo contado y diferencia). Imprimir corte.
- **CAJ-06** Las ventas anuladas aparecen en el corte como anuladas y no suman. Las anuladas después del cierre aparecen marcadas como "Anulada después del cierre".
- **CAJ-07** La regla de alcance (por sucursal / por cajero) se define en un único lugar de la aplicación; cambiarla no requiere migraciones.
- **CAJ-08** Consultar cortes cerrados (staff: los de su sucursal activa; admin: todos) y reimprimirlos.
- **CAJ-09** Una sesión que sigue abierta al día siguiente bloquea nuevas ventas en la sucursal hasta que se cierre manualmente. No hay cierre automático.
- **CAJ-10** Movimientos de efectivo dentro de una sesión abierta: tipo (retiro | gasto), monto (> 0), motivo obligatorio, usuario y hora. Restan al efectivo esperado y aparecen en el corte. El admin siempre puede registrarlos; el staff solo si tiene el permiso USR-06. Quedan en bitácora.
- **CAJ-11** Cuando una sesión cerrada cambia (anulación posterior al cierre o captura de venta manual), **el corte original no se sobrescribe**: se guarda un ajuste con los totales recalculados por separado (quién, cuándo, motivo y venta que lo originó). El corte muestra la etiqueta "Ajustado", los totales originales, los ajustados y la diferencia. Cada ajuste queda en bitácora. Puede haber varios ajustes; el vigente es el más reciente posterior al cierre actual.

### 3.8 Tickets e impresión (TIC)
- **TIC-01** Ticket cliente con logo, nombre y dirección de sucursal, folio (`PAD-000123`), fecha, hora, quién atendió, líneas (producto, tamaño, modalidad, incluidos, toppings, extras con importe, nota, subtotal; productos fijos y toppings sueltos como "2 x Kiwi (extra endulzado)" con importe y "c/u" si hay más de uno, P-47), subtotal, descuento, total, método de pago (con desglose si es mixto), mensaje de despedida, datos fiscales opcionales (razón social, RFC) y leyenda legal (default "Este ticket no es un comprobante fiscal"), configurables en datos generales.
- **TIC-02** Impresión doble: ticket cliente y copia de caja (formato condensado como en el legacy). Con la **pausa entre ticket y copia** del dispositivo (P-48) se imprime primero el ticket cliente y la copia sale al tocar "Imprimir copia" (o se omite con "Omitir copia").
- **TIC-03** Reimpresión desde el listado de ventas con leyenda "REIMPRESIÓN"; mismo contenido que el original (incluido el descuento).
- **TIC-04** Cada impresión (original, copia de caja, reimpresión, corte) se registra con usuario, fecha y driver usado. Con pausa (P-48), cada parte se registra cuando se envía y la copia omitida queda registrada como "Copia de caja omitida".
- **TIC-05** Impresión de corte de caja.
- **TIC-06** El servidor genera el ticket, la copia de caja y el corte en dos formatos:
  - HTML con CSS para el ancho de papel de la sucursal y márgenes 0.
  - ESC/POS (bytes en base64), con ancho de línea según el papel (58 mm: 384 puntos, 32 caracteres por línea en fuente A; 80 mm: 576 puntos, 48 caracteres).
- **TIC-07** Drivers de impresión intercambiables:
  1. **Navegador**: diálogo de impresión con el HTML (PC Windows con impresora USB). La impresión doble se hace con dos diálogos seguidos.
  2. **RawBT**: Android con impresora Bluetooth; envía los bytes ESC/POS a la app RawBT mediante un intent de Android (`intent:base64,…#Intent;scheme=rawbt;…`) sin diálogo. La impresión doble se envía seguida (cliente, corte de papel, caja).
  3. **QZ Tray**: PC, mejora futura; misma salida ESC/POS, envío seguido.
- **TIC-08** Pantalla "Configuración de impresión" por dispositivo: elegir driver, pausa entre ticket y copia (P-48), avance de papel en líneas (solo RawBT, P-48), imprimir página de prueba. La elección se guarda en `localStorage` del dispositivo; si no hay elección, se usa el driver Navegador.
- **TIC-09** Impresora de referencia: Easytime MP210 (58 mm, área imprimible 48 mm, 384 puntos, 203 dpi, ESC/POS, USB + Bluetooth). El ancho es parametrizable por sucursal (58/80).

### 3.9 Anulaciones (ANU)
- **ANU-01** Una venta no se borra: se anula con motivo obligatorio, usuario y fecha. El folio no se reutiliza.
- **ANU-02** Permisos: el staff solo puede anular ventas de la sesión abierta de su sucursal activa; el admin siempre. Después del cierre solo el admin, y la venta queda marcada en el corte (CAJ-06), que pasa a "Ajustado" (CAJ-11).
- **ANU-03** La anulación dispara `SaleVoided` (para revertir stock en el futuro).

### 3.10 Talonario y ventas manuales (MAN) — plan B sin internet
- **MAN-01** El admin genera un talonario imprimible en PDF para una sucursal, indicando cuántos folios. Cada nota lleva folio preimpreso de la serie manual de la sucursal (`PAD-M-0001`, consecutivo propio que no reinicia ni se repite), nombre de la sucursal y campos para fecha, hora, vendedor, y por helado: producto, tamaño, modalidad, toppings, extras; además total, descuento y motivo, y método de pago. Formato: hoja carta, 4 notas por hoja, solo original (se queda en la tienda), 100 folios por talonario por defecto (editable al generar).
- **MAN-02** Generar un talonario reserva el rango de folios impreso (queda registrado quién lo generó y cuándo). Se puede volver a descargar un rango ya emitido.
- **MAN-03** Pantalla "Captura de ventas manuales" (admin): sucursal, folio del talonario (debe estar dentro de un rango emitido y no haberse capturado), fecha y hora reales de la venta, usuario que vendió, líneas, descuento con motivo y pago. Se aplican las mismas reglas de cálculo que el POS, con los precios vigentes al momento de la captura.
- **MAN-04** La venta capturada queda con `is_manual = true`, el folio manual, quién la capturó y cuándo, y en bitácora.
- **MAN-05** Se asigna a la sesión de caja del día de la venta en esa sucursal:
  - sesión abierta → suma normalmente;
  - sesión cerrada → se agrega la venta sin reabrir la sesión y se genera un ajuste del corte (CAJ-11), conservando el corte original;
  - no hubo sesión ese día → la captura crea una sesión ya cerrada para ese día (origen "captura manual"), con fondo capturado por el admin; como no existe un corte original, sus totales se actualizan con cada captura.
- **MAN-06** El corte y los reportes distinguen las ventas manuales (conteo y monto).

### 3.11 Reportes (REP) — admin en modo Administración
- **REP-01** Panel inicial: ingresos por día, filtrable por sucursal o total de todas, en un rango de fechas (default: hoy, en la zona de la app; sucursal Todas y ventas legacy incluidas). Atajos "Hoy" y "Este mes" (del día 1 a hoy) como enlaces que conservan la sucursal y el filtro de legacy; un rango elegido se respeta. Reportes y Ventas siguen abriendo en el mes en curso.
- **REP-02** Métricas del periodo: total, órdenes (ventas), helados, otras piezas (productos de precio fijo), toppings sueltos (P-47), piezas por categoría (los toppings sueltos como "Toppings sueltos"), ticket promedio por orden y por helado (neto de las líneas de helado ÷ helados), extras, descuentos, efectivo/tarjeta, movimientos de efectivo, ventas manuales.
- **REP-03** Top toppings y desglose por categoría de topping (veces incluido, veces extra, piezas sueltas (P-47), importe de extras y de sueltos), distribución por categoría de producto (todas las piezas) y por producto (helados y productos fijos; los toppings sueltos no son productos) y por tamaño y modalidad (solo helados), por sucursal o global.
- **REP-04** Listado de sesiones de caja con diferencias de efectivo.
- **REP-05** Reporte de descuentos por usuario y motivo, con una sección de anulaciones por usuario (cuántas, total y cuántas después del cierre).
- **REP-06** Los reportes incluyen las ventas legacy (filtro para incluirlas o excluirlas). Casilla "Incluir ventas legacy", activada por defecto, en el panel, los reportes, Ventas (admin) y el CSV; el CSV de ventas marca cada venta legacy (columna "Legacy") y el resumen por día cuenta las órdenes legacy (P-45).
- **REP-07** Exportar a CSV (baja prioridad). Columna "Toppings sueltos" en ventas y por día; el detalle de una venta los muestra como "2 x Kiwi (extra endulzado)" (P-47).

### 3.12 Sitio público (WEB) — gestión solo admin
- **WEB-01** Sliders: imagen, orden, activo, título/texto y botón (texto + URL) opcionales.
- **WEB-02** Galería: imágenes con pie opcional, orden, activa.
- **WEB-03** Productos visibles en el sitio según su toggle "mostrar en sitio".
- **WEB-04** Toggle global de mostrar/ocultar precios. Si se muestran: precio base; si alguna sucursal tiene un override menor, se muestra "desde $X" con el menor precio efectivo.
- **WEB-05** Sucursales visibles en el sitio con dirección, horario, mapa y teléfono, tomados de la tabla de sucursales.
- **WEB-06** Datos generales: logo, redes sociales, WhatsApp, texto "Nosotros", datos fiscales y leyenda del ticket (TIC-01).
- **WEB-07** Toda imagen subida se valida (tipo y peso), se redimensiona (ancho máximo por uso) y se convierte a WebP.
- **WEB-08** El sitio no contiene enlaces ni referencias a la gestión.

### 3.13 Bitácora de actividad (BIT)
- **BIT-01** Registrar acciones relevantes: logins (AUT-10), cambios de usuarios, sucursales, catálogo, precios, sitio, apertura/cierre/reapertura/ajuste de caja, movimientos de efectivo, ventas, descuentos, anulaciones, reimpresiones, talonarios emitidos, ventas manuales capturadas.
- **BIT-02** Cada registro: usuario, sucursal (si aplica), acción, entidad afectada, detalle (antes/después cuando aplique), IP, fecha.
- **BIT-03** Consulta con filtros por usuario, sucursal, entidad, acción y fechas (admin), con la bitácora de accesos en otra pestaña.
- **BIT-04** Retención de 12 meses para bitácora de logins y de actividad; purga mensual vía scheduler. La información que debe conservarse sin límite (ajustes de cortes y cierres reemplazados por reaperturas) vive en tablas propias que no se purgan, no en la bitácora.

### 3.14 Migración del legacy (MIG)
- **MIG-01** Comando `buza:import-legacy-sales {ruta} [--dry-run] [--force]` que importa las ventas de una copia de `buza.db` a la sucursal Pádel (`PAD`). Idempotente e incremental por `id_ext`: se puede repetir con una copia más nueva y solo agrega lo nuevo (P-45).
- **MIG-02** Las filas de `ventas` (una por línea) se agrupan en ventas por (fecha, hora, vendor, folio); cada grupo genera una venta con sus líneas (renumeradas 1..n en el orden de `linea`) y toppings.
- **MIG-03** Folios válidos y no repetidos conservan su número en la serie regular de `PAD` (`PAD-001234`). Folios inválidos (`undefined`, `NaN`, vacíos, no numéricos) y las ocurrencias **más nuevas** de un folio repetido reciben folio legacy `LEG-000001…`; la más antigua conserva su número (P-45). El folio original se conserva siempre en `legacy_folio`.
- **MIG-04** Todas las ventas migradas quedan con `is_legacy = true` y son de solo lectura: no se anulan ni se reimprimen (rechazado en el servidor) y el POS nunca las muestra.
- **MIG-05** Por cada `vendor` legacy se crea (o reutiliza) un usuario **inactivo** con rol staff, asignado a `PAD`. Username `legacy.<vendor>` (las ventas con `vendor` vacío van a `legacy.desconocido`), nombre "<Vendor> (sistema anterior)" y contraseña aleatoria no usable. Los usernames `legacy.*` quedan reservados (P-45).
- **MIG-06** Las ventas legacy no pertenecen a ninguna sesión de caja (`cash_session_id` nulo, permitido solo si `is_legacy`); no aparecen en cortes ni en REP-04 (P-45).
- **MIG-07** El consecutivo regular de `PAD` queda en max(actual, máximo folio conservado). Si `PAD` ya tiene ventas no legacy con número ≤ ese máximo, el comando aborta sin escribir nada.
- **MIG-08** Productos, tamaños, modalidades y toppings legacy se mapean al catálogo nuevo solo por nombre normalizado, aunque estén inactivos, no disponibles en `PAD` o sin "Se vende"; los nombres se congelan en la línea. Un producto, tamaño o modalidad sin mapear aborta; un topping sin mapear se importa solo con su nombre. Los importes se toman tal como se registraron (no se recalculan con el catálogo); el descuento lleva el motivo "Importado del sistema anterior"; el pago se suma por venta.
- **MIG-09** El comando produce un reporte (también en `--dry-run`): ventas y líneas, ya importadas, folios conservados y lista `LEG` con su original, usuarios creados, sin mapear, extras sin identificar, cambios detectados en el origen y conciliación por mes y método de pago. Si la conciliación de lo escrito no cuadra, se revierte todo. Cada ejecución real deja un registro `legacy.sales_imported` en la bitácora.
- **MIG-10** Limitación documentada: las líneas que el legacy descartó por `INSERT OR IGNORE` (folio repetido el mismo día) **no existen en `buza.db` y no son recuperables**.

## 4. Requerimientos no funcionales

### 4.1 Plataforma
- **RNF-01** Laravel 12, PHP 8.3, MariaDB. Desarrollo local con MariaDB LTS estable; el código se limita a funciones de MariaDB ≥ 10.6. La versión exacta de Hostinger se verifica antes del primer deploy a staging.
- **RNF-02** Compatible con hosting compartido: sin root, sin procesos permanentes, sin websockets, sin colas persistentes. Tareas programadas vía un único cron de `schedule:run`. Eventos/listeners síncronos.
- **RNF-03** Entornos: local (WSL), staging (`dev.buza.click` y `gestion-dev.buza.click`), producción (`buza.click` y `gestion.buza.click`). Nunca se publica de local a producción sin pasar por staging.
- **RNF-04** Un solo proyecto Laravel; rutas separadas por dominio.
- **RNF-05** Frontend: Blade + Vite + Tailwind CSS + Alpine.js (build `@alpinejs/csp`).
- **RNF-06** Dispositivos soportados para la gestión: PC con Windows (Chrome/Edge) y tablet Android (Chrome). iPad/iOS fuera de alcance para impresión.

### 4.2 Seguridad
- **RNF-07** HTTPS forzado (redirección en `.htaccess` + URLs `https` forzadas en producción + HSTS en toda respuesta HTTPS). Verificación de proxy e IP real en staging antes de producción (`docs/arquitectura.md` §10.3).
- **RNF-08** Cookies `Secure`, `HttpOnly`, `SameSite=Lax`; cookie de sesión limitada al dominio de gestión.
- **RNF-09** Contraseñas con el hasher por defecto de Laravel (bcrypt).
- **RNF-10** CSRF en todos los formularios; escape de salida por defecto en Blade.
- **RNF-11** Autorización en servidor con Policies/Gates; nada se protege solo ocultando botones.
- **RNF-12** Cabeceras de seguridad: `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy` y CSP **sin `unsafe-eval` ni `unsafe-inline` para scripts** (posible gracias al build CSP de Alpine).
- **RNF-13** Aislamiento por sucursal mediante global scope que **falla cerrado**: sin sucursal activa no se devuelven registros de modelos con sucursal, salvo consultas explícitas de administración.
- **RNF-14** `gestion.buza.click` con `X-Robots-Tag: noindex, nofollow`, meta `noindex` y `robots.txt` con `Disallow: /`.
- **RNF-15** Secretos solo en `.env` del servidor, nunca en el repositorio. `APP_DEBUG=false` fuera de local.
- **RNF-16** Subida de archivos: validación de MIME real, tamaño máximo, nombres generados, sin ejecutar nada desde `storage`.
- **RNF-17** Sesiones en base de datos (`SESSION_DRIVER=database`) para poder invalidar las de un usuario.

### 4.3 Integridad de datos
- **RNF-18** Dinero en `DECIMAL(10,2)`; nunca `float`. Reglas de redondeo centralizadas en un servicio.
- **RNF-19** Folio único por sucursal y serie garantizado por constraint y asignación bajo bloqueo de fila.
- **RNF-20** Ventas y su detalle se guardan en una sola transacción.
- **RNF-21** Las líneas de venta guardan copia de nombres y precios vigentes (snapshot).
- **RNF-22** Fecha/hora siempre del servidor, zona `America/Mexico_City` (excepto ventas manuales, cuya fecha/hora real la captura el admin y se guarda además la hora de captura).
- **RNF-23** Respaldos automáticos de la BD (los de Hostinger + un dump programado propio).

### 4.4 Usabilidad
- **RNF-24** Interfaz en español, sin emojis.
- **RNF-25** POS usable en pantalla táctil (tablet Android) y en laptop/PC (≥ 1280×720); objetivos táctiles ≥ 44 px.
- **RNF-26** Registrar una venta típica (1–2 helados) en menos de 30 segundos.
- **RNF-27** Sitio público responsivo, imágenes WebP con `loading="lazy"`.

### 4.5 Rendimiento y operación
- **RNF-28** Confirmación de venta < 1 s en condiciones normales.
- **RNF-29** Sitio público con caché de consultas de contenido (invalidada al editar).
- **RNF-30** Logs de aplicación con rotación diaria.

### 4.6 Calidad
- **RNF-31** Pruebas con Pest; cada caso de uso con al menos una prueba; reglas de dinero (precio, descuento, tope, prorrateo, pago mixto, movimientos de efectivo), folios (regular, manual, legacy) y generación ESC/POS con pruebas unitarias.
- **RNF-32** Código en inglés; interfaz y documentación en español.

## 5. Historias de usuario

Formato: **HU-xx** Como *rol*, quiero *acción*, para *beneficio*. Criterios de aceptación (CA).

### Autenticación
**HU-01** Como staff, quiero iniciar sesión y entrar directo a mi sucursal, para empezar a vender sin pasos extra.
- CA1: con una sola sucursal asignada no se muestra selector.
- CA2: con varias sucursales se muestra el selector y la elegida queda como activa.
- CA3: con credenciales erróneas se muestra un mensaje genérico; al sexto intento en un minuto se bloquea temporalmente.

**HU-02** Como admin, quiero decidir si el 2FA es obligatorio para los administradores, para proteger el acceso a la administración sin imponerlo mientras no haga falta (P-44).
- CA1: con "Exigir verificación en dos pasos a administradores" activado, un admin sin 2FA configurado solo ve la pantalla de configuración y no puede desactivarlo; desactivado (por defecto), entra directo y puede activarlo o desactivarlo.
- CA2: con 2FA configurado se pide código tras la contraseña, con el ajuste activado o no.
- CA3: puedo usar un código de recuperación una sola vez.
- CA4 (P-29, provisional): si marco "Confiar en este dispositivo 30 días", en ese navegador no se me pide el código durante 30 días; se pide de nuevo si cambio o restablezco la contraseña, si se resetea o desactiva mi 2FA, si se me desactiva o si revoco el dispositivo.

**HU-03** Como admin, quiero cambiar entre modo Administración y modo Venta, para operar una caja cuando falte personal.
- CA1: al cambiar a Venta elijo sucursal y veo el POS de esa sucursal.
- CA2: si no hay caja abierta en esa sucursal, la abro yo.
- CA3: las ventas quedan con mi usuario y esa sucursal.

**HU-04** Como admin, si olvido mi contraseña, quiero que otro admin (o el responsable del servidor por SSH) me la restablezca, para no quedar fuera del sistema.
- CA1: recibo una contraseña temporal que debo cambiar al entrar.
- CA2: se cierran mis sesiones y se revocan mis dispositivos de confianza; mi 2FA no cambia y se sigue pidiendo.
- CA3: queda registrado como `password_reset` en la bitácora de accesos.
- CA4: no existe recuperación por correo para ningún rol.

### POS
**HU-05** Como staff, quiero armar una orden con varios helados y ver el total en vivo, para cobrar correctamente.
- CA1: el precio corresponde al tamaño, la modalidad y los extras con los precios de mi sucursal.
- CA2: no puedo elegir más toppings incluidos de los permitidos.
- CA3: en modalidad Mixto los toppings que pertenecen a ambas categorías aparecen una sola vez.
- CA4: no puedo agregar la línea si cobré extras sin elegir un topping por cada uno.

**HU-06** Como staff, quiero aplicar un descuento a la orden indicando el motivo, para atender promociones.
- CA1: con 10 % sobre $185 el descuento es $19 (redondeado a pesos).
- CA2: el descuento se reparte entre las líneas y la suma de las partes es exactamente el descuento total.
- CA3: sin motivo no se acepta; un monto mayor al subtotal no se acepta.
- CA4: si el admin configuró un tope, un descuento mayor se rechaza con mensaje.
- CA5: el descuento aparece en el corte con su motivo.

**HU-07** Como staff, quiero cobrar en efectivo, tarjeta o mixto, para registrar cómo pagó el cliente.
- CA1: en mixto el sistema rechaza la venta si efectivo + tarjeta ≠ total.
- CA2: el corte refleja exactamente lo capturado por método.

**HU-08** Como staff en la PC, quiero que al confirmar se imprima el ticket del cliente y después la copia de caja, para entregar comprobante y llevar control.
- CA1: el folio tiene el formato `PAD-000123` y es consecutivo en mi sucursal.
- CA2: se abren dos diálogos de impresión seguidos (cliente y caja) con formato de 58 mm.
- CA3: si cancelo la impresión la venta queda registrada y puedo reimprimirla.
- CA4: dos cajeros vendiendo a la vez en la misma sucursal nunca obtienen el mismo folio.

**HU-09** Como staff en la tablet Android, quiero imprimir por Bluetooth sin diálogos, para cobrar más rápido.
- CA1: con el driver RawBT, ticket cliente y copia de caja salen seguidos sin diálogo.
- CA2: el driver elegido se recuerda en la tablet.
- CA3: desde la configuración puedo imprimir una página de prueba.

**HU-10** Como staff, quiero reimprimir un ticket, para cuando el cliente lo pierda o falle la impresora.
- CA1: el ticket dice "REIMPRESIÓN" y es idéntico en contenido al original.
- CA2: la reimpresión queda registrada con mi usuario.

### Caja
**HU-11** Como staff, quiero abrir la caja con el fondo inicial, para empezar el turno.
- CA1: el fondo es obligatorio (puede ser 0).
- CA2: si ya hay una sesión abierta o cerrada hoy en la sucursal no puedo abrir otra.
- CA3: queda registrado quién abrió, cuándo y con cuánto.

**HU-12** Como staff con permiso, quiero registrar un retiro o gasto de caja con su motivo, para que el corte cuadre.
- CA1: sin permiso no veo la opción y el servidor rechaza la petición.
- CA2: el movimiento resta al efectivo esperado y aparece en el corte.

**HU-13** Como staff, quiero cerrar la caja y obtener el corte, para entregar cuentas al final del turno.
- CA1: el corte muestra totales, método de pago, movimientos, efectivo esperado, desglose y descuentos con motivo.
- CA2: puedo capturar el efectivo contado y ver la diferencia (opcional).
- CA3: tras cerrar no se pueden registrar ventas ni movimientos en esa sesión.
- CA4: puedo imprimir el corte con el driver de mi dispositivo.

**HU-14** Como admin, quiero reabrir la caja del día si se cerró por error, para seguir vendiendo.
- CA1: solo se puede reabrir la última sesión del día de esa sucursal.
- CA2: la reapertura queda en bitácora.
- CA3: los totales del cierre anterior se conservan en el historial de cierres de la sesión y siguen visibles después de la purga de la bitácora.

**HU-15** Como staff, quiero anular una venta de mi caja abierta con motivo, para corregir errores.
- CA1: la venta anulada no suma en corte ni reportes, pero sigue visible como anulada.
- CA2: no puedo anular ventas de sesiones cerradas; el admin sí, y quedan marcadas en el corte.

### Plan B sin internet
**HU-16** Como admin, quiero generar un talonario en PDF con folios preimpresos por sucursal, para que la tienda pueda vender si se cae internet.
- CA1: los folios siguen la serie manual de la sucursal (`PAD-M-0001`) sin repetirse entre talonarios.
- CA2: el PDF trae campos para producto, tamaño, modalidad, toppings, extras, total y pago.

**HU-17** Como admin, quiero capturar las ventas del talonario con su fecha y hora reales, para que el corte y los reportes estén completos.
- CA1: el folio debe pertenecer a un talonario emitido de esa sucursal y no estar capturado.
- CA2: la venta queda marcada como manual y suma a la sesión de caja de ese día.
- CA3: queda en bitácora quién la capturó.
- CA4: si la caja de ese día ya estaba cerrada, el corte original se conserva y el corte muestra "Ajustado" con la diferencia.

### Administración
**HU-18** Como admin, quiero ver los ingresos por día de cada sucursal o del total, para seguir el negocio.
- CA1: puedo filtrar por sucursal y por rango de fechas.
- CA2: los totales coinciden con la suma de los cortes cerrados del periodo.

**HU-19** Como admin, quiero fijar precios distintos en una sucursal y luego regresarlos al precio base, para manejar diferencias por plaza.
- CA1: el POS de esa sucursal usa el override; las demás, el base.
- CA2: "Aplicar precio base a todas" elimina los overrides tras confirmar.
- CA3: ventas anteriores conservan su precio.

**HU-20** Como admin, quiero dar de alta usuarios, asignarles sucursales y permisos, para controlar quién opera dónde.
- CA1: el usuario nuevo recibe contraseña temporal y debe cambiarla al entrar.
- CA2: un staff no puede operar en una sucursal no asignada aunque manipule la URL o el formulario.
- CA3: puedo habilitar o quitar el permiso de movimientos de efectivo.

**HU-21** Como admin, quiero gestionar toppings, tamaños y productos, para mantener el catálogo al día.
- CA1: desactivar un elemento lo oculta del POS sin afectar el historial.
- CA2: un topping puede marcarse en ambas categorías.

**HU-22** Como admin, quiero configurar el tope de descuento del staff, para controlar promociones.
- CA1: sin valor no hay tope; con valor, aplica a todos los staff.

**HU-23** Como admin, quiero consultar la bitácora de accesos y acciones, para auditar.
- CA1: veo usuario, IP, sucursal, acción y fecha, con filtros.

**HU-24** Como admin, quiero ver el historial de `buza.db` en los reportes de Pádel, para comparar con el desempeño actual.
- CA1: las ventas migradas aparecen marcadas como legacy y puedo excluirlas.
- CA2: las ventas con folio inválido o duplicado aparecen con folio `LEG-…` y su folio original.

### Sitio público
**HU-25** Como admin, quiero administrar sliders, galería, productos visibles, sucursales y datos generales del sitio, para mantenerlo actualizado sin programador.
- CA1: las imágenes subidas se convierten a WebP y se redimensionan.
- CA2: el toggle de precios oculta o muestra precios en todo el sitio; con overrides menores se muestra "desde $X".

**HU-26** Como visitante, quiero ver productos, fotos y sucursales con horario y mapa, para decidir visitar la tienda.
- CA1: no hay enlaces a la gestión.
- CA2: el sitio se ve bien en celular.

## 6. Decisiones

| ID | Decisión | Fecha |
|---|---|---|
| P-01 | Impresora actual Easytime MP210 (58 mm, área imprimible 48 mm, 384 puntos, 203 dpi, ESC/POS, USB + Bluetooth); dispositivos PC Windows y tablet Android. El servidor genera ticket y corte en HTML (CSS 58 mm, márgenes 0) y ESC/POS (base64). Drivers intercambiables: navegador (PC por USB), RawBT (Android por Bluetooth, esquema `rawbt:`, sin diálogo) y QZ Tray (PC, mejora futura). El driver se elige por dispositivo en una pantalla de configuración y se guarda en `localStorage`. Ancho parametrizable por sucursal (58/80), default 58. La impresión doble se envía seguida en RawBT y QZ Tray, y con dos diálogos en el navegador. iPad/iOS fuera de alcance (sin AirPrint). | 2026-11-29 |
| P-02 | Se migra el historial de `buza.db` a la sucursal Pádel (`PAD`): agrupar por (fecha, folio, vendor, hora); folios inválidos/duplicados con folio `LEG-…` conservando el original; todas las ventas migradas con `is_legacy = true`; usuarios inactivos para los vendor legacy; el consecutivo de `PAD` arranca después del máximo válido. Las líneas descartadas por `INSERT OR IGNORE` en el legacy no son recuperables. | 2026-11-29 |
| P-03 | Staging: `dev.buza.click` (sitio) y `gestion-dev.buza.click` (gestión). | 2026-11-29 |
| P-04 | Desarrollo local con MariaDB LTS estable; el código se limita a funciones de MariaDB ≥ 10.6; la versión exacta de Hostinger se verifica antes del primer deploy a staging. SSH, Composer y Git disponibles en el plan Unlimited. `public_html` apunta a `public/` de Laravel. | 2026-11-29 |
| P-05 | Staff puede aplicar descuentos con motivo obligatorio. Sin tope por defecto; tope configurable por el admin. Todo descuento queda en bitácora y en el corte. | 2026-11-29 |
| P-06 | Override por sucursal del precio de combinación y de extras; toppings incluidos globales. | 2026-11-29 |
| P-07 | Se acepta dependencia de internet. Plan B: talonario físico. En esta versión: PDF del talonario con folio preimpreso por sucursal en serie separada (`PAD-M-0001`) y pantalla de captura de ventas manuales (admin) con fecha/hora real, sucursal, folio del talonario y usuario que vendió; `is_manual = true`; suma a la sesión de caja de ese día (o la reabre según P-11); queda en bitácora. | 2026-11-29 |
| P-08 | Sucursales iniciales Pádel (`PAD`) y Reforma (`REF`). El consecutivo no reinicia. | 2026-11-29 |
| P-09 | Fondo inicial obligatorio (puede ser 0); arqueo opcional al cierre con diferencia. Retiros/gastos de caja entran en esta versión: movimientos de efectivo dentro de la sesión (tipo, monto, motivo obligatorio, usuario, hora) que restan al efectivo esperado y aparecen en el corte. Admin siempre puede registrarlos; staff solo con permiso habilitado por el admin (toggle por usuario). Quedan en bitácora. | 2026-11-29 |
| P-10 | Anulaciones: staff solo con sesión abierta; admin siempre; después del cierre solo admin y queda marcado en el corte. | 2026-11-29 |
| P-11 | Bloquear ventas y exigir cierre manual de sesiones de días anteriores; solo el admin puede reabrir la última sesión del día. | 2026-11-29 |
| P-12 | Obligatorio elegir un topping por cada extra cobrado. | 2026-11-29 |
| P-13 | Se mantienen los 3 productos sin efecto en precio (precio por tamaño × modalidad, base + override por sucursal). Si aparecen productos con precio propio se agrega `product_id` a la matriz sin rediseñar. | 2026-11-29 |
| P-14 | Login por username. **Sin recuperación de contraseña por correo para ningún rol** (no habrá buzón SMTP; `MAIL_MAILER=log` en todos los entornos): un admin restablece la contraseña con una contraseña temporal y, si no hay otro admin, se usa `php artisan buza:reset-password {username}` por SSH (contraseña temporal, cierra sesiones, revoca dispositivos de confianza, registra `password_reset`, no toca el 2FA). Se recomienda tener al menos dos admins. 2FA de admin: configurable desde el 2026-12-05 (ver P-44; antes obligatorio); opcional para staff. Reemplaza la versión del 2026-11-29 (admin con recuperación por correo). | 2026-12-02 |
| P-15 | El sitio muestra el precio base, o "desde $X" si hay overrides menores. | 2026-11-29 |
| P-16 | Bitácoras con retención de 12 meses, purga mensual vía scheduler. | 2026-11-29 |
| P-17 | El admin en modo Venta usa la sesión abierta de la sucursal; si no hay, la abre él. | 2026-11-29 |
| P-18 | Ticket configurable desde datos generales; leyenda por defecto "Este ticket no es un comprobante fiscal"; campos opcionales de razón social y RFC. | 2026-11-29 |
| P-19 | Ventas manuales: sesión del día abierta → suma normal; sesión cerrada → se agrega la venta sin reabrir y se genera un ajuste; sin sesión ese día → la captura crea una sesión cerrada (`origin = manual_capture`) con fondo capturado por el admin. El corte original no se sobrescribe: los totales originales y los recalculados se guardan por separado, y el corte muestra "Ajustado" con la diferencia y bitácora. Aplica también a anulaciones posteriores al cierre. | 2026-11-29 |
| P-20 | Talonario: hoja carta, 4 notas por hoja, solo original (para la tienda), 100 folios por defecto. | 2026-11-29 |
| P-21 | Ventas legacy con `vendor` vacío se asignan al usuario inactivo genérico `legacy-desconocido`. | 2026-11-29 |
| P-30 | El correo es opcional para todos los roles, también para admin: sin recuperación por correo (P-14) ya no se usa para nada. Se quitó `users_admin_email_check`; `email` sigue siendo `UNIQUE` cuando existe. `buza:create-admin --email` es opcional (pregunta "Correo (opcional, Enter para omitir)"; vacío = sin correo). | 2026-12-02 |
| P-42 | Catálogo por categorías (CAT-07..09, PRE-07..09, POS-12) | **Datos:** `product_categories` (`kind` `ice_cream`/`fixed`; Helados, Panadería y Cafetería se insertan en la migración, sin precios); `products.category_id` (los existentes pasan a Helados), `products.price` DECIMAL(10,2) nulo y `branch_product_prices` con el mismo tipo y la misma conversión `Money` que `branch_size_prices`; `all_branches` + pivotes `branch_product`/`branch_size`; `sale_items.kind`, `category_id`, `category_name` (las líneas existentes pasan a `ice_cream`/Helados), con `size_id`, `size_name` y `topping_mode` nulos en líneas fijas. **Restricción para la futura importación del historial legacy:** `sale_items` exige `subtotal = unit_price × quantity + extras_total`, helado con tamaño y modalidad y cantidad 1, línea fija sin tamaño, modalidad, incluidos ni extras; la importación debe construir las líneas así. **Precios:** los fijos se editan solo en `/admin/precios` (base) y en la página de la sucursal (override). Ningún precio nuevo en código ni semillas; `CatalogSeeder` solo corre en local y testing y ningún seeder sobrescribe datos existentes (no se aplica hacia atrás a los precios ya sembrados). **Venta:** las fresas (con crema, con helado) son productos fijos que no descuentan helado; `items_count` ("Helados") cuenta solo helados; el promedio por helado usa el neto de las líneas de helado. Las líneas guardan `product_id` para el inventario futuro (`SaleCompleted`). **Bitácora:** creación/edición/activación de categorías y productos, precio fijo base y override (antes/después por etiqueta "Panadería · Brownie"), disponibilidad de producto y tamaño (`*.availability_updated`) y "Se vende" (`sold` antes/después en `prices.base_updated`). | 2026-12-03 |
| P-44 | **2FA de administradores configurable** (AUT-03, AUT-07, HU-02; reemplaza "2FA obligatorio para admin" de P-14). Ajuste global "Exigir verificación en dos pasos a administradores" en Ajustes > Seguridad (`/admin/ajustes/seguridad`, solo admin, con confirmación reciente de contraseña `password.confirm`), **desactivado por defecto** (clave `security.require_admin_two_factor` en `settings`). **Activado:** comportamiento anterior (`RequireTwoFactorForAdmins` manda a `/seguridad/2fa` al admin sin 2FA confirmado; el admin no puede desactivar el suyo). **Desactivado:** un admin sin 2FA entra directo; quien lo tiene activo sigue pasando por el reto de Fortify y puede desactivarlo (gate `disable-own-two-factor`). Activarlo siempre se permite: la pantalla avisa qué admins activos no tienen 2FA y a cada uno (también a quien lo guarda) se le manda a configurarlo en su siguiente petición. Staff sin cambios (opcional). Bitácora: `settings.security_updated` con antes/después en el campo `admin_2fa_required` (`ActivityLogger` descarta toda clave con `two_factor`). **Contraseñas:** mínimo 12 caracteres para admin y 10 para staff (`Role::minPasswordLength()`) al cambiar la propia (también la temporal) y en `buza:create-admin`; las temporales generadas al crear o restablecer miden 14. Las existentes no se invalidan (un staff ascendido a admin conserva la suya hasta cambiarla). Se mantienen rate limiting, bloqueo, `login_logs`, inactividad, dispositivos de confianza, reset de 2FA desde Usuarios y `buza:reset-2fa` (sus mensajes de "deberá configurar" solo aparecen con el ajuste activado). | 2026-12-05 |
| P-45 | **Importación del historial de ventas** (MIG-01..09, REP-06; concreta P-02 y cambia MIG-03 y MIG-06). Comando `buza:import-legacy-sales {ruta} [--dry-run] [--force]`: copia el archivo a `storage/app/legacy`, lo lee en solo lectura y borra la copia. Todo a `PAD` con `is_legacy = 1`, en una sola transacción. **Agrupación** por (fecha, hora, vendor, folio). **Folios:** número válido y libre → se conserva (`PAD-%06d`); en un número repetido la venta más antigua lo conserva y las demás reciben `LEG-%06d`; los inválidos reciben `LEG`; el original siempre en `legacy_folio`. Consecutivo de `PAD` = max(actual, máximo conservado); **fail-closed**: si `PAD` tiene ventas no legacy con número ≤ ese máximo, aborta sin escribir. **Importes tal como se registraron:** `unit_price` = bruto de la línea − extras, `extras_total` = `extra_monto`, descuento de la venta = Σ `descuento_monto` con su tipo y valor y el motivo "Importado del sistema anterior"; pago desde las líneas. **Mapeo** solo por nombre normalizado, aunque el producto, tamaño o topping esté inactivo, no disponible en `PAD` o sin "Se vende"; producto, tamaño o modalidad sin mapear aborta (hay que importar antes el catálogo de la misma copia); topping sin mapear se importa con nombre y sin `topping_id`. Extras identificados por posición (incluidos, extras endulzados, extras sanísimos) cuando los precios de extra × cantidades cuadran con `extra_monto`; si no, todos como incluidos y el importe solo en `extras_total`. **Usuarios** `legacy.<vendor>` inactivos, staff, en `PAD`, sin contraseña usable; `legacy.*` reservado. **Sin caja:** `cash_session_id` nulo solo si `is_legacy` (CHECK). **Idempotente e incremental** por `id_ext` (`sale_items.legacy_id_ext`, con checksum de la fila): una fila importada que cambió en el origen se reporta y no se toca. `sold_at` = fecha y hora en la zona de la app, igual que una venta nueva. Conciliación por mes y método de pago desde la base antes de confirmar; si no cuadra, se revierte. Un registro `legacy.sales_imported` por ejecución con los conteos, el SHA-256 de la base de origen y si fue inicial o incremental. **REP-06:** casilla "Incluir ventas legacy" (activada por defecto) en panel, reportes, Ventas y CSV; columna "Legacy" en el CSV de ventas y "Órdenes legacy" en el de días. **Solo lectura:** sin anular ni reimprimir (rechazado en el servidor) y fuera del POS. Copia analizada (2026-12-05): 2,924 filas, 2,193 ventas, 22 `LEG`, máximo conservado 2183, neto $272,995.00. | 2026-12-05 |
| P-46 | **Extras y panel** (POS-02, REP-01). Los extras de las dos categorías (Endulzados y Sanísimos) se cobran en toda modalidad con toppings, como en el legacy; "Sin toppings" no lleva extras. Regla en `ToppingMode::extraCategoryCodes()` (servidor: `PriceQuote` y `OrderBuilder`; POS: `modes[].extras`); los **incluidos** siguen limitados a las categorías de la modalidad (`categoryCodes()`). POS: secciones de extras plegables (Alpine CSP), plegadas por defecto y al iniciar una orden nueva, con cuántos extras lleva y su importe en el encabezado; cambiar de modalidad conserva los extras si la nueva los admite y, al pasar a Sin toppings, los quita con aviso. El panel de ingresos abre en hoy con atajos "Hoy" y "Este mes". | 2026-12-05 |
| P-47 | **Toppings sueltos** (POS-12, TIC-01, CAJ-04, REP-02, REP-03, REP-07). Se venden toppings sin helado ("2 x Chocolate Turin extra"). **Datos:** línea `sale_items.kind = 'topping'` (enum `SaleLineKind`: `ice_cream`, `fixed`, `topping`; `CategoryKind` queda solo para categorías de producto) sin producto ni categoría de producto (`product_id` y `category_id` nulos solo en estas líneas), `product_name` = nombre congelado del topping, `category_name` = "Toppings sueltos", cantidad 1–99, `unit_price` = precio de extra, `extras_total` = 0; y **exactamente un** hijo `sale_item_toppings.kind = 'standalone'` con el topping, su categoría y el precio (la cantidad es la de la línea). Esa regla abarca dos tablas: la garantiza `CompleteSale` (aborta la venta si no se cumple) y la cubre una prueba. CHECK nuevos o cambiados: `sale_items_kind_check`, `sale_items_product_check` (helados y fijos siguen exigiendo producto y categoría), `sale_items_topping_check`, `sale_item_toppings_kind_check`, `sale_item_toppings_price_check` (incluidos en $0) y `sale_item_toppings_standalone_check` (un suelto siempre tiene topping). **La migración no reescribe datos** (solo estructura; ventas existentes y legacy intactas). **Su reversión falla mientras existan líneas `topping`.** **Precio:** el precio de extra efectivo de la categoría en la sucursal (base u override), el mismo que un extra dentro del helado; ningún precio nuevo. **Precio de extra efectivo $0 = ese topping no se vende suelto en esa categoría** (en el POS la sección se muestra "Sin precio" y deshabilitada; dentro del helado un extra a $0 se sigue cobrando a $0). Solo toppings activos y de esa categoría; un topping de ambas categorías se cobra según la sección donde se tocó. **POS:** pestaña propia "Toppings" después de Helados (oculta si ninguna categoría tiene precio > $0). Se mezcla con helados y productos fijos; el descuento se prorratea con el `DiscountCalculator` actual. **Ticket, copia y corte:** "2 x Kiwi (extra endulzado)" con importe y "c/u"; en el corte, "Toppings sueltos" aparte (ni helados ni productos). **Reportes y CSV:** columna "sueltos" en el top de toppings y por categoría; piezas en el panel y el CSV; el promedio por helado no cambia. El nombre "Toppings sueltos" queda reservado: `CategoryRequest` rechaza crear o renombrar una categoría con ese nombre (sin distinguir mayúsculas, acentos ni espacios). | 2026-12-05 |
| P-48 | **Pausa entre ticket y copia de caja** (TIC-02, TIC-04, TIC-06, TIC-08). Con RawBT en la tablet (MP210 de 58 mm sin cortador) el ticket cliente y la copia de caja salían seguidos sin tiempo para cortar. **Ajuste por dispositivo** en `/impresion`, en `localStorage` junto al driver: "Pausa entre ticket y copia", un valor por driver (sin elección: activada con RawBT, desactivada con navegador), y "Avance de papel (líneas)" de 0 a 10, **4 por defecto** (unos 17 mm, para que la barra de corte quede debajo del texto), solo para ESC/POS: se aplica al final de cada parte (ticket, copia, reimpresión, corte y página de prueba) y sustituye al `feed(3)` fijo; el servidor lo valida (0–10) y sin valor usa 4. **Flujo con pausa:** al cobrar el POS pide `job=customer`; el servidor registra solo el ticket cliente y responde también la copia de caja (`copy`) **sin registrarla**. El panel muestra "Corta el ticket y toca Imprimir copia" con "Imprimir copia" (botón grande) y "Omitir copia"; "Nueva venta" no aparece mientras tanto. "Imprimir copia" entrega la copia al driver **en el mismo click, antes de cualquier espera** (Android solo abre el intent de RawBT con el gesto del usuario) y después registra `cash_copy` (`POST /ventas/{venta}/impresiones/copia`, `outcome: printed`); "Omitir copia" registra `cash_copy_skipped` ("Copia de caja omitida"). Luego vuelve la orden nueva. Si falla el ticket cliente, se comporta como sin pausa (aviso con el folio, sin ofrecer la copia); si falla la copia o el registro de la omisión, el panel sigue con el error para reintentar u omitir; si la copia se imprimió pero no se registró, se cierra con un aviso. Si se cierra la pestaña sin tocar nada, el ticket cliente queda registrado y la copia no. **Nota (2026-12-08, bugfix):** el panel no aparecía porque el POS comparaba la venta por identidad de objeto y Alpine la devuelve envuelta en un proxy; ahora compara por folio o por número de impresión, y las pruebas JS corren dentro de la reactividad real de Alpine. **Recarga durante la pausa:** si Chrome descarta la pestaña al abrir RawBT, al volver a cargar el POS se muestra de nuevo el panel cuando la última venta de esa sesión de caja y ese usuario tiene ticket cliente registrado, no tiene copia impresa ni omitida y se cobró hace **10 minutos o menos**; el POS pide la copia con el driver y el avance de papel del dispositivo (`GET /ventas/{venta}/impresiones/copia`, sin registrar nada) y, si no se puede preparar, ofrece "Reintentar" u "Omitir copia". La copia se registra **una sola vez por venta**: `GET` y `POST …/impresiones/copia` responden **409** si ya quedó impresa (también con el original) u omitida, y el POS cierra el panel sin aviso (otra pestaña ya la registró). **Sin pausa** todo sigue igual (`job=original`: navegador con dos diálogos seguidos, RawBT con un solo envío). **Reimprimir** no cambia (solo ticket cliente con "REIMPRESIÓN"). **Datos:** migración `2026_12_11_000000_add_cash_copy_skipped_print_type` amplía el `CHECK` de `print_logs.type`; su reversión falla mientras existan copias omitidas. | 2026-12-07 |

Decisiones técnicas complementarias (2026-11-29):
- Alpine.js con build `@alpinejs/csp` para que la CSP no requiera `unsafe-eval`.
- `SESSION_DRIVER=database`.
- Tailwind CSS + Vite confirmado.
- Aprobados: serie separada para folios manuales (`PAD-M-0001`) referenciando el talonario; tope de descuento solo para staff; todas las ocurrencias de un folio legacy repetido pasan a `LEG-…`.
- `mike42/escpos-php` se valida contra PHP 8.3 al instalarlo; si no es compatible, se reemplaza por un generador ESC/POS propio en `app/Services/Printing`.
- Reapertura (complemento de P-11 y P-16): los totales del cierre anterior se guardan como fila inmutable en `cash_session_adjustments` con `reason = 'reopened'`, tabla que no se purga; la bitácora solo registra el evento.

Decisiones técnicas complementarias (2026-11-30, módulo de autenticación):
- AUT-02: en cada sucursal varios dispositivos comparten IP pública, por lo que solo cuentan los intentos fallidos, el éxito limpia el contador usuario+IP y existe `buza:unlock` para quitar un bloqueo. Riesgo documentado en `docs/arquitectura.md` §10.2.
- Sin "recordarme": la cookie persistente reautenticaría tras la expiración por inactividad (AUT-06). El servidor ignora el parámetro `remember`.
- Mensajes en español con `lang/es` escrito a mano (solo las claves usadas), sin dependencia.
- `login_logs.branch_id` se agrega con el módulo de sucursales.

Decisiones técnicas complementarias (2026-12-01, módulo de autenticación):
- AUT-03: si un admin pierde el teléfono y los códigos de recuperación, se recupera con `php artisan buza:reset-2fa {username}` por SSH (opción `--temp-password` para además asignar una contraseña temporal). Queda en `login_logs` con el evento `two_factor_reset`. Al entrar debe volver a configurar el 2FA solo si el ajuste de seguridad lo exige (P-44). Se recomienda tener al menos dos admins para que el camino normal sea USR-04.
- `/seguridad/2fa` pide confirmar la contraseña antes de mostrarse (muestra la clave secreta); los códigos de recuperación se muestran una sola vez.

Decisiones técnicas complementarias (2026-12-02, cambio de P-14):
- Se quitaron `Features::resetPasswords()` de Fortify, las rutas `/recuperar` y `/restablecer`, sus vistas, el broker `admins` con su proveedor `active_admins`, el límite por IP de `/recuperar` y los textos del correo. P-23 queda sin efecto.
- `buza:reset-password {username}` (Action `App\Actions\Users\ResetPassword`, reutilizable por el módulo de usuarios): pide confirmación (sin interacción no hace nada), asigna contraseña temporal con `SetTemporaryPassword`, rota `remember_token`, borra sus sesiones, revoca sus dispositivos de confianza y registra `password_reset` con `user_agent = 'consola: buza:reset-password'`. No toca el 2FA: un admin que perdió también el teléfono usa además `buza:reset-2fa`.
- **Se recomienda tener al menos dos admins**: así el restablecimiento normal lo hace otro admin y el SSH queda como último recurso.

## 7. Preguntas abiertas

Decisiones provisionales tomadas el 2026-12-01 sin confirmación, aplicadas con la opción más conservadora. Pasan a "Decisiones" al confirmarse.

| # | Tema | Decisión provisional |
|---|---|---|
| P-22 | Límite del reto 2FA | 5 intentos por minuto por usuario retado (compartido entre sus sesiones e IPs), no por sesión. Al pasarlo vuelve al reto con el mensaje genérico de bloqueo; no se registra en `login_logs` (los códigos fallidos sí, como `two_factor_failed`). |
| P-23 | Recuperación de contraseña | **Sin efecto** desde el 2026-12-02: se eliminó la recuperación por correo (P-14). |
| P-24 | `buza:create-admin` | La contraseña la teclea quien ejecuta el comando (oculta, con confirmación), como dice `modelo-datos.md` §7, y no es temporal. Username `^[a-z0-9._-]{3,50}$` (la regla definitiva llega con USR-01). `DatabaseSeeder` ya no crea el usuario de prueba de Laravel. |
| P-25 | Cabeceras | `SecurityHeaders` y `NoIndex` son globales (ambos dominios, también `/up` y errores). El sitio usa la misma CSP que la gestión más `object-src 'none'`. HSTS de 1 año sin `includeSubDomains` ni `preload`. |
| P-26 | Indexación fuera de producción | Fuera de producción ambos dominios llevan `X-Robots-Tag: noindex` y `robots.txt` con `Disallow: /`. Se eliminó `public/robots.txt` estático. |

Decisiones provisionales tomadas el 2026-12-02 sin confirmación (DECISIÓN PROVISIONAL), con la opción más conservadora:

| # | Tema | Decisión provisional |
|---|---|---|
| P-27 | HTTPS y proxies | `URL::forceHttps()` solo en producción (staging sigue el esquema de la petición). Redirección 301 en `.htaccess` que respeta `X-Forwarded-Proto` y excluye `*.localhost`, `127.0.0.1` y `/.well-known/acme-challenge/`. **No se confía en ningún proxy** hasta verificar en staging (`docs/arquitectura.md` §10.3); si hace falta, solo rangos concretos del proveedor, nunca `'*'`. |
| P-28 | Páginas de error | Vistas propias 403, 404, 419, 429, 500, 503 y genéricas 4xx/5xx. Layout de gestión solo en `GESTION_DOMAIN`; cualquier otro host (sitio, `www`, IP directa) usa el del sitio, que nunca enlaza a la gestión. 419 en el sitio solo ofrece "Volver al inicio". Nunca se muestra el mensaje de la excepción (ni el de `abort()`). |
| P-29 | Confiar en este dispositivo (2FA) | Propuesta implementada para revisión: 30 días fijos desde que se confía (sin renovación ni rotación del token en cada uso); una cookie por navegador (si otro usuario confía en el mismo navegador, reemplaza al anterior y su fila se borra); no se ata a user agent ni IP (solo se muestran); también se puede confiar tras usar un código de recuperación; se revoca además con la contraseña temporal asignada por un admin (`SetTemporaryPassword`); el login con dispositivo de confianza deja `success` + `trusted_device_used`; cookie `Secure` si `SESSION_SECURE_COOKIE` o producción; revocar exige confirmación reciente de la contraseña; sin tope de dispositivos por usuario; disponible para admin y staff con 2FA. |

Decisiones provisionales tomadas el 2026-12-03 sin confirmación (DECISIÓN PROVISIONAL), módulo de sucursales y usuarios:

| # | Tema | Decisión provisional |
|---|---|---|
| P-31 | Sucursal activa y modos (AUT-04, AUT-05) | En la sesión solo se guarda `active_branch_id`; el modo se deriva (con sucursal = Venta, sin ella = Administración). Se revalida en cada petición (`ResolveBranchContext`): si la sucursal se desactiva o se desasigna, se quita con aviso y el staff vuelve a elegir (o entra directo si le queda una). Staff sin sucursal activa asignada: se cierra su sesión y vuelve al login con "No tienes una sucursal asignada. Contacta al administrador." Solo cuentan las sucursales activas (una activa + una inactiva = entra directo). No hay `/modo/venta`: el admin entra a Venta eligiendo sucursal en `/sucursal` y vuelve con `POST /modo/administracion`; ambos regeneran la sesión. Con modo equivocado se redirige a `/` con aviso (no 403); sin rol admin, 403. La sucursal elegida se escribe en la fila `success` de `login_logs` del login actual. |
| P-32 | Sucursales (SUC-01, SUC-02) | "Tiene ventas" = "ya emitió folios" (`last_folio_number > 0` o `last_manual_folio_number > 0`): desde entonces el código y la serie manual no cambian (la tabla de ventas aún no existe; cada venta incrementa el consecutivo). El slug se genera del nombre al crear (único, con sufijo `-2`, `-3`…) y no se edita, para que las URLs del sitio sean estables. Serie manual vacía = `<código>-M`. Horario en hasta 4 filas fijas (días, abre, cierra) sin JS; las filas vacías se ignoran. Baja lógica con la casilla "Activa"; sin borrar. Código validado también en BD (`CHECK` `^[A-Z]{3}$`). |
| P-33 | Usuarios (USR-01..04, USR-06) | Contraseña temporal generada por el sistema (14 letras y números) al crear y al restablecer, mostrada una sola vez; el usuario debe cambiarla al entrar. Staff necesita al menos una sucursal; los admin no llevan filas en `branch_user` ni el permiso de movimientos de efectivo (siempre pueden). Un admin no puede desactivarse, restablecer su propia contraseña o 2FA (para eso están `/contrasena` y `/seguridad/2fa`) ni quitarse el rol. Nunca queda el sistema sin un admin activo (`AdminGuard`, con bloqueo de filas para cambios simultáneos) al desactivar o degradar. Reset de contraseña y de 2FA registran `user_agent = 'admin: {username}'`. Confirmación del navegador antes de desactivar o restablecer. Sin bitácora de actividad aún (BIT llega con su módulo); USR-05 parcial: la lista muestra el último acceso. URLs visibles en español (`/crear`, `/editar`, `/estado`, `/restablecer-contrasena`, `/quitar-2fa`). |

Decisiones provisionales tomadas el 2026-12-04 sin confirmación (DECISIÓN PROVISIONAL), módulo de catálogo y precios:

| # | Tema | Decisión provisional |
|---|---|---|
| P-34 | Catálogo (CAT-01..05) | La imagen del producto (columna `image_path`) se sube con el módulo del sitio público, que trae el procesamiento de imágenes; este módulo no la edita. El slug del producto se genera al crearlo y no se edita. "Mostrar en sitio" solo existe en productos (tamaños y toppings no se muestran sueltos). Los nombres de tamaño, topping y producto son únicos sin distinguir mayúsculas ni acentos (collation de la BD): "Mazapán" y "Mazapan" son el mismo. Un tamaño nuevo se crea con el precio de cada modalidad que vende (desde P-42 la matriz puede no estar completa: "Se vende"); después sus precios se editan solo en `/admin/precios`. Incluidos: 0 a 10. Las categorías de topping son fijas: en `/admin/precios` se editan su nombre y su precio de extra. Desactivar no tiene efecto en el POS hasta que exista (CAT-06). |
| P-35 | Precios (PRE-01..05) | Importes de 0 a 99,999,999.99 con hasta dos decimales, sin signo ni separadores. En la pantalla de una sucursal, dejar vacío o escribir el mismo precio que el base = sin override (la sucursal sigue los cambios del base); solo se resaltan como "Propio" los distintos. "Aplicar precio base a todas" se ofrece por cada precio que alguna sucursal tenga distinto (con el número de sucursales) y para todos a la vez, siempre con confirmación del navegador. Cambiar el precio base no toca los overrides. La aritmética de dinero usa centavos enteros (`Money`), sin dependencias nuevas. |
| P-36 | Importación del catálogo legacy | Comando aparte `buza:import-legacy-catalog {ruta}` (la importación de ventas `buza:import-legacy` llega después y reutiliza `LegacyDatabase` y `LegacyName`). Siempre trabaja sobre una copia en `storage/app/legacy` abierta en solo lectura. Reemplaza los precios base y extras por los del legacy, refleja `activo` de tamaños y toppings (un topping "ambos" queda activo si alguna de sus filas lo está) y no renombra lo que ya existe. Una combinación que falte en `precios_tam` se crea con el precio "sin toppings" y 0 incluidos, y se reporta para revisarla. Los productos Natural, Sabor y Combinado se crean si faltan (el legacy no los tenía en tabla); otros `ventas.tipo` y `ventas.tam` desconocidos solo se reportan. "Arandano" y "Arandanos" no se fusionan: se reportan como posible duplicado para que la dueña decida. |

Decisiones provisionales tomadas el 2026-12-05 sin confirmación (DECISIÓN PROVISIONAL), módulo de caja y punto de venta:

| # | Tema | Decisión provisional |
|---|---|---|
| P-37 | Venta (POS-02..09) | Cada línea es un helado (`quantity = 1`, como el legacy); hasta 30 líneas por venta. Un topping incluido que está en ambas categorías se guarda con la primera categoría de la modalidad (Endulzados antes que Sanísimos). Se permite descuento del 100 % (venta de $0). El descuento nunca supera el subtotal. Pago mixto: efectivo y tarjeta mayores a 0 y sumando exacto el total; el efectivo recibido (opcional) debe cubrir la parte en efectivo. La clave de idempotencia la genera el servidor (al cargar el POS y en cada respuesta); repetirla devuelve la misma venta solo al mismo usuario. Tras un error de red el POS conserva la clave, así reintentar no duplica. El próximo folio que se muestra es informativo (POS-10). |
| P-38 | Caja (CAJ-01..11) | Una caja abierta de un día anterior bloquea ventas y también retiros y gastos; sí se puede ver y cerrar. Reabrir: solo admin, solo la caja de hoy, solo si no hay otra abierta en la sucursal; el cierre reemplazado queda en `cash_session_adjustments` (`reopened`). Un ajuste por anulación posterior al cierre calcula la diferencia de efectivo contra el arqueo original (no se vuelve a contar). Una venta se marca "Anulada después del cierre" si no estaba anulada en el corte original. La impresión de ticket y corte era una vista HTML simple con "Imprimir" del navegador, provisional hasta el módulo de tickets (TIC); reemplazada el 2026-12-03 (P-40). |
| P-39 | Anulaciones y reportes | El staff anula ventas de su sucursal activa solo mientras su caja está abierta (también la de un día anterior aún abierta); el admin siempre, desde Venta o desde Administración. Bitácora de actividad (BIT) de descuentos, movimientos, anulaciones, reaperturas y ajustes: implementada el 2026-12-03 (P-41). El panel del admin (REP-01/02) está en `/` en modo Administración, con rango máximo de un año y solo ventas completadas. |

Decisiones provisionales tomadas el 2026-12-03 sin confirmación (DECISIÓN PROVISIONAL), módulo de tickets e impresión:

| # | Tema | Decisión provisional |
|---|---|---|
| P-40 | Tickets e impresión (TIC-01..09) | La impresión se registra en `print_logs` cuando el dispositivo la pide (POST de impresión), no al terminar: el navegador no avisa si se canceló el diálogo. Tras cobrar se imprime el original (ticket cliente + copia de caja) y, al terminar o fallar, el POS vuelve solo a una orden nueva ("Nueva venta" cierra el panel sin esperar); el folio, total y cambio quedan en un aviso "Última venta", con el error si la impresión falló (2026-12-03, tras la prueba manual en Edge). La reimpresión se hace desde Ventas: "Reimprimir" imprime solo el ticket cliente con "REIMPRESIÓN". El motivo del descuento va en la copia de caja, no en el ticket del cliente. Una venta anulada se imprime con "ANULADA". La página de prueba no se registra (no tiene venta ni corte). `print_logs` aún no tiene `manual_folio_batch_id` (llega con los talonarios). El HTML no fija `@page size` (`58mm auto` no es CSS válido): solo márgenes 0 y ancho de 48/72 mm; el largo lo define el papel de la impresora. El logo para ESC/POS se invierte (líneas blancas del logo → puntos negros) a 224 puntos de ancho. Las páginas HTML de ticket permiten iframes del mismo origen (`X-Frame-Options: SAMEORIGIN`, `frame-ancestors 'self'`) para el driver Navegador; el resto sigue en `DENY`. Los textos del ticket se editan en `/admin/ajustes/ticket`; vacío = no se imprime. CP850 sigue pendiente de validar en la MP210 real con la página de prueba. |

Decisiones provisionales tomadas el 2026-12-03 sin confirmación (DECISIÓN PROVISIONAL), bitácora de actividad y reportes:

| # | Tema | Decisión provisional |
|---|---|---|
| P-41 | Bitácora y reportes (BIT-01..04, REP-01..07) | **Bitácora:** un solo escritor, `ActivityLogger`, llamado desde las Actions (se crearon `UpdateProduct`, `UpdateSize`, `UpdatePosSettings` y `UpdateTicketSettings`, que antes guardaban en el controlador). Excepciones: el cambio de la propia contraseña se registra desde `App\Actions\Fortify\UpdateUserPassword` y el 2FA propio desde los eventos de Fortify (listener `RecordOwnTwoFactorChanges`), solo si el usuario autenticado es el mismo; "2FA activado" = confirmado. El reset de 2FA por un admin queda como `user.two_factor_reset`, sin duplicar. Activar/desactivar producto, tamaño o topping es el campo `is_active` de su formulario: se registra como `activated`/`deactivated` (con el resto de cambios en el detalle). Las ediciones sin cambios no se registran. La IP es `request()->ip()`, igual que `login_logs` (no se tocó `trustProxies`). El detalle guarda antes/después solo de los campos que cambiaron; nunca contraseñas, tokens ni secretos de 2FA (se filtran por nombre en cualquier nivel). Precios: se registran por etiqueta legible ("Grande · Endulzados", "Extra Sanísimos"); los de sucursal con `null` = usa el base. La venta se registra al crearse (no en un reintento idempotente) y el descuento como acción aparte (`sale.discount_applied`). Solo la reimpresión de un ticket entra a la bitácora; las demás impresiones quedan en `print_logs`. El filtro "entidad" es la parte de la acción antes del punto (`sale`, `prices`, `settings`…), porque precios y ajustes no tienen fila propia. Pantallas en `/admin/bitacora/actividad` y `/admin/bitacora/accesos`, 50 por página, mes en curso por defecto. Purga mensual `prune-activity-logs` en proceso. **Reportes:** solo ventas completadas, por día de negocio; la sección de anulaciones de REP-05 es la única que mira las anuladas (por día de negocio de la venta) y cuenta "después del cierre" las que generaron un ajuste `void_after_close`. Distribuciones agrupadas por el nombre congelado en la venta, como el corte. REP-04 vive en `/admin/cajas` y usa el corte vigente (el último ajuste si está "Ajustado"; la diferencia del cierre original se muestra aparte). **CSV (REP-07):** `/admin/reportes/exportar?tipo=ventas|dias`, UTF-8 con BOM, coma y punto decimal; una fila por venta con el detalle de helados en una columna (no una fila por helado); el resumen por día incluye días sin ventas; solo las celdas de texto se protegen contra fórmulas (`= + - @`, tabulador, retorno de carro). El filtro de ventas legacy (REP-06) se implementó con P-45. Numeración: en el pedido de esta fase "REP-05" era el CSV; en este documento el CSV es REP-07 y REP-05 es descuentos (ambos implementados). |

Decisiones provisionales tomadas el 2026-12-04 sin confirmación (DECISIÓN PROVISIONAL), catálogo por categorías:

| # | Tema | Decisión provisional |
|---|---|---|
| P-43 | Detalles de P-42 | El nuevo requisito del POS es **POS-12** (POS-10 ya existía). Un producto puede moverse entre categorías de precio por producto, pero no entre Helados y otra. "Aplicar precio base a todos los precios" conserva los overrides de productos sin precio base (si no, dejarían de venderse). Tocar un producto fijo en el POS suma a la línea existente del mismo producto; la cantidad máxima por línea es 99 y no lleva nota. El ticket muestra "2 x Brownie" con el importe de la línea y "$35.00 c/u" debajo si hay más de una pieza; la copia de caja agrupa por producto. El corte agrega "Por categoría" en `summary.categories` (los cortes cerrados antes de esta fase no lo tienen y no se recalculan); tamaños y modalidades del corte son solo de helados. El CSV agrega la columna "Otras piezas" en ventas y por día. Una pestaña de categoría fija sin productos disponibles no se muestra. |
