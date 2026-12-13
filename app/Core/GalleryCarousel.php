<?php
namespace App\Core;

final class GalleryCarousel
{
    public const EFFECTS = ['zoom-fade','3d-rotate','slide-parallax','bounce-in','fade','none'];
    public const DEFAULTS = ['ratio'=>'portrait','fit'=>'cover','visible'=>'auto','tempo'=>'normal','autoplay'=>'0','interval'=>'6','loop'=>'0'];
    public const OPTIONS = ['ratio'=>['portrait'=>'Vertical','landscape'=>'Panorámica','square'=>'Cuadrada'],'fit'=>['cover'=>'Llenar y recortar','contain'=>'Mostrar imagen completa'],'visible'=>['auto'=>'Automático','1'=>'Una tarjeta','2'=>'Dos tarjetas','3'=>'Tres tarjetas'],'tempo'=>['quick'=>'Rápida','normal'=>'Normal','gentle'=>'Suave'],'autoplay'=>['0'=>'Manual','1'=>'Automática con pausa'],'loop'=>['0'=>'Detener al final','1'=>'Volver al comienzo']];

    public static function validateOptions(array $input): array
    {
        $out=[];
        foreach(self::OPTIONS as $key=>$allowed){$value=$input[$key]??self::DEFAULTS[$key];if(!is_string($value)||!array_key_exists($value,$allowed))throw new \InvalidArgumentException('Revisa la presentación y el movimiento del carrusel.');$out[$key]=$value;}
        $interval=$input['interval']??self::DEFAULTS['interval'];if(!is_string($interval)||filter_var($interval,FILTER_VALIDATE_INT,['options'=>['min_range'=>4,'max_range'=>20]])===false)throw new \InvalidArgumentException('El intervalo debe estar entre 4 y 20 segundos.');$out['interval']=$interval;
        return $out;
    }

    public static function options(int $id,bool $lock=false): array
    {
        if($lock){$q=Database::getInstance()->getConnection()->prepare('SELECT setting_value FROM settings WHERE setting_key=? FOR UPDATE');$q->execute(['gallery_options_'.$id]);$json=$q->fetchColumn()?:'{}';}
        else $json=Settings::get('gallery_options_'.$id,'{}');
        $data=json_decode($json,true);
        try{return self::validateOptions(is_array($data)?$data:[]);}catch(\InvalidArgumentException){return self::DEFAULTS;}
    }

    public static function cards(mixed $images): array
    {
        if(!is_array($images))return [];$cards=[];
        foreach(array_slice($images,0,40) as $image){$values=is_string($image)?[$image]:$image;if(is_array($values)&&($card=self::card(array_values($values)))!==null)$cards[]=$card;}
        return $cards;
    }

    public static function assets(): string
    {
        if(self::$assetsRendered)return '';self::$assetsRendered=true;
        return '<link rel="stylesheet" href="/assets/goldensite-carousel.css?v=2"><script src="/assets/goldensite-carousel.js?v=2" defer></script>';
    }

    public static function card(array $values): ?array
    {
        [$image, $title, $link] = array_pad($values,3,'');
        if (!is_string($image) || !self::url($image)
            || !is_string($title) || !is_string($link) || ($link !== '' && !self::url($link))) return null;
        return [$image, mb_substr($title,0,120), $link];
    }

    public static function render(array $gallery, mixed $images): string
    {
        $cards = self::cards($images);
        if ($cards === []) return '';
        $title = $gallery['title'];
        $effect = in_array($gallery['animation_fx'],self::EFFECTS,true) ? $gallery['animation_fx'] : 'zoom-fade';
        $options=self::options((int)($gallery['id']??0));
        $assets = self::assets();
        $escape = ConsoleView::escape(...);
        ob_start();
        require dirname(__DIR__,2).'/views/frontend/gallery_carousel.php';
        return (string)ob_get_clean();
    }

    private static bool $assetsRendered = false;

    private static function url(string $url): bool
    {
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20<>"\'\\\\]/',$url)) return false;
        if (str_starts_with($url,'/')) return !str_starts_with($url,'//');
        $parts=parse_url($url);
        return str_starts_with($url,'https://') && filter_var($url,FILTER_VALIDATE_URL) !== false && !isset($parts['user']) && !isset($parts['pass']);
    }
}
