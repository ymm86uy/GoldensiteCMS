<link rel="stylesheet" href="/assets/marketplace.css?v=2">
<div class="nx-market">
<header class="nx-mkt-hero">
    <div><p class="nx-mkt-kicker">GOLDENSITE / OPERACIONES COMERCIALES</p><h1>Marketplace</h1><p>Gestiona productos, vendedores y reservas desde un solo lugar.</p></div>
    <a class="nx-btn primary" href="/marketplace">Ver tienda ↗</a>
</header>
<?php if (!empty($restricted)): ?>
<p role="alert">Activa la licencia de Goldensite Marketplace desde el catálogo de módulos.</p>
<?php return; endif; ?>
<?php if ($notice || $error): ?><p class="nx-mkt-note" role="<?= $error?'alert':'status' ?>"><?= $e($error ?: $notice) ?></p><?php endif; ?>
<div class="nx-mkt-metrics">
<?php foreach (['Productos'=>$counts['products'],'Publicados'=>$counts['published'],'Publicados sin stock'=>$counts['exhausted'],'Reservas pendientes'=>$pending['total']] as $label=>$value): ?>
    <div><span><?= $e($label) ?></span><strong><?= (int)$value ?></strong></div>
<?php endforeach; ?>
</div>
<nav class="nx-mkt-nav" aria-label="Secciones del Marketplace"><a href="#mkt-catalogo">Catálogo</a><a href="#mkt-vendedores">Vendedores</a><a href="#mkt-reservas">Reservas</a><a href="#mkt-ajustes">Ajustes</a></nav>
<div class="nx-mkt-workspace" id="mkt-catalogo">
<section class="nx-mkt-panel" id="mkt-producto">
    <h2><?= $edit?'Editar producto':'Nuevo producto' ?></h2>
    <?php if ($edit): ?><p><a href="<?= $e($base) ?>#mkt-producto">Crear otro producto</a></p><?php endif; ?>
    <?php if (!$vendors): ?><p>Registra primero un vendedor para publicar productos.</p><?php endif; ?>
    <form method="post" action="<?= $e($base) ?>" enctype="multipart/form-data" class="nx-mkt-form">
        <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="action" value="save_product">
        <input type="hidden" name="product_id" value="<?= (int)($edit['id']??0) ?>">
        <input type="hidden" name="original_stock" value="<?= (int)($edit['stock']??0) ?>">
        <label>Título<input name="title" required maxlength="150" value="<?= $e($edit['title']??'') ?>"></label>
        <label>Vendedor<select name="vendor_id" required><option value="">Seleccionar</option><?php foreach ($vendors as $vendor): ?><option value="<?= (int)$vendor['id'] ?>" <?= ($edit['vendor_id']??null)===$vendor['id']?'selected':'' ?>><?= $e($vendor['store_name']) ?></option><?php endforeach; ?></select></label>
        <label>Categoría<select name="category"><?php foreach ($categories as $category): ?><option <?= ($edit['category']??'General')===$category['name']?'selected':'' ?>><?= $e($category['name']) ?></option><?php endforeach; ?></select></label>
        <div class="nx-mkt-fields"><label>Precio (USD)<input name="price" type="number" min="0.01" max="999999.99" step="0.01" required value="<?= $e($edit['price']??'') ?>"></label><label>Stock disponible<input name="stock" type="number" min="0" max="1000000" required value="<?= (int)($edit['stock']??0) ?>"></label></div>
        <label><input type="checkbox" name="tax_exempt" value="1" <?= !empty($edit['tax_exempt'])?'checked':'' ?>>Artículo exento de IVA</label>
        <label>Envío / Delivery por pedido (USD, importe final sin IVA adicional)<input name="shipping_price" type="number" min="0" max="999999.99" step="0.01" value="<?= $e(\App\Core\Money::decimal((int)($edit['shipping_cents']??0))) ?>"></label>
        <label>Estado<select name="status"><?php foreach (['draft'=>'Borrador','published'=>'Publicado','out_of_stock'=>'Agotado'] as $key=>$label): ?><option value="<?= $key ?>" <?= ($edit['status']??'draft')===$key?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <label>Descripción<textarea name="description" maxlength="3000" rows="3"><?= $e($edit['description']??'') ?></textarea></label>
        <label>Dirección de imagen<input name="image_url" maxlength="255" value="<?= $e($edit['image_url']??'') ?>"></label>
        <label>O cargar una foto<input type="file" name="product_image" accept="image/jpeg,image/png,image/webp,image/gif"></label>
        <button class="nx-btn primary" <?= !$vendors?'disabled':'' ?>>Guardar producto</button>
    </form>
</section>
<section class="nx-mkt-panel">
    <h2>Catálogo global</h2>
    <form method="get" action="<?= $e($base) ?>" class="nx-mkt-inline"><label>Buscar en el catálogo<input name="q" maxlength="100" value="<?= $e($q) ?>" placeholder="Producto, categoría o vendedor"></label><button class="nx-btn">Buscar</button></form>
    <div class="nx-table-wrap"><table class="nx-table"><thead><tr><th>Producto</th><th>Precio</th><th>Stock</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
    <?php foreach ($products as $item): ?>
    <tr><td><strong><?= $e($item['title']) ?></strong><small><?= $e(($item['store_name']??'Vendedor no disponible').' · '.$item['category']) ?></small></td><td>USD <?= $e($item['price']) ?></td><td><?= (int)$item['stock'] ?></td><td><?= $e(['draft'=>'Borrador','published'=>'Publicado','out_of_stock'=>'Agotado'][$item['status']]??'Sin estado') ?></td><td><div class="nx-mkt-inline"><a href="<?= $e($base) ?>?edit=<?= (int)$item['id'] ?>#mkt-producto">Editar</a>
    <?php if ($item['status']!=='draft'): ?><form method="post" action="<?= $e($base) ?>"><input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>"><input type="hidden" name="product_id" value="<?= (int)$item['id'] ?>"><button class="nx-btn small" name="action" value="archive_product">Retirar</button></form><?php endif; ?></div></td></tr>
    <?php endforeach; ?>
    <?php if (!$products): ?><tr><td colspan="5">No hay productos para esta búsqueda.</td></tr><?php endif; ?>
    </tbody></table></div>
    <nav class="nx-mkt-nav" aria-label="Páginas del catálogo administrativo"><?php if ($page>1): ?><a href="<?= $e($base.'?'.http_build_query(['q'=>$q,'page'=>$page-1])) ?>#mkt-catalogo">Anterior</a><?php endif; ?><?php if ($hasNext): ?><a href="<?= $e($base.'?'.http_build_query(['q'=>$q,'page'=>$page+1])) ?>#mkt-catalogo">Siguiente</a><?php endif; ?></nav>
</section>
</div>
<section class="nx-mkt-panel" id="mkt-vendedores">
    <h2>Vendedores</h2>
    <form method="post" action="<?= $e($base) ?>" class="nx-mkt-inline">
        <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>"><input type="hidden" name="vendor_id" value="0"><input type="hidden" name="status" value="pending">
        <label>Nombre de la tienda<input name="store_name" required maxlength="100"></label><label>Usuario o correo existente<input name="account" required maxlength="150"></label><button class="nx-btn" name="action" value="save_vendor">Registrar vendedor</button>
    </form>
    <?php foreach ($vendors as $vendor): ?><form method="post" action="<?= $e($base) ?>" class="nx-mkt-inline nx-mkt-line">
        <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>"><input type="hidden" name="vendor_id" value="<?= (int)$vendor['id'] ?>">
        <strong><?= $e($vendor['store_name']) ?> <small>Cuenta #<?= (int)$vendor['user_id'] ?></small></strong>
        <label>Estado<select name="status"><?php foreach (['pending'=>'Pendiente','active'=>'Activo','suspended'=>'Suspendido'] as $key=>$label): ?><option value="<?= $key ?>" <?= $vendor['status']===$key?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <button class="nx-btn small" name="action" value="save_vendor">Guardar estado</button>
    </form><?php endforeach; ?>
</section>
<section class="nx-mkt-panel" id="mkt-reservas">
    <h2>Reservas de inventario</h2><p>Una reserva pendiente aparta unidades. Cancelarla devuelve las unidades al catálogo. Marcarla como atendida registra la entrega.</p>
    <p class="nx-mkt-note">Las reservas conservan su estado operativo separado del cobro. Un comprobante o el regreso desde el proveedor no acreditan un ingreso.</p>
    <div class="nx-table-wrap"><table class="nx-table"><thead><tr><th>Reserva</th><th>Comprador</th><th>Producto</th><th>Total</th><th>Estado y acciones</th></tr></thead><tbody>
    <?php foreach ($reservations as $row): ?><tr>
        <td>#<?= (int)$row['id'] ?><small><?= $e($row['created_at']) ?></small></td><td><?= $e($row['username']??('Cuenta #'.$row['buyer_id'])) ?></td>
        <td><?= $e($row['product_title']) ?><small><?= (int)$row['quantity'] ?> unidades · <?= $e($row['store_name']) ?></small></td><td><?= $e(\App\Core\Money::display((int)$row['total_cents'])) ?></td>
        <td><?= $e(['pending'=>'Pendiente','fulfilled'=>'Atendida','cancelled'=>'Cancelada'][$row['status']]??'') ?>
        <small>Pago: <?= $e(['unpaid'=>'Sin pago','preparing'=>'Preparando','pending'=>'Pendiente de confirmación','paid'=>'Verificado','review'=>'Requiere revisión'][$row['payment_status']]??'Sin pago') ?><?= $row['payment_mode']==='test'?' · PRUEBA':'' ?></small>
        <?php if ($row['commission_bps']!==null): ?><small>Comisión <?= $e(\App\Core\Money::display((int)$row['platform_commission_cents'])) ?> · vendedor <?= $e(\App\Core\Money::display((int)$row['vendor_earnings_cents'])) ?></small><?php endif; ?>
        <?php if ($row['payment_status']==='paid' || in_array($row['settlement_status'],['paid','blocked','uncertain','queued','processing','not_due'],true)): ?><small>Liquidación: <?= $e(['held'=>'Esperando entrega confirmada','ready'=>'Lista para pagar al vendedor','paid'=>'Confirmada','queued'=>'En cola de transferencia','processing'=>'Procesando transferencia','uncertain'=>'Pendiente de conciliación','blocked'=>'Bloqueada para revisión','not_due'=>'Sin importe neto a transferir'][$row['settlement_status']]??'Revisar') ?></small><?php endif; ?>
        <?php if ($row['settlement_reference']): ?><small>Referencia: <?= $e($row['settlement_reference']) ?></small><?php endif; ?>
        <?php if ($row['invoice_number']): ?><small><a href="/marketplace?invoice=<?= (int)$row['id'] ?>">Factura PDF <?= $e($row['invoice_number']) ?></a> · correo: <?= $e(['queued'=>'pendiente','sending'=>'entrega por comprobar','sent'=>'aceptado por el servidor de correo','uncertain'=>'entrega por comprobar'][$row['invoice_mail_state']]??'revisar') ?></small>
            <?php if (in_array($row['invoice_mail_state'],['sending','uncertain'],true)): ?><details><summary>Revisar entrega del correo</summary><p>Una respuesta perdida no demuestra que el destinatario no lo recibió. Comprueba el buzón y los registros SMTP antes de reenviar para evitar duplicados.</p><form method="post" action="<?= $e($base) ?>" class="nx-mkt-form"><input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>"><input type="hidden" name="action" value="retry_invoice_mail"><input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>"><label><input type="checkbox" name="delivery_checked" value="1" required>Comprobé que la factura no se recibió</label><label>Tu contraseña administrativa<input type="password" name="current_password" required autocomplete="current-password"></label><button class="nx-btn small">Preparar reenvío</button></form></details><?php endif; ?>
        <?php endif; ?>
        <?php if ($row['payment_status']==='review' && $row['settlement_status']==='paid'): ?><p class="nx-mkt-note" role="status">Revisión financiera: liquidación enviada. Reembolsado al comprador: <?= $e(\App\Core\Money::display((int)$row['refunded_cents'])) ?>. Recuperado del vendedor: <?= $e(\App\Core\Money::display((int)$row['recovered_cents'])) ?>. El cobro conserva su revisión; la recuperación solo se confirma con el proveedor.</p><?php endif; ?>
        <?php foreach (($reversals[$row['id']]??[]) as $reversal): ?><details><summary>Recuperación <?= $e(['queued'=>'en cola','processing'=>'en proceso','uncertain'=>'pendiente de conciliación','blocked'=>'requiere revisión','done'=>'confirmada'][$reversal['state']]??'requiere revisión') ?> · objetivo <?= $e(\App\Core\Money::display((int)$reversal['target_cents'])) ?></summary>
            <p>Devolución acumulada: <?= $e(\App\Core\Money::display((int)$reversal['refund_cents'])) ?>. <?= $reversal['reference']?'Referencia: '.$e($reversal['reference']):'Sin referencia confirmada.' ?></p>
            <?php if ($reversal['state']!=='done'): ?><form method="post" action="<?= $e($base) ?>" class="nx-mkt-form">
                <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>"><input type="hidden" name="reversal_id" value="<?= $e($reversal['id']) ?>">
                <label>Tu contraseña administrativa<input type="password" name="current_password" autocomplete="current-password" required></label>
                <?php if ($reversal['attempted_at']!==null): ?><label>Referencia de reversión del proveedor<input name="reversal_reference" maxlength="191"></label><button class="nx-btn small" name="action" value="reconcile_reversal">Consultar reversión existente</button><?php endif; ?>
                <?php if (in_array($reversal['job_state'],['failed','cancelled','uncertain'],true) && ($reversal['attempted_at']===null || strtotime($reversal['attempted_at'].' UTC')>=time()-79200)): ?><button class="nx-btn small" name="action" value="retry_reversal">Reintentar la misma recuperación</button><?php endif; ?>
            </form><?php endif; ?>
        </details><?php endforeach; ?>
        <?php if ($row['payment_status']==='paid' && $row['settlement_attempted_at']===null && ($row['settlement_status']==='blocked' || in_array($row['settlement_job_state']??'', ['uncertain','failed'],true))): ?><form method="post" action="<?= $e($base) ?>" class="nx-mkt-form">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>"><input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
            <label>Tu contraseña administrativa<input type="password" name="current_password" autocomplete="current-password" required></label>
            <button class="nx-btn small" name="action" value="resume_settlement">Preparar liquidación tras corregir la cuenta</button>
        </form><?php endif; ?>
        <?php if ($row['settlement_key'] && $row['settlement_attempted_at']!==null && in_array($row['settlement_status'],['uncertain','processing','blocked'],true)): ?><details><summary>Consultar transferencia en Stripe</summary>
        <form method="post" action="<?= $e($base) ?>" class="nx-mkt-form">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>"><input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
            <label>Identificador de transferencia<input name="transfer_reference" maxlength="191" required value="<?= $e($row['settlement_reference']??'') ?>"></label>
            <label>Tu contraseña administrativa<input type="password" name="current_password" autocomplete="current-password" required></label>
            <button class="nx-btn small" name="action" value="reconcile_transfer">Consultar transferencia existente</button>
        </form><p>Esta consulta verifica una transferencia ya creada; no vuelve a enviar dinero.</p></details><?php endif; ?>
        <?php if ($row['payment_provider']==='stripe' && $row['payment_token']): ?><details><summary>Consultar intento en Stripe</summary>
        <form method="post" action="<?= $e($base) ?>" class="nx-mkt-form">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>"><input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
            <label>Identificador de sesión<input name="stripe_session" maxlength="191" value="<?= $e($row['payment_reference']??'') ?>" placeholder="Identificador de sesión del panel de Stripe" required></label>
            <label>Tu contraseña administrativa<input type="password" name="current_password" autocomplete="current-password" required></label>
            <button class="nx-btn small" name="action" value="reconcile_payment">Consultar estado en Stripe</button>
        </form><p>Si se perdió la respuesta inicial, localiza la sesión en Stripe y pega su identificador. Esta consulta no crea otro cobro.</p></details><?php endif; ?>
        <?php if (($row['payment_provider']==='bank_transfer' && $row['payment_status']==='pending') || ($row['payment_status']==='paid' && $row['settlement_status']==='ready')): ?>
        <form method="post" action="<?= $e($base) ?>" class="nx-mkt-form">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>"><input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
            <label>Referencia del movimiento bancario<input name="payment_reference" maxlength="191" required></label>
            <label>Tu contraseña administrativa<input type="password" name="current_password" autocomplete="current-password" required></label>
            <button class="nx-btn small" name="action" value="<?= $row['payment_status']==='pending'?'confirm_bank':'record_settlement' ?>"><?= $row['payment_status']==='pending'?'Confirmar ingreso recibido':'Registrar pago al vendedor ya realizado' ?></button>
        </form><?php endif; ?>
        <?php if ($row['status']==='pending' && in_array($row['payment_status'],['unpaid','paid'],true)): ?><form method="post" action="<?= $e($base) ?>" class="nx-mkt-inline">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>"><input type="hidden" name="action" value="resolve_reservation"><input type="hidden" name="reservation_id" value="<?= (int)$row['id'] ?>">
            <button class="nx-btn small" name="status" value="fulfilled">Atender</button><?php if ($row['payment_status']==='unpaid'): ?><button class="nx-btn small" name="status" value="cancelled">Cancelar</button><?php endif; ?>
        </form><?php endif; ?></td>
    </tr><?php endforeach; ?>
    <?php if (!$reservations): ?><tr><td colspan="5">Las reservas de la tienda aparecerán aquí.</td></tr><?php endif; ?>
    </tbody></table></div>
    <?php if ($reservationPage>1 || $hasMoreReservations): ?>
    <nav class="nx-mkt-nav" aria-label="Páginas de reservas">
        <?php if ($reservationPage>1): ?><a href="<?= $e($base) ?>?reservation_page=<?= $reservationPage-1 ?>#mkt-reservas">Anterior</a><?php endif; ?>
        <?php if ($hasMoreReservations): ?><a href="<?= $e($base) ?>?reservation_page=<?= $reservationPage+1 ?>#mkt-reservas">Siguiente</a><?php endif; ?>
    </nav>
    <?php endif; ?>
    <?php if ($history): ?><details><summary>Historial anterior · últimos 20 registros</summary>
        <p>Registros de la versión anterior. El estado histórico no acredita un pago.</p>
        <div class="nx-table-wrap"><table class="nx-table"><thead><tr><th>Registro</th><th>Producto</th><th>Importe registrado</th><th>Estado anterior</th></tr></thead><tbody>
        <?php foreach ($history as $row): ?><tr><td>#<?= (int)$row['id'] ?> <small><?= $e($row['created_at']) ?></small></td><td><?= $e($row['title']??'Producto retirado') ?> · <?= (int)$row['quantity'] ?> unidades</td><td>USD <?= $e($row['total_amount']) ?></td><td><?= $e(['pending'=>'Pendiente','completed'=>'Completado','cancelled'=>'Cancelado'][$row['status']]??'Sin estado') ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    </details><?php endif; ?>
</section>
<div class="nx-mkt-workspace" id="mkt-ajustes">
    <section class="nx-mkt-panel"><h2>Facturas, IVA y entrega</h2>
        <p>Configura el emisor y el IVA aplicable a esta instalación. Cada producto puede ser exento y tener un coste de entrega. El envío es un importe final separado, sin IVA adicional. La comisión se calcula sobre el total cobrado, como en las compras existentes.</p>
        <form method="post" action="<?= $e($base) ?>" class="nx-mkt-form">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>"><input type="hidden" name="action" value="save_invoice_policy">
            <label><input type="checkbox" name="invoice_enabled" value="1" <?= $invoiceConfig['enabled']?'checked':'' ?>>Solicitar datos del cliente y emitir factura PDF tras confirmar el pago</label>
            <label>Nombre legal del emisor<input name="invoice_issuer" maxlength="150" value="<?= $e($invoiceConfig['issuer']) ?>"></label>
            <label>Documento fiscal del emisor<input name="invoice_document" maxlength="80" value="<?= $e($invoiceConfig['document']) ?>"></label>
            <label>Dirección del emisor<input name="invoice_address" maxlength="255" value="<?= $e($invoiceConfig['address']) ?>"></label>
            <label>País fiscal (dos letras, por ejemplo UY)<input name="tax_country" maxlength="2" value="<?= $e($invoiceConfig['country']) ?>"></label>
            <label>IVA (%)<input name="tax_rate" type="number" min="0" max="100" step="0.01" value="<?= $e($invoiceConfig['rate']) ?>"></label>
            <label>Tratamiento de los precios<select name="tax_mode"><option value="included" <?= $invoiceConfig['mode']==='included'?'selected':'' ?>>Incluyen IVA</option><option value="added" <?= $invoiceConfig['mode']==='added'?'selected':'' ?>>Añadir IVA al precio</option></select></label>
            <p>Las tasas y exenciones deben corresponder a tu país. Este documento comercial no incorpora certificación fiscal electrónica. Las reservas anteriores conservan sus importes; no se inventan documentos de clientes que no los proporcionaron.</p>
            <label>Tu contraseña administrativa<input type="password" name="current_password" autocomplete="current-password" required></label><button class="nx-btn primary">Guardar facturación</button>
        </form>
    </section>
    <section class="nx-mkt-panel" id="mkt-pagos"><h2>Método de pago</h2>
        <form method="post" action="<?= $e($base) ?>" class="nx-mkt-form" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
            <label>Método<select name="payment_provider"><?php foreach (['disabled'=>'Solo reservas, sin pagos','stripe'=>'Stripe Checkout','bank_transfer'=>'Transferencia bancaria · confirmación manual'] as $key=>$label): ?><option value="<?= $key ?>" <?= $paymentConfig['provider']===$key?'selected':'' ?>><?= $e($label) ?></option><?php endforeach; ?></select></label>
            <label>Entorno<select name="payment_mode"><option value="test" <?= $paymentConfig['mode']==='test'?'selected':'' ?>>Pruebas</option><option value="live" <?= $paymentConfig['mode']==='live'?'selected':'' ?>>Real</option></select></label>
            <label>Autenticación bancaria 3D Secure<select name="stripe_3ds"><?php foreach (['automatic'=>'Automática según banco y proveedor','any'=>'Solicitar autenticación cuando esté disponible','challenge'=>'Preferir desafío bancario interactivo'] as $key=>$label): ?><option value="<?= $key ?>" <?= $paymentConfig['three_d_secure']===$key?'selected':'' ?>><?= $e($label) ?></option><?php endforeach; ?></select></label>
            <label><input type="checkbox" name="automatic_settlement" value="1" <?= $paymentConfig['automatic_settlement']?'checked':'' ?>> Liquidar automáticamente al confirmar el comprador la entrega, mediante Stripe Connect</label>
            <p>El banco decide si presenta un desafío. La autenticación se completa en el proveedor; no introduzcas aquí códigos bancarios. Este ajuste no desactiva la autenticación exigida por el banco.</p>
            <p>Moneda del catálogo actual: USD. Stripe muestra los medios de pago habilitados y compatibles con tu cuenta. No se convierten precios automáticamente.</p>
            <label>Clave privada de Stripe<input type="password" name="stripe_secret" maxlength="255" autocomplete="new-password" placeholder="<?= $paymentConfig['secret_saved']?'Guardada cifrada; deja vacío para conservar':'Configura una clave del entorno seleccionado' ?>"></label>
            <label>Firma del webhook de Stripe<input type="password" name="stripe_webhook" maxlength="255" autocomplete="new-password" placeholder="<?= $paymentConfig['webhook_saved']?'Guardada cifrada; deja vacío para conservar':'Configura el secreto de firma del endpoint' ?>"></label>
            <p>Endpoint: <code><?= $e(rtrim(\App\Core\Environment::get('APP_URL'),'/').\App\Core\MarketplacePayments::WEBHOOK) ?></code></p>
            <p>Eventos: checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.async_payment_failed, checkout.session.expired, charge.refunded y charge.dispute.created.</p>
            <label>Instrucciones para transferencia bancaria<textarea name="bank_instructions" maxlength="1500" rows="4"><?= $e($paymentConfig['bank_instructions']) ?></textarea></label>
            <label><input type="checkbox" name="live_acknowledged" value="1"> Mi cuenta está habilitada por el proveedor para operar este Marketplace y he comprobado el recorrido en pruebas.</label>
            <label>Tu contraseña administrativa<input type="password" name="current_password" autocomplete="current-password" required></label>
            <button class="nx-btn" name="action" value="save_payment_settings">Guardar método de pago</button>
        </form>
        <p class="nx-mkt-note">Stripe cobra en la cuenta del administrador. La opción automática transfiere el neto a la cuenta conectada del vendedor; el proveedor gestiona su ingreso posterior en el banco. Si está desactivada o el cobro fue por transferencia bancaria, la liquidación se registra manualmente. Los reembolsos y disputas detienen nuevas liquidaciones para revisión.</p>
    </section>
    <section class="nx-mkt-panel" id="mkt-cuentas"><h2>Cuentas de liquidación</h2>
        <form method="post" action="<?= $e($base) ?>" class="nx-mkt-form">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
            <label>Vendedor<select name="vendor_id" required><?php foreach ($vendors as $vendor): ?><option value="<?= (int)$vendor['id'] ?>"><?= $e($vendor['store_name']) ?></option><?php endforeach; ?></select></label>
            <label>Identificador de cuenta conectada de Stripe<input name="stripe_account" maxlength="110" required placeholder="Identificador de cuenta conectada"></label>
            <label>Tu contraseña administrativa<input type="password" name="current_password" autocomplete="current-password" required></label>
            <button class="nx-btn" name="action" value="save_payout_account" <?= !$vendors?'disabled':'' ?>>Verificar y vincular cuenta</button>
        </form>
        <p>Completa el alta y la verificación del vendedor con Stripe Connect. Aquí solo se guarda su identificador; no se solicitan claves ni datos bancarios del vendedor.</p>
        <?php foreach ($payoutAccounts as $account): ?><p>Vendedor #<?= (int)$account['vendor_id'] ?> · <?= $account['payout_method']==='stripe_test'?'Pruebas':'Real' ?> · <?= $e($account['account_details']) ?></p><?php endforeach; ?>
        <p>Cola de liquidaciones: <?= (int)$settlementJobs['queued'] ?> pendientes · <?= (int)$settlementJobs['retry'] ?> reintentos · <?= (int)$settlementJobs['failed'] ?> fallidas · <?= (int)$settlementJobs['uncertain'] ?> inciertas.</p>
        <p>Las transferencias utilizan el trabajador de tareas de módulos ya existente. Última ejecución registrada: <?= (int)\App\Core\Settings::get('module_worker_seen','0')>0?$e(date('Y-m-d H:i',(int)\App\Core\Settings::get('module_worker_seen'))):'pendiente de comprobar' ?>. Configura su ejecución periódica antes de activar pagos reales.</p>
    </section>
    <section class="nx-mkt-panel" id="mkt-comision"><h2>Comisión del Marketplace</h2>
        <p>Define el porcentaje del administrador para la liquidación al vendedor.</p>
        <form method="post" action="<?= $e($base) ?>" class="nx-mkt-form">
            <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
            <label>Comisión (%)<input type="number" name="commission_percent" min="0" max="100" step="0.01" required value="<?= $e($commissionRate) ?>"></label>
            <button class="nx-btn" name="action" value="save_commission_policy">Guardar comisión</button>
        </form>
        <p>Ejemplo sobre USD 100.00: comisión <?= $e(\App\Core\Money::display($commissionPreview['platform_commission_cents'])) ?> · vendedor <?= $e(\App\Core\Money::display($commissionPreview['vendor_earnings_cents'])) ?>.</p>
        <p class="nx-mkt-note">Cálculo previo a gastos del proveedor, impuestos, envío y devoluciones. No acredita cobros ni realiza transferencias. Las reservas y el historial anterior conservan sus importes.</p>
    </section>
    <section class="nx-mkt-panel"><h2>Categorías</h2>
        <form method="post" action="<?= $e($base) ?>" class="nx-mkt-form"><input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>"><label>Nueva categoría<input name="category_name" required maxlength="100"></label><button class="nx-btn" name="action" value="create_category">Crear categoría</button></form>
    </section>
    <section class="nx-mkt-panel"><h2>Atención al cliente</h2>
        <form method="post" action="<?= $e($base) ?>" class="nx-mkt-form"><input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>"><?php foreach ($links as $key=>[$label,$url]): ?><label><?= $e($label) ?><input name="<?= $e($key) ?>" maxlength="255" required value="<?= $e($url) ?>"></label><?php endforeach; ?><button class="nx-btn" name="action" value="save_footer_settings">Guardar enlaces</button></form>
    </section>
</div>
</div>
