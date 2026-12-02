<?php

namespace App\Core;

class View {
    /**
     * Renderiza una plantilla de vista inyectándola dentro de un layout base.
     *
     * @param string $view Ruta relativa de la vista dentro de /views/ (ej. 'admin/dashboard')
     * @param array $data Datos pasados a la vista
     * @param string|null $layout Nombre del layout dentro de /views/layouts/ o null para renderizado sin plantilla
     */
    public static function render(string $view, array $data = [], ?string $layout = 'main'): void {
        if (!preg_match('~^[A-Za-z0-9_-]+(?:[/.][A-Za-z0-9_-]+)*$~D', $view) || ($layout !== null && !preg_match('/^[A-Za-z0-9_-]+$/D', $layout))) {
            throw new \InvalidArgumentException('Plantilla inválida.');
        }
        if ($view==='errors/404') { ErrorPage::notFound(); return; }
        // Extrae el arreglo $data en variables individuales
        extract($data, EXTR_SKIP);

        $viewFile = __DIR__ . "/../../views/" . str_replace('.', '/', $view) . ".php";
        $layoutFile = $layout ? __DIR__ . "/../../views/layouts/{$layout}.php" : null;

        if (!file_exists($viewFile)) {
            http_response_code(500);
            throw new \RuntimeException('No se encontró la plantilla solicitada.');
        }

        // Captura el contenido HTML renderizado de la vista
        ob_start();
        require $viewFile;
        $content = ob_get_clean();

        if ($layout === 'main' && str_starts_with($view, 'blog/')) {
            self::publicPage((string)($data['title'] ?? 'Blog'), $content);
            return;
        }

        // Si existe un layout, renderiza envolviendo el $content
        if ($layoutFile && file_exists($layoutFile)) {
            require $layoutFile;
        } else {
            echo $content;
        }
    }

    /**
     * Helper de sanitización rápida para prevenir ataques XSS al imprimir variables.
     */
    public static function e(mixed $value): string {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }

    /** Reuse the published frame, or the active traditional theme. Never render drafts. */
    public static function publicPage(string $siteTitle, string $content): void
    {
        $document = CompositionStudio::publicDocument($siteTitle, $content);
        if ($document !== null) {
            CompositionStudio::restrictedHeaders();
            echo FrontendRuntime::decorate($document);
            return;
        }
        $siteSettings = FrontendEngine::getSettings();
        $activeTheme = ThemeService::active();
        $layout = dirname(__DIR__, 2).'/views/themes/'.$activeTheme.'/layout.php';
        require is_file($layout) ? $layout : dirname(__DIR__, 2).'/views/layouts/main.php';
    }
}
