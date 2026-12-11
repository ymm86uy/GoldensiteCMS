<?php
declare(strict_types=1);
namespace Modules\GoldensiteStickers;

use App\Core\{Auth,ConsoleView,Csrf,Database};

final class Widget
{
    private static bool $assetsRendered=false; public static function assets(): string{if(self::$assetsRendered)return '';self::$assetsRendered=true;return '<link rel="stylesheet" href="/assets/stickers/reactions.css"><script src="/assets/stickers/reactions.js" defer></script>';}
    public static function publication(string $kind,int $id): string
    {
        if(!Catalog::enabled())return '';return '<div data-sticker-reactions data-kind="'.ConsoleView::escape($kind).'" data-subject="'.$id.'" data-token="'.Csrf::generate().'" data-can-react="'.(Auth::check()?'1':'0').'"></div>'.self::assets();
    }
    public static function forum(array $replies,string $action,string $csrf,int $user,bool $canReact): array
    {
        if(!Catalog::enabled())return [];$ids=array_map('intval',array_column($replies,'id'));if(!$ids)return [];
        $marks=implode(',',array_fill(0,count($ids),'?'));$counts=Database::getInstance()->fetchAll('SELECT r.reply_id,s.id,s.label,s.image_url,COUNT(*) total FROM goldensite_forum_reactions r JOIN goldensite_stickers s ON r.reaction=CONCAT(\'s:\',s.id) WHERE r.reply_id IN ('.$marks.') GROUP BY r.reply_id,s.id,s.label,s.image_url',$ids);
        $byReply=[];foreach($counts as $row)$byReply[(int)$row['reply_id']][]=$row;$items=Catalog::items();$e=ConsoleView::escape(...);$result=[];
        foreach($replies as $reply){$id=(int)$reply['id'];ob_start();?><div class="gs-sticker-widget" style="--sticker-size:<?= Catalog::size() ?>px"><div class="gs-sticker-counts"><?php foreach($byReply[$id]??[] as $item): ?><span><img src="<?= $e($item['image_url']) ?>" alt="<?= $e($item['label']) ?>" width="40" height="40" loading="lazy"> <?= (int)$item['total'] ?></span><?php endforeach ?></div><?php if($canReact&&$user&&(int)$reply['author_id']!==$user): ?><details><summary>Reaccionar con un sticker</summary><form method="post" action="<?= $e($action) ?>" class="gs-sticker-picker"><?= $csrf ?><input type="hidden" name="reply" value="<?= $id ?>"><?php foreach($items as $item): ?><button aria-label="<?= $e($item['label']) ?>" name="reaction" value="s:<?= (int)$item['id'] ?>" title="<?= $e($item['label']) ?>"><img src="<?= $e($item['image_url']) ?>" alt="<?= $e($item['label']) ?>" width="56" height="56" loading="lazy"><span><?= $e($item['label']) ?></span></button><?php endforeach ?></form></details><?php endif ?></div><?php $result[$id]=(string)ob_get_clean();}
        return $result;
    }
}
