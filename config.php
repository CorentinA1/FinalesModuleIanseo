<?php
/**
 * config.php — amorçage des pages HTML du module Finale.
 *
 * Configuration d'IANSEO, compétition ouverte, droit de lecture du planning (cSchedule, le même que les
 * écrans natifs N° de cible et Programmation), puis garde-fou (avant toute autre action).
 */
require_once dirname(__FILE__, 4) . '/config.php';
CheckTourSession(true);
checkFullACL(AclCompetition, 'cSchedule', AclReadOnly);

require_once __DIR__ . '/guard.php';
$GUARD = Finale_guard();
require_once __DIR__ . '/lib.php';

// Adresse du module (le dossier peut s'appeler FINALE ou Finale).
$FINALE_URL = $CFG->ROOT_DIR . 'Modules/Custom/' . basename(__DIR__) . '/';

/** Jeton anti-CSRF de la session, exigé par action.php pour toute écriture. */
function Finale_token()
{
    if (empty($_SESSION['FINALE_TOKEN'])) $_SESSION['FINALE_TOKEN'] = bin2hex(random_bytes(16));
    return $_SESSION['FINALE_TOKEN'];
}

/** Le module peut-il écrire ? Sinon, la raison (affichée en bandeau, la page reste consultable). */
function Finale_write_block()
{
    global $GUARD;
    if ($GUARD['level'] === 'red') return 'Garde-fou rouge : module en lecture seule.';
    $scope = Finale_scope();
    if (!$scope['ok']) return $scope['reason'];
    if (Finale_locked()) return 'Compétition verrouillée dans IANSEO : planning en lecture seule.';
    if (!hasFullACL(AclCompetition, 'cSchedule', AclReadWrite)) return 'Droit « Programmation » en écriture nécessaire.';
    return '';
}

/** Bandeau du garde-fou (vide si vert) ; le diagnostic complet est sur la page Contrôles. */
function Finale_guard_banner($guard)
{
    if ($guard['level'] === 'green') return '';
    $red = $guard['level'] === 'red';
    $bad = array_filter($guard['checks'], function ($c) { return $c['level'] !== 'green'; });
    $html = '<div class="fi-banner ' . ($red ? 'fi-red' : 'fi-orange') . '"><b>'
        . ($red ? 'Garde-fou rouge : module en lecture seule.' : 'Version d\'IANSEO non validée : le code surveillé est identique, le module reste utilisable. Exportez la compétition avant d\'appliquer.')
        . '</b><ul>';
    foreach ($bad as $c) $html .= '<li>' . Finale_h($c['label']) . ' : ' . Finale_h($c['detail']) . '</li>';
    return $html . '</ul><a href="./controles.php#garde-fou">Diagnostic complet</a></div>';
}

/**
 * En-tête commun des pages : titre, onglets du module, lien vers le mode d'emploi, bandeaux.
 *
 * @param string $cur Onglet en cours : 'index', 'reglages' ou 'controles'.
 */
function Finale_page_header($cur)
{
    global $GUARD;
    $tabs = ['index' => ['./', 'Planning des finales'], 'reglages' => ['./reglages.php', 'Réglages'],
             'controles' => ['./controles.php', 'Contrôles et historique']];
    $html = '<div class="fi-head"><h2>Finale</h2><nav aria-label="Module Finale">';
    foreach ($tabs as $k => [$href, $label]) {
        $html .= '<a href="' . $href . '"' . ($k === $cur ? ' class="cur" aria-current="page"' : '') . '>' . $label . '</a>';
    }
    // Guide utilisateur livré avec le module (docs/), donc lisible sans accès à GitHub.
    // Le PDF illustré remplacera UTILISATION.md quand les captures seront faites (compétition fictive).
    $guide = is_file(__DIR__ . '/docs/GUIDE-UTILISATEUR.pdf') ? './docs/GUIDE-UTILISATEUR.pdf' : './docs/UTILISATION.md';
    $html .= '<a class="fi-help" href="' . $guide . '" target="_blank" rel="noopener">Mode d\'emploi</a></nav></div>';
    $html .= Finale_guard_banner($GUARD);
    $scope = Finale_scope();
    if (!$scope['ok']) $html .= '<div class="fi-banner fi-orange"><b>Hors du périmètre du module</b> : ' . Finale_h($scope['reason']) . '</div>';
    elseif (Finale_locked()) $html .= '<div class="fi-banner fi-orange"><b>Compétition verrouillée</b> dans IANSEO : le planning est en lecture seule.</div>';
    return $html;
}

/** Pied de page commun : l'avertissement, sur une ligne. */
function Finale_page_footer()
{
    global $CFG;
    return '<p class="fi-foot">Module indépendant d\'IANSEO, sans garantie ni SAV. <b>Sauvegardez la compétition</b> avant chaque application ('
        . '<a href="' . Finale_h($CFG->ROOT_DIR . 'Tournament/TournamentExport.php') . '">Compétition › Exports › Export de la compétition</a>). '
        . '<a href="./docs/AVERTISSEMENT.md" target="_blank" rel="noopener">À lire avant d\'utiliser le module</a></p>';
}
