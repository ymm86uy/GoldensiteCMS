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

La atención de la reserva, la confirmación del comprador y la liquidación son operaciones distintas. Solo un pago verificado y una reserva atendida permiten confirmar la entrega. Después, el administrador puede registrar la transferencia al vendedor que ya realizó fuera del CMS. Este registro no envía dinero ni implementa una transferencia automática mediante Stripe Connect. Los gastos del proveedor, impuestos y transporte no se descuentan automáticamente del ejemplo de comisión.

## Recuperación y conciliación

Los reintentos inmediatos reutilizan el mismo identificador idempotente. Un intento incierto antiguo no crea otro pago automáticamente. En su fila administrativa, abrir «Consultar intento en Stripe», introducir el identificador de sesión y confirmar la contraseña. El servidor consulta exclusivamente la API oficial; no acepta una URL arbitraria ni un estado de pago escrito por el usuario.

La consulta comprueba que la sesión pertenece a esa reserva. Una sesión abierta recupera su enlace; una sesión vencida verificada libera el intento; una sesión pagada consulta también el cargo expandido. Si hay reembolso, disputa o faltan datos suficientes del cargo, se exige revisión. El registro conserva las revisiones recibidas fuera de orden para que un aviso antiguo de éxito no vuelva a habilitar una liquidación.

Los reembolsos y disputas se gestionan en el proveedor. El CMS retiene su aviso y detiene la liquidación para revisión; todavía no ofrece una resolución automática completa de disputas. Una sesión desconocida o sin datos verificables permanece bloqueada para conciliación. No se reinicia a mano un intento únicamente porque haya fallado la red.

## Validación antes de producción

Las pruebas automatizadas utilizan bases aisladas, credenciales sintéticas y un transporte simulado. No prueban la disponibilidad de una cuenta bancaria ni acreditan cargos externos. Queda pendiente validar con una cuenta real de pruebas: pago aceptado y rechazado, autenticación adicional, eventos repetidos o retrasados, sesión vencida, desconexión, reembolso y confirmación de entrega.

Referencias oficiales: [Checkout](https://docs.stripe.com/api/checkout/sessions/create), [consulta de sesión](https://docs.stripe.com/api/checkout/sessions/retrieve), [idempotencia](https://docs.stripe.com/api/idempotent_requests).

## Evolución del producto

El objetivo funcional incluye portal del vendedor, logística y seguimiento, reputación basada en compras verificadas, devoluciones, disputas y liquidaciones automatizadas con un proveedor habilitado. Estas capacidades se incorporarán sobre el Marketplace nativo después de comprobar la compra; no están anunciadas como disponibles por esta integración.
