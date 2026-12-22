<?php
/**
 * action.php — points d'entrée JSON du module (?act=…).
 *
 * Lecture  : load (tout ce que la page Planning affiche).
 * Écriture : apply (placements des tours), undo (dernière application), shift (horaires d'un jour), orphans et
 *            warmfix (échauffements orphelins, recalage sur le réglage), settings (réglages) —
 *            jeton de session, garde-fou vert ou orange, compétition dans le périmètre et non verrouillée,
 *            droit « Programmation » (cSchedule) en écriture.
 */
$JSON = ['error' => 1, 'msg' => 'Accès refusé.'];
require_once dirname(__FILE__, 4) . '/config.php';
if (!CheckTourSession() || !hasFullACL(AclCompetition, 'cSchedule', AclReadOnly)) JsonOut($JSON);

require_once __DIR__ . '/guard.php';
$guard = Finale_guard();   // charge aussi les fonctions d'IANSEO utilisées par lib.php
require_once __DIR__ . '/lib.php';

$in = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($in)) $in = [];
$in += $_REQUEST;
$act = (string) ($in['act'] ?? '');

/** Refuse une écriture si une condition de sécurité manque. */
function Finale_require_write()
{
    global $guard, $in;
    $fail = function ($msg) { JsonOut(['error' => 1, 'msg' => $msg]); };
    if (empty($_SESSION['FINALE_TOKEN']) || !hash_equals($_SESSION['FINALE_TOKEN'], (string) ($in['token'] ?? ''))) $fail('Jeton de sécurité invalide : rechargez la page.');
    if ($guard['level'] === 'red') $fail('Garde-fou rouge : module en lecture seule.');
    $scope = Finale_scope();
    if (!$scope['ok']) $fail($scope['reason']);
    if (Finale_locked()) $fail('Compétition verrouillée dans IANSEO.');
    if (!hasFullACL(AclCompetition, 'cSchedule', AclReadWrite)) $fail('Droit « Programmation » en écriture nécessaire.');
}

switch ($act) {
    case 'load':
        $data = Finale_load();
        $data['guard'] = $guard['level'];
        $data['canWrite'] = $guard['level'] !== 'red' && $data['scope']['ok'] && !$data['locked']
            && hasFullACL(AclCompetition, 'cSchedule', AclReadWrite);
        JsonOut(['error' => 0] + $data);

    case 'hash':
        // Planning modifié ailleurs (écrans d'IANSEO, autre poste) ? La page compare avec l'empreinte chargée.
        JsonOut(['error' => 0, 'hash' => Finale_state_hash()]);

    case 'apply':
        Finale_require_write();
        $r = Finale_apply(is_array($in['changes'] ?? null) ? $in['changes'] : [], (string) ($in['hash'] ?? ''));
        JsonOut(['error' => $r['ok'] ? 0 : 1, 'msg' => $r['msg']]);

    case 'undo':
        Finale_require_write();
        $r = Finale_undo();
        JsonOut(['error' => $r['ok'] ? 0 : 1, 'msg' => $r['msg']]);

    case 'shift':
        Finale_require_write();
        $r = Finale_shift_days(is_array($in['shifts'] ?? null) ? $in['shifts'] : [], (string) ($in['hash'] ?? ''));
        JsonOut(['error' => $r['ok'] ? 0 : 1, 'msg' => $r['msg']]);

    case 'orphans':
        Finale_require_write();
        $r = Finale_clean_orphan_warmups();
        JsonOut(['error' => $r['ok'] ? 0 : 1, 'msg' => $r['msg']]);

    case 'warmfix':
        Finale_require_write();
        $r = Finale_warmups_realign(is_array($in['ids'] ?? null) ? $in['ids'] : [], (string) ($in['hash'] ?? ''));
        JsonOut(['error' => $r['ok'] ? 0 : 1, 'msg' => $r['msg']]);

    case 'matchlen':
        // Durée des matchs écrite dans IANSEO (maître) : tous les matchs programmés, ou seulement ceux sans durée.
        Finale_require_write();
        $r = Finale_set_match_len(intval($in['len'] ?? 0), !empty($in['onlyEmpty']), (string) ($in['hash'] ?? ''));
        JsonOut(['error' => $r['ok'] ? 0 : 1, 'msg' => $r['msg']]);

    case 'settings':
        Finale_require_write();
        $s = Finale_settings_save(is_array($in['settings'] ?? null) ? $in['settings'] : []);
        JsonOut(['error' => 0, 'msg' => 'Réglages enregistrés.', 'settings' => $s]);
}
JsonOut(['error' => 1, 'msg' => 'Action inconnue.']);
