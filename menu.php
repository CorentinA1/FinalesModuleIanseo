<?php
// Module Finale : sous-menu « Finale » du menu Modules (planning des phases finales).
// Inclus par IANSEO sur CHAQUE page (Common/Menu.php) : rien d'autre ici,
// ni require, ni requête, ni fonction du module. Une erreur ici bloquerait tout IANSEO.
if (!empty($on) && subFeatureAcl($acl ?? [], AclCompetition, 'cSchedule') >= AclReadOnly) {
    // Le premier élément est le titre du sous-menu.
    $ret['MODS']['FINALE'][] = 'Finale';
    $ret['MODS']['FINALE'][] = 'Planning des finales|' . $CFG->ROOT_DIR . 'Modules/Custom/' . basename(__DIR__) . '/';
    $ret['MODS']['FINALE'][] = 'Réglages|' . $CFG->ROOT_DIR . 'Modules/Custom/' . basename(__DIR__) . '/reglages.php';
    $ret['MODS']['FINALE'][] = 'Contrôles et historique|' . $CFG->ROOT_DIR . 'Modules/Custom/' . basename(__DIR__) . '/controles.php';
    // Administrateur seulement. Avec un module de comptes (AUTH), AclRoot ne
    // suffit pas : il faut aussi la vue administrateur serveur (AUTH_ROOT).
    if (subFeatureAcl($acl ?? [], AclRoot, '') >= AclReadWrite
        && (empty($_SESSION['AUTH_User']) || !empty($_SESSION['AUTH_ROOT']))) {
        // Pastille « mise à jour disponible » : lit seulement l'état gardé par la dernière
        // vérification (lib/update.php, Finale_upd_notify_*), jamais GitHub. Délai écoulé :
        // une image invisible lance la vérification en arrière-plan (admin/update-check.php).
        $fiMaj = '';
        $fiReal = realpath(__DIR__);
        $fiState = @json_decode((string) @file_get_contents(sys_get_temp_dir() . '/ianseo-maj-' . md5($fiReal !== false ? $fiReal : __DIR__) . '.json'), true);
        $fiLocal = @json_decode((string) @file_get_contents(__DIR__ . '/version.json'), true);
        $fiHave = is_array($fiLocal) ? (string) ($fiLocal['version'] ?? '') : '';
        $fiLatest = is_array($fiState) ? (string) ($fiState['latest'] ?? '') : '';
        if ($fiHave !== '' && preg_match('/^\d+\.\d+\.\d+$/', $fiLatest) && version_compare($fiLatest, $fiHave, '>')) {
            $fiTip = htmlspecialchars('Mise à jour disponible : ' . $fiHave . ' → ' . $fiLatest, ENT_QUOTES, 'UTF-8');
            $fiCol = 'background:#f08c00;background:color-mix(in srgb,var(--text-warning,#ffc107) 60%,var(--text-danger,#dc3545));';
            $fiMaj = '<span class="maj-dot" title="' . $fiTip . '" style="display:inline-block;min-width:15px;height:15px;line-height:15px;padding:0 3px;border-radius:8px;'
                . $fiCol . 'color:#fff;font-size:10px;font-weight:bold;text-align:center;margin-left:6px;vertical-align:middle">⬆</span>';
            $ret['MODS']['FINALE'][0] .= '<span class="maj-dot" title="' . $fiTip . '" style="display:inline-block;width:8px;height:8px;border-radius:50%;'
                . $fiCol . 'margin-left:5px;vertical-align:middle"></span>';
            // Titre « Modules » de la barre : un seul point, quel que soit le nombre de modules concernés.
            if (isset($ret['MODS'][0]) && strpos($ret['MODS'][0], 'maj-dot') === false) {
                $ret['MODS'][0] .= '<span class="maj-dot" title="Mise à jour disponible pour un module" style="display:inline-block;width:8px;height:8px;border-radius:50%;'
                    . $fiCol . 'margin-left:4px;vertical-align:super"></span>';
            }
        }
        if (!is_array($fiState) || time() >= (int) ($fiState['next'] ?? 0)) {
            $fiMaj .= '<img src="' . $CFG->ROOT_DIR . 'Modules/Custom/' . basename(__DIR__) . '/admin/update-check.php" alt="" width="1" height="1" style="position:absolute;opacity:0">';
        }
        $ret['MODS']['FINALE'][] = MENU_DIVIDER;
        $ret['MODS']['FINALE'][] = 'Mise à jour du module' . $fiMaj . '|' . $CFG->ROOT_DIR . 'Modules/Custom/' . basename(__DIR__) . '/admin/update.php';
    }
}
