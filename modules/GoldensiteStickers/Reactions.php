<?php
declare(strict_types=1);
namespace Modules\GoldensiteStickers;

use App\Core\{Auth,Database,FrontendEngine};

final class Reactions
{
    public static function target(string $kind,int $id,bool $lock=false): array
    {
        if($id<1)throw new \InvalidArgumentException('Publicación inválida.');$db=Database::getInstance();
        if($kind==='social'){
            if(!FrontendEngine::isModuleActive('social-network')||!Auth::check())throw new \InvalidArgumentException('Inicia sesión para acceder a Social.');
            $row=$db->fetch('SELECT id FROM goldensite_social_echoes WHERE id=? AND hidden_at IS NULL'.($lock?' FOR UPDATE':''),[$id]);
        }elseif(in_array($kind,['post','legacy-post'],true)){
            if(!FrontendEngine::isModuleActive('blog'))throw new \InvalidArgumentException('Blog no disponible.');
            $table=$kind==='post'?'goldensite_posts':'posts';
            $extra=$kind==='legacy-post'?" AND NOT EXISTS (SELECT 1 FROM goldensite_posts c WHERE c.slug=posts.slug)":'';
            $row=$db->fetch("SELECT id FROM $table WHERE id=? AND status='published'$extra".($lock?' FOR UPDATE':''),[$id]);
        }else throw new \InvalidArgumentException('Tipo de publicación inválido.');
        if(!$row)throw new \InvalidArgumentException('Publicación no disponible.');return $row;
    }
    public static function set(string $kind,int $id,int $actor,int $sticker): void
    {
        if(!Catalog::enabled()||$actor<1||Auth::id()!==$actor)throw new \InvalidArgumentException('Inicia sesión para reaccionar.');
        $db=Database::getInstance();$pdo=$db->getConnection();$pdo->beginTransaction();
        try{self::target($kind,$id,true);if($sticker!==0&&!Catalog::find($sticker,true,true))throw new \InvalidArgumentException('Este sticker está retirado o no existe.');
            if($sticker===0)$db->execute('DELETE FROM goldensite_sticker_reactions WHERE subject_kind=? AND subject_id=? AND user_id=?',[$kind,$id,$actor]);
            else $db->execute('INSERT INTO goldensite_sticker_reactions (subject_kind,subject_id,user_id,sticker_id) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE sticker_id=VALUES(sticker_id)',[$kind,$id,$actor,$sticker]);$pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    }
    public static function summary(string $kind,int $id,int $actor): array
    {
        self::target($kind,$id);$db=Database::getInstance();
        $counts=$db->fetchAll('SELECT s.id,s.label,s.image_url,COUNT(*) total FROM goldensite_sticker_reactions r JOIN goldensite_stickers s ON s.id=r.sticker_id WHERE r.subject_kind=? AND r.subject_id=? GROUP BY s.id,s.label,s.image_url ORDER BY total DESC,s.id',[$kind,$id]);
        $own=$actor?$db->fetch('SELECT sticker_id FROM goldensite_sticker_reactions WHERE subject_kind=? AND subject_id=? AND user_id=?',[$kind,$id,$actor]):null;
        return ['counts'=>$counts,'mine'=>(int)($own['sticker_id']??0)];
    }
}
