# Pagos del Marketplace

Esta integración amplía el Marketplace existente. No modifica Commerce & Sales ni sustituye las reservas o el historial anterior. El catálogo actual utiliza USD, sin conversión de moneda.

## Configuración

En Marketplace → Ajustes → Método de pago se elige entre solo reservas, Stripe Checkout y transferencia bancaria con confirmación manual. Guardar requiere sesión administrativa, autorización de la ruta, CSRF y contraseña actual. Las claves se cifran con el almacén privado existente del CMS; el formulario nunca muestra sus valores guardados.

Stripe comienza en pruebas. Antes de activar el entorno real, el administrador de cada instalación debe disponer de una cuenta que admita su país y modelo comercial y comprobar el recorrido con su cuenta de pruebas. El dinero se cobra en la cuenta configurada por ese administrador. El CMS no procesa ni almacena números de tarjeta.

El endpoint es la URL canónica HTTPS del sitio seguida de `/marketplace/payments/stripe/webhook`. En local se puede recibir mediante el reenvío oficial de Stripe CLI; no se publica el servidor local en Internet automáticamente. Registrar los eventos indicados en el panel. HTTP únicamente se admite en el retorno de las pruebas locales.

## Autenticación bancaria 3D Secure

Stripe permite elegir autenticación automática, solicitarla cuando esté disponible o preferir un desafío interactivo. El servidor transmite la opción en `payment_method_options[card][request_three_d_secure]`. El banco emisor decide el flujo final; solicitar un desafío no garantiza que aparezca una pantalla interactiva. Ninguna opción desactiva la autenticación que exija el banco. El CMS no pide, guarda ni verifica códigos bancarios por su cuenta.

Con pagos abiertos se conserva esta política para que los reintentos mantengan los mismos parámetros. Las pruebas locales comprueban el parámetro enviado; el desafío y su resultado deben comprobarse después con la cuenta de pruebas del proveedor. [Guía oficial de 3D Secure](https://docs.stripe.com/payments/3d-secure/authentication-flow).

## Estado de la reserva y del cobro

Una reserva descuenta inventario una sola vez. Iniciar el pago fija la comisión y el ingreso previsto del vendedor; cambios posteriores del porcentaje no alteran esos importes. El retorno del navegador no acredita un cobro. Stripe debe notificarlo con una firma vigente y datos que coincidan con la reserva, el intento, el importe, la moneda y el entorno.

Una transferencia bancaria permanece pendiente hasta que el administrador comprueba el ingreso en su banco e introduce su referencia y contraseña. Subir un comprobante no confirma automáticamente un pago.

La atención de la reserva, la confirmación del comprador y la liquidación son operaciones distintas. Solo un pago verificado y una reserva atendida permiten confirmar la entrega. Con la opción automática desactivada, el administrador registra la transferencia al vendedor que ya realizó fuera del CMS. Los gastos del proveedor, impuestos y transporte no se descuentan automáticamente del ejemplo de comisión.

## Liquidación automática con Stripe Connect

La opción automática utiliza la tabla de cuentas de liquidación del vendedor y la cola ModuleJobs existentes. Vincular una cuenta requiere contraseña administrativa; la API del proveedor comprueba su identificador, la capacidad de transferencias y su habilitación para recibir desembolsos. No se solicitan ni almacenan sus claves o números de cuenta bancaria. Las cuentas de pruebas y reales se mantienen separadas. No se cambia un destinatario con liquidaciones abiertas.

La confirmación del comprador registra la entrega y la tarea en una sola transacción. El importe neto se conserva desde el inicio del pago, junto con la comisión acordada. Repetir la confirmación no crea otra tarea. La transferencia se procesa exclusivamente mediante el trabajador de módulos ya existente, no durante la petición del comprador. Configurar su ejecución periódica y comprobar su actividad antes de habilitar liquidaciones reales.

El trabajador comprueba otra vez al vendedor, el cargo original, el importe y los avisos de revisión. Envía el neto a la cuenta conectada mediante Stripe Transfers, asociado al cargo y con una clave idempotente estable. La comisión permanece en la cuenta de la plataforma; los gastos de Stripe, devoluciones y contracargos se concilian aparte. Una transferencia a una cuenta conectada no acredita por sí sola un ingreso en su banco: Stripe aplica la programación y disponibilidad de esa cuenta. El país, la relación entre cuentas y el modelo comercial deben estar admitidos por Stripe Connect. [Transferencias separadas del cobro](https://docs.stripe.com/connect/separate-charges-and-transfers).

Una pérdida de respuesta conserva el intento y su destinatario. Los reintentos próximos mantienen el mismo importe y clave; pasado el periodo de seguridad no se reenvía automáticamente. La administración puede consultar una transferencia existente por su identificador, sin crear otra. Las cuentas incompletas bloquean el proceso; después de corregirlas se puede preparar de nuevo una tarea que todavía no intentó enviar dinero. Una comisión del 100 % deja un neto cero y no inventa una transferencia de valor cero.

Las transferencias bancarias manuales continúan por su recorrido anterior. No se presenta como automática una transferencia bancaria que el CMS no ejecuta. Un reembolso o una disputa posteriores a una transferencia ya efectuada requieren conciliación y, si corresponde, reversión en el proveedor; esta integración no garantiza recuperar automáticamente dinero ya transferido.

## Recuperación y conciliación

Los reintentos inmediatos reutilizan el mismo identificador idempotente. Un intento incierto antiguo no crea otro pago automáticamente. En su fila administrativa, abrir «Consultar intento en Stripe», introducir el identificador de sesión y confirmar la contraseña. El servidor consulta exclusivamente la API oficial; no acepta una URL arbitraria ni un estado de pago escrito por el usuario.

La consulta comprueba que la sesión pertenece a esa reserva. Una sesión abierta recupera su enlace; una sesión vencida verificada libera el intento; una sesión pagada consulta también el cargo expandido. Si hay reembolso, disputa o faltan datos suficientes del cargo, se exige revisión. El registro conserva las revisiones recibidas fuera de orden para que un aviso antiguo de éxito no vuelva a habilitar una liquidación.

Los reembolsos y disputas se gestionan en el proveedor. El CMS retiene su aviso y detiene la liquidación para revisión; todavía no ofrece una resolución automática completa de disputas. Una sesión desconocida o sin datos verificables permanece bloqueada para conciliación. No se reinicia a mano un intento únicamente porque haya fallado la red.

## Validación antes de producción

Las pruebas automatizadas utilizan bases aisladas, credenciales sintéticas y un transporte simulado. No prueban la disponibilidad de una cuenta bancaria ni acreditan cargos externos. Queda pendiente validar con una cuenta real de pruebas: pago aceptado y rechazado, autenticación adicional, eventos repetidos o retrasados, sesión vencida, desconexión, reembolso y confirmación de entrega.

Referencias oficiales: [Checkout](https://docs.stripe.com/api/checkout/sessions/create), [consulta de sesión](https://docs.stripe.com/api/checkout/sessions/retrieve), [idempotencia](https://docs.stripe.com/api/idempotent_requests).

## Evolución del producto

El objetivo funcional incluye portal del vendedor, logística y seguimiento, reputación basada en compras verificadas y gestión completa de devoluciones y disputas. Estas capacidades se incorporarán sobre el Marketplace nativo después de comprobar la compra y la liquidación externa; no están anunciadas como disponibles por esta integración.
