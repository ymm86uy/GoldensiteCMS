<?php
$themeSetting = $db->prepare('INSERT INTO settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
$themeSetting->execute(['active_theme','neon-emerald']);
$themeSetting->execute(['theme_profiles','{"neon-emerald":{"primary_color":"#22cc77"}}']);
$db->exec("INSERT INTO goldensite_active_modules (module_id,is_active) VALUES ('login-security',0) ON DUPLICATE KEY UPDATE is_active=0");
$registration = installRequest('/register');
checkInstall($registration['status']===200 && str_contains($registration['body'],'data-theme="neon-emerald"')
    && str_contains($registration['body'],'--primary:#22cc77') && str_contains($registration['body'],'id="goldensite-typography"'), 'El registro no hereda el tema público y su personalización.');
$themeSetting->execute(['active_theme','dark-glass-violet']);
checkInstall(str_contains(installRequest('/registro')['body'],'data-theme="dark-glass-violet"'),'La ruta alternativa no refleja un cambio del tema público.');
$priorLoginTier = $db->query("SELECT tier FROM goldensite_module_offers WHERE module_id='login-security'")->fetchColumn();
$priorCatalogRevision = $db->query('SELECT revision FROM goldensite_catalog_state WHERE id=1')->fetchColumn();
$db->exec('INSERT INTO goldensite_catalog_state (id,revision) VALUES (1,2147483647) ON DUPLICATE KEY UPDATE revision=2147483647');
$db->exec("INSERT INTO goldensite_module_offers (module_id,tier,amount_cents,currency,period) VALUES ('login-security','free',0,'USD','once') ON DUPLICATE KEY UPDATE tier='free'");
$db->exec("UPDATE goldensite_active_modules SET is_active=1 WHERE module_id='login-security'");
$loginStyle = $db->prepare('INSERT INTO goldensite_login_studio (id,active_style,accent_color) VALUES (1,?,?) ON DUPLICATE KEY UPDATE active_style=VALUES(active_style),accent_color=VALUES(accent_color)');
foreach (['orbital_glass','split_national','nature_mist','minimal_clean'] as $style) {
    $loginStyle->execute([$style,'#10b0a0']);
    $registerBody = installRequest('/register')['body'];
    $loginBody = installRequest('/login')['body'];
    checkInstall(str_contains($registerBody,'--accent: #10b0a0') && str_contains($loginBody,'--accent: #10b0a0')
        && str_contains($registerBody,'name="confirm_password"') && !str_contains($registerBody,'action="/login"')
        && !str_contains($registerBody,'id="goldensite-theme-style"') && str_contains($loginBody,'action="/login"'), 'El registro no comparte la apariencia del módulo en el estilo '.$style.'.');
    if ($style==='orbital_glass') checkInstall(str_contains($registerBody,'gs-motion--orbital_glass') && str_contains($loginBody,'gs-motion--orbital_glass'),'No se aplica el diseño animado configurado.');
}
$db->exec("UPDATE goldensite_active_modules SET is_active=0 WHERE module_id='login-security'");
checkInstall(str_contains(installRequest('/register')['body'],'data-theme="dark-glass-violet"'),'Al desactivar el módulo no vuelve el tema público.');
if ($priorLoginTier === false) $db->exec("DELETE FROM goldensite_module_offers WHERE module_id='login-security'");
else $db->prepare("UPDATE goldensite_module_offers SET tier=? WHERE module_id='login-security'")->execute([$priorLoginTier]);
if ($priorCatalogRevision === false) $db->exec('DELETE FROM goldensite_catalog_state WHERE id=1');
else $db->prepare('UPDATE goldensite_catalog_state SET revision=? WHERE id=1')->execute([$priorCatalogRevision]);
$themeSetting->execute(['active_theme','dark-cyber']);
$themeSetting->execute(['theme_profiles','{}']);
