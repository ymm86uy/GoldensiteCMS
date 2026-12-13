# Commerce & Sales

El catálogo, el detalle público, el carrito y los pedidos usan `goldensite_products`. Marketplace mantiene su implementación y sus tablas independientes.

## Administración y compatibilidad

- `/admin/commerce` y el alias existente `/admin/sales` usan el mismo controlador. Se respeta la ruta administrativa configurada y la licencia nativa del módulo.
- Los productos admiten borrador, publicado y retirado, imagen de la biblioteca o subida mediante el analizador nativo, precio en USD y existencias opcionales.
- Los productos antiguos de `goldensite_products` conservan su ID; el inventario nuevo queda en NULL para no inventar existencias. NULL significa inventario no limitado.
- Si hay productos en la antigua tabla `products`, el panel permite importar lotes de 100 como borradores. La tabla de correspondencias evita duplicados y conserva los originales. No se publica ni se fusiona automáticamente.
- Los carritos de la implementación anterior se conservan en la sesión y se remapean mediante esa correspondencia; no se aceptan precios procedentes del navegador.

## Pedidos

Los formularios usan CSRF nativo y un solo carrito de sesión. Los importes se calculan en céntimos desde la base de datos. Antes de confirmar se revisan de nuevo estado, precio y existencias; un cambio de precio exige revisar el resumen.

Crear un pedido pendiente reserva existencias mediante una transacción y bloqueo de filas ordenadas por producto. El token único de confirmación impide duplicar pedidos o descuentos al reintentar. Cancelar devuelve las unidades una sola vez. Un pedido resuelto no se reabre automáticamente. Los pedidos antiguos sin líneas se conservan.

El panel muestra las líneas y los precios que tenía el pedido al registrarse. La revisión del producto impide sobrescribir cambios concurrentes de inventario. Los comprobantes públicos solo se muestran a la sesión que creó el pedido.

**No hay cobro en línea integrado.** Registrar o completar un pedido no certifica un pago. Una pasarela, impuestos, gastos de envío y devoluciones económicas requieren una fase posterior.

## Migración y pruebas

El esquema añade inventario a la tabla existente y tablas de correspondencia, líneas e idempotencia. Se aplica mediante el migrador nativo; no hay creación de tablas en peticiones públicas.

La prueba `tests/commerce.php` se ejecuta desde `tests/install.php` con `GOLDENSITE_TEST_COMMERCE=1`, un instalador Comercial y una base nueva cuyo nombre empiece por `goldensite_test_`. Usa una identidad de firma temporal exclusiva de la instalación de prueba. Cubre importación, precios manipulados, CSRF, pedidos repetidos, inventario concurrente, cancelación, edición desactualizada y renderizado con la composición publicada.
