<?php

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;

class DatabaseCleanerController
{
    public function index(): void
    {
        Auth::requireAdmin();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') \App\Core\RequestGuard::csrf();
        if (session_status() === PHP_SESSION_NONE) session_start();

        $db = Database::getInstance()->getConnection();
        $msg = $_SESSION['db_cleaner_msg'] ?? null;
        unset($_SESSION['db_cleaner_msg']);

        // Diagnóstico preliminar de espacio
        $tablesStats = [];
        $totalOverhead = 0;
        try {
            $stmt = $db->query("SHOW TABLE STATUS");
            if ($stmt) {
                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    $overhead = (int)($row['Data_free'] ?? 0);
                    $totalOverhead += $overhead;
                    $tablesStats[] = [
                        'name' => $row['Name'],
                        'rows' => $row['Rows'],
                        'size' => round(($row['Data_length'] + $row['Index_length']) / 1024, 2),
                        'overhead' => round($overhead / 1024, 2)
                    ];
                }
                $stmt->closeCursor();
            }
        } catch (\Throwable $e) {}

        $title = "Goldensite Database Cleaner PRO";
        $csrfToken = Csrf::generate();

        ob_start();
        ?>
        <div class="container-fluid" style="padding: 1rem 0;">
            <div style="margin-bottom: 2rem;">
                <h1 style="font-size: 1.75rem; font-weight: bold; color: #fff; display: flex; align-items: center; gap: 0.75rem;">
                    🧹 Goldensite Database Cleaner
                    <span style="background: #a855f7; color: #fff; font-size: 0.75rem; padding: 0.2rem 0.6rem; border-radius: 4px; font-weight: bold;">PRO MODULE</span>
                </h1>
                <p style="color: #94a3b8; font-size: 0.95rem; margin-top: 0.25rem;">Diagnóstico de tablas y mantenimiento con respaldo SQL privado obligatorio antes de limpiar.</p>
            </div>

            <?php if ($msg): ?>
                <div style="background: rgba(34, 197, 94, 0.15); border: 1px solid #22c55e; color: #4ade80; padding: 1rem 1.25rem; border-radius: 8px; margin-bottom: 1.5rem; font-weight: 500;">
                    <?= htmlspecialchars($msg) ?>
                </div>
            <?php endif; ?>

            <p style="color: #cbd5e1;">La limpieza conserva páginas, compras y cuentas. Solo elimina sesiones inactivas de más de un día y optimiza las tablas. Si el respaldo falla, no comienza la limpieza. Los respaldos quedan disponibles en Actualizaciones y respaldos.</p>

            <div style="background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 1.5rem;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; flex-wrap: wrap; gap: 1rem;">
                    <h3 style="color: #fff; font-size: 1.1rem; font-weight: bold;">📊 Estado de Tablas MySQL</h3>
                    
                    <div style="display: flex; gap: 0.75rem;">
                        <!-- Botón de Salvaguarda / Backup -->
                        <a href="/admin/db-cleaner/backup" style="background: #a855f7; color: #fff; text-decoration: none; padding: 0.6rem 1.25rem; border-radius: 6px; font-weight: bold; font-size: 0.9rem; display: inline-flex; align-items: center; gap: 0.5rem;">
                            📥 Descargar Backup SQL
                        </a>

                        <!-- Botón de Limpieza -->
                        <form action="/admin/db-cleaner/clean" method="POST" style="margin: 0;"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(\App\Core\Csrf::generate(), ENT_QUOTES, 'UTF-8') ?>">
                            
                            <button type="submit" style="background: #22c55e; color: #0f172a; border: none; padding: 0.6rem 1.25rem; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 0.9rem;">
                                🚀 Ejecutar Limpieza y Optimización
                            </button>
                        </form>
                    </div>
                </div>

                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem;">
                        <thead>
                            <tr style="border-bottom: 1px solid #334155; color: #94a3b8;">
                                <th style="padding: 0.75rem;">Tabla</th>
                                <th style="padding: 0.75rem;">Filas</th>
                                <th style="padding: 0.75rem;">Tamaño (KB)</th>
                                <th style="padding: 0.75rem;">Espacio Desperdiciado (KB)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tablesStats as $t): ?>
                                <tr style="border-bottom: 1px solid #1e293b;">
                                    <td style="padding: 0.75rem; color: #fff; font-weight: 500;"><?= htmlspecialchars($t['name']) ?></td>
                                    <td style="padding: 0.75rem; color: #cbd5e1;"><?= number_format($t['rows']) ?></td>
                                    <td style="padding: 0.75rem; color: #cbd5e1;"><?= number_format($t['size'], 2) ?> KB</td>
                                    <td style="padding: 0.75rem; color: <?= $t['overhead'] > 0 ? '#f59e0b' : '#64748b' ?>;">
                                        <?= number_format($t['overhead'], 2) ?> KB
                                    </td>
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

    /**
     * Genera y descarga un dump SQL completo de la base de datos
     */
    public function backup(): void
    {
        Auth::requireAdmin();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') \App\Core\RequestGuard::csrf();

        try {
            \App\Core\DatabaseBackup::download();
            return;
        } catch (\Throwable $e) {
            error_log('Database Cleaner: '.$e->getMessage());
            if (session_status() === PHP_SESSION_NONE) session_start();
            $_SESSION['db_cleaner_msg'] = 'No se pudo generar el respaldo. Revisa el registro privado del servidor.';
            header('Location: /admin/db-cleaner');
            exit;
        }
    }

    public function clean(): void
    {
        Auth::requireAdmin();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') \App\Core\RequestGuard::csrf();
        if (session_status() === PHP_SESSION_NONE) session_start();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!Csrf::validate($_POST['csrf_token'] ?? '')) {
                $_SESSION['db_cleaner_msg'] = 'Token CSRF inválido.';
                header('Location: /admin/db-cleaner');
                exit;
            }

            try {
                $db = Database::getInstance()->getConnection();
                
                $backup=\App\Core\DatabaseBackup::directory().'/pre-clean-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)).'.sql';
                \App\Core\DatabaseBackup::write($backup,$db);

                // El respaldo debe terminar antes de eliminar sesiones.
                $db->exec("DELETE FROM active_sessions WHERE last_activity < NOW() - INTERVAL 1 DAY");

                // 2. Traer nombres de todas las tablas y cerrar cursor
                $stmt = $db->query("SHOW TABLES");
                $tables = $stmt ? $stmt->fetchAll(\PDO::FETCH_COLUMN) : [];
                if ($stmt) $stmt->closeCursor();

                // 3. Ejecutar OPTIMIZE TABLE unificado
                if (!empty($tables)) {
                    $escapedTables = array_map(function($t) { return "`".str_replace("`","``",$t)."`"; }, $tables);
                    $sql = "OPTIMIZE TABLE " . implode(', ', $escapedTables);
                    $optimization = $db->query($sql);
                    $results = $optimization->fetchAll(\PDO::FETCH_ASSOC);
                    $optimization->closeCursor();
                    foreach ($results as $result) {
                        if (strtolower((string)($result['Msg_type']??''))==='error') {
                            throw new \RuntimeException('El servidor no pudo optimizar una de las tablas.');
                        }
                    }
                }

                $_SESSION['db_cleaner_msg'] = 'Limpieza finalizada: sesiones inactivas de más de un día depuradas y tablas optimizadas. Respaldo previo: '.basename($backup);
            } catch (\Throwable $e) {
                error_log('Database Cleaner: '.$e->getMessage());
                $_SESSION['db_cleaner_msg'] = 'No se completó la limpieza. Revisa el registro privado y el respaldo previo, si se generó.';
            }
        }

        header('Location: /admin/db-cleaner');
        exit;
    }
}
