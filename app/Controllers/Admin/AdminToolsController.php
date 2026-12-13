<?php

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;

class AdminToolsController
{
    public function index(): void
    {
        Auth::requireAdmin();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') \App\Core\RequestGuard::csrf();
        if (session_status() === PHP_SESSION_NONE) session_start();

        $db = Database::getInstance();
        $conn = $db->getConnection();
        $msg = $_SESSION['admin_tools_msg'] ?? null;
        unset($_SESSION['admin_tools_msg']);

        // ACCIONES REALES DE MANTENIMIENTO MEDIANTE POST
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
            if (Csrf::validate($_POST['csrf_token'] ?? '')) {
                $act = $_POST['action'];

                if ($act === 'flush_cache') {
                    $purged = \App\Core\CacheStore::clear();
                    $_SESSION['admin_tools_msg'] = ['type' => 'success', 'text' => "💧 Caché del sistema purgada exitosamente. ({$purged} archivos eliminados)."];
                } 
                elseif ($act === 'rebuild_routes') {
                    // Limpieza de rutas dinámicas de menú y borrado de caché HTML
                    if (is_dir(__DIR__ . '/../../../public/cache/')) {
                        foreach (glob(__DIR__ . '/../../../public/cache/*.html') as $f) { @unlink($f); }
                    }
                    $_SESSION['admin_tools_msg'] = ['type' => 'success', 'text' => 'Caché HTML eliminada. Las rutas se leen desde su configuración en cada solicitud.'];
                }
                elseif ($act === 'clean_sessions') {
                    try {
                        $stmt = $conn->exec("DELETE FROM active_sessions WHERE last_activity < NOW() - INTERVAL 30 MINUTE");
                        $_SESSION['admin_tools_msg'] = ['type' => 'success', 'text' => '🧹 Sesiones inactivas expiradas depuradas correctamente.'];
                    } catch (\Throwable $e) {
                        $_SESSION['admin_tools_msg'] = ['type' => 'danger', 'text' => 'Error al depurar sesiones.'];
                    }
                }
            } else {
                $_SESSION['admin_tools_msg'] = ['type' => 'danger', 'text' => 'Token CSRF inválido.'];
            }
            header('Location: /admin/admin-tools');
            exit;
        }

        $title = "Goldensite Admin Tools";

        // Use the same evidence-based checks shown by Site Doctor.
        $totalDisk = @disk_total_space(__DIR__);
        $freeDisk = @disk_free_space(__DIR__);
        $diskKnown = is_numeric($totalDisk) && $totalDisk>0 && is_numeric($freeDisk) && $freeDisk>=0 && $freeDisk<=$totalDisk;
        $usedDisk = $diskKnown ? $totalDisk-$freeDisk : null;
        $diskUsagePercent = $diskKnown ? round($usedDisk/$totalDisk*100,1) : null;
        $diskSummary = $diskKnown ? round($usedDisk/1073741824,2).' GB / '.round($totalDisk/1073741824,2).' GB' : 'No se pudo consultar el almacenamiento.';
        $memoryUsage = round(memory_get_usage(true)/1048576,2);
        $memoryPeak = round(memory_get_peak_usage(true)/1048576,2);
        $services = \App\Core\HostingDiagnostics::report(dirname(__DIR__,3),$_SERVER)['checks'];
        $verifiedServices = count(array_filter($services,static fn(array $row): bool=>$row['state']==='checked'));
        $verifiedPercent = $services ? round($verifiedServices/count($services)*100) : 0;
        $csrfToken = Csrf::generate();

        ob_start();
        ?>
        <div style="padding: 1rem 0; color: #fff;">
            <div style="margin-bottom: 2rem;">
                <h1 style="font-size: 1.75rem; font-weight: bold; color: #fff; display: flex; align-items: center; gap: 0.75rem;">
                    Goldensite Admin Tools <span style="background: #38bdf8; color: #0f172a; font-size: 0.65rem; padding: 0.2rem 0.5rem; border-radius: 4px; font-weight: bold;">TOOLKIT OPERATIVO</span>
                </h1>
                <p style="color: #94a3b8; font-size: 0.95rem;">Consola centralizada de mantenimiento real, mediciones locales y diagnóstico verificable del alojamiento.</p>
            </div>

            <?php if ($msg): ?>
                <div style="padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; background: <?= $msg['type'] === 'success' ? 'rgba(34, 197, 94, 0.15)' : 'rgba(239, 68, 68, 0.15)' ?>; border: 1px solid <?= $msg['type'] === 'success' ? '#22c55e' : '#ef4444' ?>; color: <?= $msg['type'] === 'success' ? '#4ade80' : '#fca5a5' ?>; font-weight: bold; font-size: 0.9rem;">
                    <?= htmlspecialchars($msg['text']) ?>
                </div>
            <?php endif; ?>

            <!-- Métricas -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1.25rem; margin-bottom: 2rem;">
                <div style="background: #1e293b; border: 1px solid #334155; border-radius: 10px; padding: 1.2rem;">
                    <span style="color: #94a3b8; font-size: 0.75rem; text-transform: uppercase; font-weight: bold;">Espacio en Disco Usado</span>
                    <div style="font-size: 1.6rem; font-weight: bold; color: #38bdf8; margin: 0.4rem 0;"><?= $diskUsagePercent===null?'No disponible':$diskUsagePercent.'%' ?></div>
                    <div style="background: #0f172a; border-radius: 4px; height: 6px; overflow: hidden;">
                        <div style="background: #38bdf8; width: <?= $diskUsagePercent??0 ?>%; height: 100%;"></div>
                    </div>
                    <span style="color: #64748b; font-size: 0.7rem; display: block; margin-top: 0.4rem;"><?= htmlspecialchars($diskSummary,ENT_QUOTES,'UTF-8') ?></span>
                </div>

                <div style="background: #1e293b; border: 1px solid #334155; border-radius: 10px; padding: 1.2rem;">
                    <span style="color: #94a3b8; font-size: 0.75rem; text-transform: uppercase; font-weight: bold;">Memoria RAM PHP</span>
                    <div style="font-size: 1.6rem; font-weight: bold; color: #22c55e; margin: 0.4rem 0;"><?= $memoryUsage ?> MB</div>
                    <span style="color: #64748b; font-size: 0.7rem; display: block; margin-top: 0.4rem;">Pico máximo: <?= $memoryPeak ?> MB</span>
                </div>

                <div style="background: #1e293b; border: 1px solid #334155; border-radius: 10px; padding: 1.2rem;">
                    <span style="color: #94a3b8; font-size: 0.75rem; text-transform: uppercase; font-weight: bold;">Diagnóstico local</span>
                    <div style="font-size: 1.6rem; font-weight: bold; color: #22c55e; margin: 0.4rem 0;"><?= $verifiedServices ?> / <?= count($services) ?></div>
                    <div style="background: #0f172a; border-radius: 4px; height: 6px; overflow: hidden;">
                        <div style="background: #22c55e; width: <?= $verifiedPercent ?>%; height: 100%;"></div>
                    </div>
                    <span style="color: #64748b; font-size: 0.7rem; display: block; margin-top: 0.4rem;">Comprobaciones confirmadas; revisa también los avisos.</span>
                </div>

                <div style="background: #1e293b; border: 1px solid #334155; border-radius: 10px; padding: 1.2rem;">
                    <span style="color: #94a3b8; font-size: 0.75rem; text-transform: uppercase; font-weight: bold;">Latencia de Red</span>
                    <div style="font-size: 1.6rem; font-weight: bold; color: #a855f7; margin: 0.4rem 0;">Sin medir</div>
                    <span style="color: #64748b; font-size: 0.7rem; display: block; margin-top: 0.4rem;">No se ejecutó una medición de red.</span>
                </div>
            </div>

            <!-- Panel de Botones Ejecutables -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 1.5rem;">
                <div style="background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 1.5rem;">
                    <h3 style="color: #fff; font-size: 1.1rem; font-weight: bold; margin-bottom: 1rem;">🛠️ Mantenimiento de Sistema</h3>
                    
                    <div style="display: flex; flex-direction: column; gap: 0.75rem;">
                        <form action="/admin/admin-tools" method="POST"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Csrf::generate(), ENT_QUOTES, 'UTF-8') ?>">
                            
                            <input type="hidden" name="action" value="flush_cache">
                            <button type="submit" style="width:100%; background: #0284c7; color: #fff; border: none; padding: 0.75rem; border-radius: 6px; font-weight: bold; cursor: pointer; text-align: left;">
                                💧 Vaciar Caché de Sistema (HTML + Storage)
                            </button>
                        </form>

                        <form action="/admin/admin-tools" method="POST"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Csrf::generate(), ENT_QUOTES, 'UTF-8') ?>">
                            
                            <input type="hidden" name="action" value="rebuild_routes">
                            <button type="submit" style="width:100%; background: #0284c7; color: #fff; border: none; padding: 0.75rem; border-radius: 6px; font-weight: bold; cursor: pointer; text-align: left;">
                                ⚡ Renovar caché HTML de navegación
                            </button>
                        </form>

                        <form action="/admin/admin-tools" method="POST"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Csrf::generate(), ENT_QUOTES, 'UTF-8') ?>">
                            
                            <input type="hidden" name="action" value="clean_sessions">
                            <button type="submit" style="width:100%; background: #d97706; color: #fff; border: none; padding: 0.75rem; border-radius: 6px; font-weight: bold; cursor: pointer; text-align: left;">
                                🧹 Depurar Sesiones Expiradas
                            </button>
                        </form>
                    </div>
                </div>

                <div style="background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 1.5rem;">
                    <h3 style="color: #fff; font-size: 1.1rem; font-weight: bold; margin-bottom: 1rem;">📊 Diagnóstico del Servidor</h3>
                    <div style="display: flex; flex-direction: column; gap: 0.6rem; font-size: 0.85rem; color: #cbd5e1;">
                        <div style="display: flex; justify-content: space-between; border-bottom: 1px solid #334155; padding-bottom: 0.4rem;">
                            <span>Versión de PHP:</span>
                            <strong style="color: #38bdf8;"><?= PHP_VERSION ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; border-bottom: 1px solid #334155; padding-bottom: 0.4rem;">
                            <span>Servidor Web:</span>
                            <strong style="color: #38bdf8;"><?= htmlspecialchars($_SERVER['SERVER_SOFTWARE'] ?? 'Development Server') ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; border-bottom: 1px solid #334155; padding-bottom: 0.4rem;">
                            <span>Límite de Memoria:</span>
                            <strong style="color: #38bdf8;"><?= ini_get('memory_limit') ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; padding-bottom: 0.4rem;">
                            <span>Max Upload Size:</span>
                            <strong style="color: #38bdf8;"><?= ini_get('upload_max_filesize') ?></strong>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Servicios -->
            <div style="background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 1.5rem; margin-top: 1.5rem;">
                <h3 style="color: #fff; font-size: 1.1rem; font-weight: bold; margin-bottom: 1rem;">Diagnóstico del alojamiento</h3>
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: left;">
                        <thead>
                            <tr style="border-bottom: 1px solid #334155; color: #94a3b8; font-size: 0.8rem;">
                                <th style="padding: 0.6rem;">SERVICIO</th>
                                <th style="padding: 0.6rem;">ESTADO</th>
                                <th style="padding: 0.6rem;">OBSERVACIÓN</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($services as $srv): $serviceColor=$srv['state']==='checked'?'#22c55e':($srv['state']==='warning'?'#f59e0b':'#94a3b8'); ?>
                                <tr style="border-bottom: 1px solid #334155; color: #cbd5e1; font-size: 0.85rem;">
                                    <td style="padding: 0.6rem; font-weight: bold; color: #fff;"><?= htmlspecialchars($srv['name']) ?></td>
                                    <td style="padding: 0.6rem;">
                                        <span style="background: <?= $serviceColor ?>20; color: <?= $serviceColor ?>; border: 1px solid <?= $serviceColor ?>; padding: 0.15rem 0.5rem; border-radius: 4px; font-size: 0.7rem; font-weight: bold;">
                                            ● <?= htmlspecialchars(['checked'=>'Comprobado','warning'=>'Revisar','unknown'=>'Sin verificar'][$srv['state']]??'Sin verificar') ?>
                                        </span>
                                    </td>
                                    <td style="padding: 0.6rem; font-family: monospace; color: #38bdf8;"><?= htmlspecialchars($srv['detail']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php
        $content = ob_get_clean();
        require_once __DIR__ . '/../../../views/layouts/admin.php';
    }
}
