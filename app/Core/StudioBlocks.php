<?php
declare(strict_types=1);
namespace App\Core;

/** Structured additions to CompositionStudio; shares its document, validation and publication. */
final class StudioBlocks
{
    public const EFFECTS=['none'=>'Sin animación','fade'=>'Aparecer suavemente','rise'=>'Entrada desde abajo','slide'=>'Entrada lateral','zoom'=>'Acercamiento','scroll-reveal'=>'Revelar al desplazarse'];
    public const HOVERS=['none'=>'Sin efecto','lift'=>'Elevar','scale'=>'Ampliar suavemente','glow'=>'Resplandor','tilt'=>'Inclinación'];
    public const OPTIONS=[
        'columns'=>['1'=>'Una columna','2'=>'Dos columnas','3'=>'Tres columnas','4'=>'Cuatro columnas'],
        'layout'=>['cards'=>'Tarjetas','editorial'=>'Imagen y texto a los lados','poster'=>'Imagen protagonista con texto superpuesto'],
        'image_ratio'=>['landscape'=>'Horizontal 4:3','wide'=>'Panorámica 16:9','square'=>'Cuadrada 1:1','portrait'=>'Vertical 4:5'],
        'image_fit'=>['cover'=>'Rellenar y recortar','contain'=>'Mostrar completa'],
        'image_focus'=>['center'=>'Centro','top'=>'Parte superior','bottom'=>'Parte inferior'],
        'effect'=>self::EFFECTS,'tempo'=>['quick'=>'Ágil','normal'=>'Equilibrada','gentle'=>'Pausada'],'hover'=>self::HOVERS,
        'align'=>['left'=>'Izquierda','center'=>'Centrada'],'spacing'=>['compact'=>'Compacta','normal'=>'Equilibrada','wide'=>'Amplia'],
        'radius'=>['none'=>'Rectas','soft'=>'Suaves','round'=>'Redondeadas'],
    ];
    public const MAX_ROWS=12;
    public const MAX_BUTTONS=20;
    public const BUTTON_OPTIONS=['style'=>['solid'=>'Relleno','outline'=>'Contorno','text'=>'Solo texto'],'size'=>['normal'=>'Normal','compact'=>'Compacto','large'=>'Grande'],'corners'=>['pill'=>'Redondas','soft'=>'Suaves','square'=>'Rectas']];
    public static function defaults(): array { return ['title'=>'Nueva sección','columns'=>'2','layout'=>'cards','image_ratio'=>'landscape','image_fit'=>'cover','image_focus'=>'center','effect'=>'none','tempo'=>'normal','hover'=>'none','align'=>'left','spacing'=>'normal','radius'=>'soft','buttons'=>[],'cells'=>array_fill(0,4,['title'=>'','text'=>'','image'=>'','alt'=>'','cta'=>'','url'=>''])]; }
    public static function validate(mixed $rows,bool $complete=false): array
    {
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>self::MAX_ROWS)throw new \InvalidArgumentException('Puedes componer hasta 12 filas de bloques.');
        $out=[];
        foreach($rows as $row) {
            if(!is_array($row)||array_diff(array_keys($row),array_keys(self::defaults())))throw new \InvalidArgumentException('Revisa los controles de la fila.');
            $clean=self::defaults();
            foreach(self::OPTIONS as $key=>$options){$v=$row[$key]??$clean[$key];if(!is_string($v)||!array_key_exists($v,$options))throw new \InvalidArgumentException('Revisa la distribución o los efectos del bloque.');$clean[$key]=$v;}
            $clean['title']=self::text($row['title']??'',180);
            $clean['buttons']=self::validateButtons($row['buttons']??[],$complete);
            $cells=$row['cells']??[];
            if(!is_array($cells)||!array_is_list($cells)||count($cells)>4)throw new \InvalidArgumentException('Cada fila admite hasta cuatro columnas.');
            foreach($cells as $i=>$cell) {
                if(!is_array($cell)||array_diff(array_keys($cell),array_keys($clean['cells'][0])))throw new \InvalidArgumentException('Revisa el contenido de la columna.');
                foreach(['title'=>180,'text'=>1500,'image'=>255,'alt'=>200,'cta'=>80,'url'=>255] as $key=>$limit)$clean['cells'][$i][$key]=self::text($cell[$key]??'',$limit);
                $content=$clean['cells'][$i];
                if($content['image']!==''){CompositionStudio::imagePath($content['image']);if($content['alt']==='')throw new \InvalidArgumentException('Describe la imagen de cada columna.');}
                if($content['url']!==''&&!Navigation::safeUrl($content['url']))throw new \InvalidArgumentException('Usa una dirección interna o HTTPS en el botón.');
                if($complete && ($content['cta']==='')!==($content['url']===''))throw new \InvalidArgumentException('Completa el texto y el destino del botón, o deja ambos vacíos.');
            }
            $out[]=$clean;
        }
        return $out;
    }
    private static function text(mixed $value,int $limit): string
    {
        if(!is_string($value)||strlen($value)>$limit*4||!mb_check_encoding($value,'UTF-8')||mb_strlen($value)>$limit||preg_match('/[<>\x00-\x08\x0b\x0c\x0e-\x1f]/',$value))throw new \InvalidArgumentException('Usa texto sin código en los bloques y respeta el tamaño indicado.');
        return trim($value);
    }
    public static function validateButtons(mixed $items,bool $complete=false): array
    {
        if(!is_array($items)||!array_is_list($items)||count($items)>self::MAX_BUTTONS)throw new \InvalidArgumentException('Cada grupo admite hasta '.self::MAX_BUTTONS.' botones.');
        $out=[];
        foreach($items as $item){
            if(!is_array($item)||array_diff(array_keys($item),['text','url','style','size','corners']))throw new \InvalidArgumentException('Formato de botón inválido.');
            $button=['text'=>self::text($item['text']??'',80),'url'=>self::text($item['url']??'',255)];
            foreach(self::BUTTON_OPTIONS as $key=>$options){$value=$item[$key]??array_key_first($options);if(!is_string($value)||!array_key_exists($value,$options))throw new \InvalidArgumentException('Revisa el estilo del botón.');$button[$key]=$value;}
            if($button['url']!==''&&!Navigation::safeUrl($button['url']))throw new \InvalidArgumentException('Usa una dirección interna o HTTPS en los botones.');
            if($complete&&($button['text']===''||$button['url']===''))throw new \InvalidArgumentException('Completa el texto y destino de cada botón, o quítalo antes de publicar.');
            $out[]=$button;
        }
        return $out;
    }
    public static function renderButtons(array $items): string
    {
        $html='';$e=ConsoleView::escape(...);
        foreach($items as $button){if($button['text']===''||$button['url']==='')continue;$html.='<a class="gs-button gs-action" href="'.$e($button['url']).'" data-action-style="'.$e($button['style']).'" data-action-size="'.$e($button['size']).'" data-action-corners="'.$e($button['corners']).'">'.$e($button['text']).'</a>';}
        return $html===''?'':'<div class="gs-actions">'.$html.'</div>';
    }
    public static function render(array $rows): string
    {
        $e=ConsoleView::escape(...);ob_start();
        foreach($rows as $index=>$row): $row+=self::defaults(); ?>
        <section id="block-row-<?= $index+1 ?>" class="gs-section gs-wrap gs-block-row" data-block-effect="<?= $e($row['effect']) ?>" data-block-hover="<?= $e($row['hover']) ?>" data-block-align="<?= $e($row['align']) ?>" data-block-spacing="<?= $e($row['spacing']) ?>" data-block-radius="<?= $e($row['radius']) ?>" data-block-layout="<?= $e($row['layout']) ?>" data-block-image-ratio="<?= $e($row['image_ratio']) ?>" data-block-image-fit="<?= $e($row['image_fit']) ?>" data-block-image-focus="<?= $e($row['image_focus']) ?>" data-block-tempo="<?= $e($row['tempo']) ?>">
        <?php if($row['title']!==''): ?><h2><?= $e($row['title']) ?></h2><?php endif; ?>
        <div class="gs-block-columns" data-block-columns="<?= (int)$row['columns'] ?>" style="--block-columns:<?= (int)$row['columns'] ?>"><?php foreach(array_slice($row['cells'],0,(int)$row['columns']) as $cell): ?>
        <article class="gs-block-cell"><?php if($cell['image']!==''): ?><img src="<?= $e($cell['image']) ?>" alt="<?= $e($cell['alt']) ?>" loading="lazy" decoding="async" width="800" height="600"><?php endif; ?>
        <?php if($cell['title']!==''): ?><h3><?= $e($cell['title']) ?></h3><?php endif; ?>
        <?php if($cell['text']!==''): ?><p><?= nl2br($e($cell['text'])) ?></p><?php endif; ?>
        <?php if($cell['cta']!==''&&$cell['url']!==''): ?><a class="gs-button" href="<?= $e($cell['url']) ?>"><?= $e($cell['cta']) ?></a><?php endif; ?></article>
        <?php endforeach; ?></div><?= self::renderButtons($row['buttons']) ?></section>
        <?php endforeach;
        return (string)ob_get_clean();
    }
}
