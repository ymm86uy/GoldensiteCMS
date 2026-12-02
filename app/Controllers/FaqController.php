<?php

namespace App\Controllers;

use App\Core\FrontendEngine;

class FaqController
{
    public function index(): void
    {
        if (session_status() === PHP_SESSION_NONE) session_start();

        $siteSettings = FrontendEngine::getSettings();
        $activeTheme  = $siteSettings['active_theme'] ?? 'default';
        $siteTitle    = "Preguntas Frecuentes - " . ($siteSettings['site_title'] ?? 'GoldenSiteCMS');

        $faqs = [
            [
                'q' => '¿Cómo activo una licencia de módulo PRO en mi sitio?',
                'a' => 'Puedes ingresar la clave de activación provista en tu compra desde el Panel de Administración en la sección <strong>🔌 Plugins y Ext.</strong>.'
            ],
            [
                'q' => '¿Qué métodos de pago son aceptados en la tienda?',
                'a' => 'Consulta a la administración los métodos habilitados para tu compra. Una solicitud de compra no acredita pagos ni activa licencias por sí sola.'
            ],
            [
                'q' => '¿Cómo accedo a mis contenidos VIP y descargas?',
                'a' => 'Al completar tu suscripción o compra, puedes consultar tu historial y enlaces de descarga directamente desde la sección <strong>Mi Cuenta</strong>.'
            ],
            [
                'q' => '¿El sistema de seguridad WAF bloquea intentos maliciosos?',
                'a' => 'Goldensite analiza las solicitudes que llegan al CMS y aplica sus reglas y límites. La protección del servidor y del tráfico de gran volumen requiere medidas adicionales en el VPS o proveedor.'
            ]
        ];

        $published=\App\Core\CompositionStudio::publishedSection('faq');
        $e=\App\Core\ConsoleView::escape(...);
        ob_start();
        ?>
        <link rel="stylesheet" href="/assets/public-pages.css?v=<?= $e(\App\Core\ReleaseUpdate::version()) ?>">
        <section class="gs-public" aria-labelledby="faq-title">
            <p class="gs-eyebrow">CENTRO DE AYUDA</p><h1 id="faq-title">Preguntas frecuentes</h1>
            <?php if ($published!==''): ?><?= $published ?><?php else: ?>
            <p>Respuestas sobre licencias, pagos y gestión de cuentas.</p>
            <div class="gs-faq-list"><?php foreach ($faqs as $item): ?><details><summary><?= $e($item['q']) ?></summary><p><?= $item['a'] ?></p></details><?php endforeach ?></div>
            <?php endif ?>
        </section>
        <?php
        \App\Core\View::publicPage($siteTitle,(string)ob_get_clean());
    }
}