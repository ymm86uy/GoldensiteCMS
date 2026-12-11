<?php
use App\Core\{AdminPath,Settings};
use Modules\GoldensiteStickers\Catalog;
$action=AdminPath::url('/admin/stickers');
$token='<input type="hidden" name="csrf_token" value="'.$e($csrfToken).'">';
?>
<link rel="stylesheet" href="/assets/stickers/reactions.css">
<section class="gs-stickers-admin">
<h1>Goldensite Stickers</h1>
<p><a href="#gs-sticker-packs">Ver mis paquetes y stickers</a></p>
<p>Personajes con personalidad para las publicaciones de tu comunidad. Gestiona paquetes, presentación e imágenes desde aquí.</p>
<?php if($notice): ?><p role="status"><?= $e($notice) ?></p><?php endif ?>
<p><?= Catalog::enabled()?'Reacciones activas en el sitio.':'Reacciones desactivadas.' ?> <a href="<?= $e(AdminPath::url('/admin/plugins')) ?>">Módulos y extensiones</a></p>
<div class="gs-stickers-panels">
<form method="post" action="<?= $e($action) ?>"><?= $token ?><input type="hidden" name="action" value="bundled"><h2>Emociones 3D</h2><p>Paquete original de 25 personajes con fondo transparente, optimizados para la web.</p><button>Instalar paquete incluido</button></form>
<form method="post" action="<?= $e($action) ?>"><?= $token ?><input type="hidden" name="action" value="settings"><h2>Presentación y optimización</h2>
<label>Tamaño en las publicaciones <select name="size"><?php foreach([40,56,72,88] as $n): ?><option value="<?= $n ?>" <?= Catalog::size()===$n?'selected':'' ?>><?= $n ?> px</option><?php endforeach ?></select></label>
<label>Resolución máxima <select name="side"><?php foreach([256,512] as $n): ?><option value="<?= $n ?>" <?= (int)Settings::get('stickers_max_side','512')===$n?'selected':'' ?>><?= $n ?> px</option><?php endforeach ?></select></label>
<label>Calidad WebP <input name="quality" type="number" min="60" max="92" value="<?= (int)Settings::get('stickers_quality','84') ?>" required></label><button>Guardar presentación</button></form>

<form method="post" enctype="multipart/form-data" action="<?= $e($action) ?>"><?= $token ?><input type="hidden" name="action" value="import"><h2>Importar paquete</h2><p>Solo paquetes oficiales con firma pack.nfx válida de GoldenSiteCMS. Máximo 100 imágenes y 20 MB. No se admite código ejecutable ni stickers externos.</p><input type="file" name="pack" accept=".zip" required><button>Importar y optimizar</button></form>
</div>
<h2 id="gs-sticker-packs">Mis paquetes</h2><p>Retirar un paquete o un sticker lo oculta del selector. Las reacciones anteriores se conservan.</p>
<?php foreach($packs as $pack): ?>
<section class="gs-stickers-pack"><form method="post" action="<?= $e($action) ?>"><?= $token ?><input type="hidden" name="action" value="pack"><input type="hidden" name="id" value="<?= (int)$pack['id'] ?>"><label>Nombre del paquete <input name="name" value="<?= $e($pack['name']) ?>" maxlength="100" required></label><label><input type="checkbox" name="active" <?= $pack['active']?'checked':'' ?>> Disponible para nuevas reacciones</label><button>Guardar paquete</button></form>
<p><?= (int)$pack['stickers'] ?> stickers · <a href="<?= $e(AdminPath::url('/admin/stickers/export/'.(int)$pack['id'])) ?>">Descargar paquete oficial original</a></p>
<form method="post" action="<?= $e($action) ?>"><?= $token ?><input type="hidden" name="action" value="optimize"><input type="hidden" name="id" value="<?= (int)$pack['id'] ?>"><button>Optimizar imágenes del paquete</button></form>
<div class="gs-stickers-grid"><?php foreach($items as $item): if((int)$item['pack_id']!==(int)$pack['id'])continue; ?>
<form method="post" action="<?= $e($action) ?>"><?= $token ?><input type="hidden" name="action" value="item"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><img src="<?= $e($item['image_url']) ?>" alt="<?= $e($item['label']) ?>" width="112" height="112" loading="lazy"><label>Descripción <input name="label" value="<?= $e($item['label']) ?>" maxlength="100" required></label><label>Orden <input type="number" name="sort_order" min="0" max="1000" value="<?= (int)$item['sort_order'] ?>"></label><label><input type="checkbox" name="active" <?= $item['active']?'checked':'' ?>> Disponible</label><button>Guardar sticker</button></form>
<?php endforeach ?></div></section><?php endforeach ?>
</section>
