<?php
namespace App\Controllers\Admin;
use App\Core\{Auth,Csrf,RequestGuard,ThemeCatalog,ThemeService};
final class ThemeController
{
    public function index(): void
    {
        Auth::requireAdmin();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            RequestGuard::post();
            try { $id = $_POST['theme_folder'] ?? ''; $mode=$_POST['layout_mode']??'theme'; if (!is_string($id)||!is_string($mode)) throw new \InvalidArgumentException('Selecciona un estilo válido.'); ThemeService::activate($id,$mode); \App\Core\ConsoleView::audit('theme_activated',$id.' / '.$mode); $_SESSION['theme_status'] = ['type'=>'success','msg'=>$mode==='composition'?'Tema aplicado a la portada animada y sus páginas. Se conserva el contenido, el orden y los efectos. Los borradores pendientes no se sustituyen.':'Estilo activado con su portada tradicional. La composición personalizada permanece guardada en el Estudio.']; }
            catch (\InvalidArgumentException $e) { http_response_code(422); $status = ['type'=>'danger','msg'=>$e->getMessage()]; }
            if (!isset($status)) { header('Location: /admin/themes'); return; }
        }
        $themes = ThemeCatalog::all(); $activeTheme = ThemeService::active(); $status ??= $_SESSION['theme_status'] ?? null; unset($_SESSION['theme_status']);
        $publishedComposition=\App\Core\CompositionStudio::publishedSpec();
        $canKeepComposition=in_array($publishedComposition['schema']??'',['goldensite-owner-frontpage-1',\App\Core\CompositionStudio::SCHEMA],true)&&\App\Core\IdentityAccess::superuser();
        $title = 'Identidad visual · Goldensite'; $csrfToken = Csrf::generate();
        ob_start(); require dirname(__DIR__,3).'/views/admin/themes.php'; $content = ob_get_clean(); require dirname(__DIR__,3).'/views/layouts/admin.php';
    }
}
