<?php
/**
 * lib.php — données du module Finale.
 *
 * Lecture : épreuves à phases finales (Events, Grids, Phases), tableaux (Finals, TeamFinals), planning
 * (FinSchedule) et échauffements (FinWarmup), tels qu'IANSEO les a enregistrés.
 * Écriture : FinSchedule (cible, lettre, date, heure, durée) et FinWarmup, ligne par ligne, exactement comme
 * SetTargetDbAssign() de Final/LibFinals.php ; aucune autre table d'IANSEO, aucune table propre.
 * Réglages, journal et annulation : ModulesParameters (module « Finale »), par compétition.
 *
 * Un « tour » = une phase d'une épreuve (ex. CLS1H, 1/8). Toutes ses lignes ont la même date et la même heure,
 * et occupent des cibles consécutives à partir d'une cible de départ (voir Finale_layout()).
 */

const FINALE_MODULE = 'Finale';
const FINALE_LOG_MAX = 60;
const FINALE_BYE_PER_TARGET = 4;   // byes regroupés au maximum : archers par cible (lettres A à D)
const FINALE_BYES_NATIVE = 1;      // regroupement sans dépasser ce qu'IANSEO accepte sur une cible (pas de rouge)
const FINALE_BYES_MAX = 2;         // regroupement à 4 par cible (rouge dans l'écran N° de cible)

function Finale_h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function Finale_user()
{
    $u = $_SESSION['AUTH_User'] ?? ($_SESSION['AUTH_Name'] ?? '');
    if (is_array($u) || is_object($u)) $u = '';
    return trim((string) $u) !== '' ? (string) $u : 'poste ' . ($_SERVER['REMOTE_ADDR'] ?? '?');
}

function Finale_tid()
{
    return intval($_SESSION['TourId'] ?? 0);
}

// ── Compétition et périmètre ─────────────────────────────────────────────────

/** Compétition ouverte : dates, discipline, règlement. */
function Finale_tournament()
{
    static $t = null;
    if ($t !== null) return $t;
    $rs = safe_r_SQL("SELECT ToId, ToCode, ToName, ToWhenFrom, ToWhenTo, ToCategory, ToLocRule, ToTypeSubRule
        FROM Tournament WHERE ToId=" . Finale_tid());
    $r = safe_fetch($rs);
    return $t = $r ? [
        'id' => intval($r->ToId), 'code' => $r->ToCode, 'name' => $r->ToName,
        'from' => $r->ToWhenFrom, 'to' => $r->ToWhenTo,
        'category' => intval($r->ToCategory), 'rule' => (string) $r->ToLocRule, 'subrule' => (string) $r->ToTypeSubRule,
    ] : null;
}

/**
 * La compétition entre-t-elle dans le périmètre du module ?
 * Hors périmètre : lecture seule, avec la raison.
 *
 * @return array ['ok' => bool, 'reason' => texte]
 */
function Finale_scope()
{
    $t = Finale_tournament();
    if (!$t) return ['ok' => false, 'reason' => 'Compétition introuvable.'];
    if ($t['category'] & 12) {
        return ['ok' => false, 'reason' => 'Campagne et 3D : pas encore gérés par le module (prévu plus tard). Utilisez les écrans d\'IANSEO.'];
    }
    if (in_array($t['subrule'], ['SetFRD12023', 'SetFRD12026', 'SetFRChampsD1DNAP'], true)) {
        return ['ok' => false, 'reason' => 'Championnat D1 / DNAP : l\'affectation des cibles se fait dans le menu du règlement FR (Modules › D1/DNAP).'];
    }
    return ['ok' => true, 'reason' => ''];
}

/** Écriture interdite par IANSEO (compétition verrouillée) ? */
function Finale_locked()
{
    return IsBlocked(BIT_BLOCK_TOURDATA);
}

// ── Réglages ─────────────────────────────────────────────────────────────────

/** Cibles par défaut : session de finales (F/T) si IANSEO en a, sinon les sessions de qualification. */
function Finale_default_targets()
{
    foreach ([["'F','T'"], ["'Q'"]] as [$types]) {
        $rs = safe_r_SQL("SELECT MIN(SesFirstTarget) AS f, MAX(SesFirstTarget + SesTar4Session - 1) AS l FROM Session
            WHERE SesTournament=" . Finale_tid() . " AND SesType IN ($types) AND SesTar4Session>0");
        if (($r = safe_fetch($rs)) && intval($r->l) > 0) return [max(1, intval($r->f)), intval($r->l)];
    }
    return [1, 16];
}

function Finale_settings_defaults()
{
    [$f, $l] = Finale_default_targets();
    return [
        'match_len' => 30,        // durée d'un match, minutes (= durée d'un créneau)
        'tgt_first' => $f,
        'tgt_last' => $l,
        'one_dist' => 1,          // placement automatique : une seule distance par cible
        'group_byes' => 0,        // byes : 0 comme IANSEO, FINALE_BYES_NATIVE ou FINALE_BYES_MAX
        'warm_auto' => 1,         // échauffement avant le premier match de chaque épreuve
        'warm_ends' => 2,         // volées d'échauffement
        'warm_end_min' => 4,      // minutes par volée d'échauffement
        'first_time' => '14:00',  // début des phases finales (début de l'échauffement de la 1re phase), par défaut
        'day_start' => [],        // le même, jour par jour : AAAA-MM-JJ => HH:MM
    ];
}

/**
 * Réglages de la compétition, complétés par les valeurs par défaut et bornés.
 *
 * Durée d'un match : IANSEO est maître. C'est la durée la plus fréquente des matchs programmés dans IANSEO
 * (Programme, champ « / durée » de chaque match) ; le réglage du module ne sert que tant qu'aucun match n'en a.
 * 'len_source' dit d'où elle vient : 'ianseo' ou 'module'.
 */
function Finale_settings()
{
    $s = getModuleParameter(FINALE_MODULE, 'Settings', [], 0, true);
    $s = Finale_settings_clean(is_array($s) ? $s : []);
    $l = Finale_ianseo_lengths();
    $s['len_source'] = $l['main'] ? 'ianseo' : 'module';
    if ($l['main']) $s['match_len'] = $l['main'];
    return $s;
}

/**
 * Durées des matchs programmés dans IANSEO (FinSchedule.FSScheduledLen des matchs qui ont une heure).
 *
 * @return array ['main' => durée la plus fréquente (0 si aucune), 'counts' => [durée => nombre de matchs],
 *               'empty' => matchs programmés sans durée, 'others' => [durée => codes d'épreuves] hors 'main'].
 */
function Finale_ianseo_lengths()
{
    static $out = null;
    if ($out !== null) return $out;
    $out = ['main' => 0, 'counts' => [], 'empty' => 0, 'others' => []];
    $byLen = [];
    $rs = safe_r_SQL("SELECT FSScheduledLen AS l, FSEvent AS e, COUNT(*) AS n FROM FinSchedule
        WHERE FSTournament=" . Finale_tid() . " AND FSScheduledTime IS NOT NULL AND FSScheduledDate>'0000-00-00'
        GROUP BY FSScheduledLen, FSEvent");
    while ($r = safe_fetch($rs)) {
        $l = intval($r->l);
        if ($l <= 0) { $out['empty'] += intval($r->n); continue; }
        $out['counts'][$l] = ($out['counts'][$l] ?? 0) + intval($r->n);
        $byLen[$l][$r->e] = true;
    }
    if ($out['counts']) {
        arsort($out['counts']);
        $out['main'] = (int) array_key_first($out['counts']);
        foreach ($byLen as $l => $evs) if ($l !== $out['main']) $out['others'][$l] = array_keys($evs);
    }
    return $out;
}

/**
 * Écrit une durée de match dans IANSEO (FinSchedule.FSScheduledLen) : tous les matchs programmés, ou seulement ceux
 * qui n'en ont pas. Rien d'autre ne change (heures, cibles). Annulable comme une application du planning.
 *
 * @param int $len Minutes (5 à 240).
 * @param bool $onlyEmpty Seulement les matchs sans durée.
 * @param string $hash Empreinte lue à l'ouverture de la page.
 */
function Finale_set_match_len($len, $onlyEmpty, $hash)
{
    $len = intval($len);
    if ($len < 5 || $len > 240) return ['ok' => false, 'msg' => 'Durée invalide (5 à 240 min).'];
    if (!hash_equals(Finale_state_hash(), (string) $hash)) {
        return ['ok' => false, 'msg' => 'Le planning a changé depuis l\'ouverture de la page (modifié dans IANSEO ou sur un autre poste) : rechargez la page.'];
    }
    $tid = Finale_tid();
    $where = "FSTournament=$tid AND FSScheduledTime IS NOT NULL AND FSScheduledDate>'0000-00-00'" . ($onlyEmpty ? ' AND FSScheduledLen=0' : " AND FSScheduledLen<>$len");
    $n = 0;
    $rs = safe_r_SQL("SELECT COUNT(*) AS n FROM FinSchedule WHERE $where");
    if ($r = safe_fetch($rs)) $n = intval($r->n);
    if (!$n) return ['ok' => true, 'msg' => 'Aucun match à modifier dans IANSEO.', 'n' => 0];
    $snapshot = ['FinSchedule' => Finale_snapshot_schedule(), 'FinWarmup' => Finale_warmups()];
    safe_w_BeginTransaction();
    try {
        safe_w_SQL("UPDATE FinSchedule SET FSScheduledLen=$len WHERE $where");
        safe_w_Commit();
    } catch (Throwable $e) {
        safe_w_Rollback();
        return ['ok' => false, 'msg' => 'Modification interrompue, rien n\'a été changé : ' . $e->getMessage()];
    }
    $label = 'durée des matchs : ' . $len . ' min (' . $n . ' match' . ($n > 1 ? 's' : '') . ($onlyEmpty ? ' sans durée' : '') . ')';
    setModuleParameter(FINALE_MODULE, 'Undo', ['at' => date('Y-m-d H:i:s'), 'user' => Finale_user(), 'n' => 0,
        'label' => $label, 'snapshot' => $snapshot, 'hash' => Finale_state_hash()]);
    Finale_log('Durée des matchs', $label);
    return ['ok' => true, 'msg' => 'Durée écrite dans IANSEO : ' . $len . ' min pour ' . $n . ' match' . ($n > 1 ? 's' : '') . '.', 'n' => $n];
}

function Finale_settings_clean(array $in)
{
    $d = Finale_settings_defaults();
    $int = function ($k, $min, $max) use ($in, $d) {
        $v = isset($in[$k]) && is_numeric($in[$k]) ? intval($in[$k]) : $d[$k];
        return max($min, min($max, $v));
    };
    $s = [
        'match_len' => $int('match_len', 5, 240),
        'tgt_first' => $int('tgt_first', 1, 999),
        'tgt_last' => $int('tgt_last', 1, 999),
        'one_dist' => !empty($in['one_dist']) ? 1 : 0,
        'group_byes' => in_array(intval($in['group_byes'] ?? 0), [0, FINALE_BYES_NATIVE, FINALE_BYES_MAX], true) ? intval($in['group_byes'] ?? 0) : 0,
        'warm_auto' => array_key_exists('warm_auto', $in) ? (!empty($in['warm_auto']) ? 1 : 0) : $d['warm_auto'],
        'warm_ends' => $int('warm_ends', 0, 10),
        'warm_end_min' => $int('warm_end_min', 1, 20),
        'first_time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($in['first_time'] ?? '')) ? $in['first_time'] : $d['first_time'],
    ];
    if (!array_key_exists('one_dist', $in)) $s['one_dist'] = $d['one_dist'];
    $s['day_start'] = [];
    foreach ((array) ($in['day_start'] ?? []) as $day => $time) {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $day) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $time)) $s['day_start'][$day] = $time;
    }
    if ($s['tgt_last'] < $s['tgt_first']) $s['tgt_last'] = $s['tgt_first'];
    return $s;
}

function Finale_settings_save(array $in)
{
    $s = Finale_settings_clean($in);
    setModuleParameter(FINALE_MODULE, 'Settings', $s);
    Finale_log('Réglages', 'durée d\'un match ' . $s['match_len'] . ' min, cibles ' . $s['tgt_first'] . '–' . $s['tgt_last']
        . ', échauffement ' . ($s['warm_auto'] ? $s['warm_ends'] . ' volée(s) × ' . $s['warm_end_min'] . ' min' : 'non'));
    return $s;
}

/** Début des phases finales d'un jour (début de l'échauffement de la 1re phase) : réglage du jour, sinon par défaut. */
function Finale_day_start(array $s, $day)
{
    return $s['day_start'][$day] ?? $s['first_time'];
}

/** Durée de l'échauffement, en minutes (0 = pas d'échauffement). */
function Finale_warm_minutes(array $s)
{
    return $s['warm_auto'] ? $s['warm_ends'] * $s['warm_end_min'] : 0;
}

// ── Épreuves et tours ────────────────────────────────────────────────────────

/** Nom d'une phase, comme IANSEO (« 1/8 », « Finale bronze »…). */
function Finale_phase_label($first, $grPhase)
{
    $name = namePhase($first, $grPhase);
    return get_text($name . '_Phase');
}

/**
 * Épreuves à phases finales de la compétition, avec leurs tours.
 *
 * @return array code d'épreuve « équipe|code » => épreuve ; chaque épreuve a 'tours' (GrPhase => tour).
 */
function Finale_events()
{
    static $events = null;
    if ($events !== null) return $events;
    $tid = Finale_tid();

    // Nombre d'inscrits par épreuve (fonction native, celle du remplissage « - » de l'écran N° de cible).
    $stat = getStatEntriesByEvent();
    $count = function ($team, $code) use ($stat) {
        $d = $stat->Data[$team ? 'TF' : 'IF']['Data'][$code] ?? null;
        if (!$d) return null;
        return intval($team ? ($d['Number'] ?: ($d['Teams'] ?? 0)) : $d['Number']);
    };

    $events = [];
    $rs = safe_r_SQL("SELECT EvCode, EvTeamEvent, EvEventName, EvProgr, EvFinalFirstPhase, EvNumQualified, EvFinalAthTarget,
            EvMatchMultipleMatches, EvElimType, EvDistance, EvTargetSize, EvFinalTargetType, EvCodeParent, EvCodeParentWinnerBranch,
            GrPhase, GrMatchNo, GrPosition, GrPosition2
        FROM Events
        INNER JOIN Phases ON PhId=EvFinalFirstPhase AND (PhIndTeam & POW(2, EvTeamEvent))>0
        INNER JOIN Grids ON GrPhase<=GREATEST(PhId, PhLevel)
        WHERE EvTournament=$tid AND EvFinalFirstPhase>0
        ORDER BY EvTeamEvent, EvProgr, EvCode, GrPhase DESC, GrMatchNo");
    while ($r = safe_fetch($rs)) {
        $key = intval($r->EvTeamEvent) . '|' . $r->EvCode;
        if (!isset($events[$key])) {
            $events[$key] = [
                'key' => $key, 'code' => $r->EvCode, 'team' => intval($r->EvTeamEvent), 'name' => get_text($r->EvEventName, '', '', true),
                'first' => intval($r->EvFinalFirstPhase), 'nq' => intval($r->EvNumQualified),
                'ath' => intval($r->EvFinalAthTarget), 'mm' => intval($r->EvMatchMultipleMatches),
                'elim' => intval($r->EvElimType), 'dist' => trim((string) $r->EvDistance),
                'size' => intval($r->EvTargetSize), 'face' => intval($r->EvFinalTargetType),
                'entrants' => $count(intval($r->EvTeamEvent), $r->EvCode),
                'managed' => intval($r->EvElimType) <= 2,   // poules (3, 4) et round robin (5) : écrans d'IANSEO
                'parentCode' => trim((string) $r->EvCodeParent),
                'winners' => intval($r->EvCodeParentWinnerBranch),
                'tours' => [],
            ];
        }
        $ph = intval($r->GrPhase);
        $ev = &$events[$key];
        if (!isset($ev['tours'][$ph])) {
            $bit = max(1, $ph * 2);
            $ev['tours'][$ph] = [
                'key' => $key . '|' . $ph, 'ev' => $key, 'phase' => $ph,
                'label' => Finale_phase_label($ev['first'], $ph),
                'level' => $ph <= 1 ? 0 : $ph,      // or et bronze au même niveau, après les demi-finales
                'ath' => ($ev['ath'] & $bit) ? 1 : 0,
                'mm' => ($ev['mm'] & $bit) ? 1 : 0,
                'firstPhase' => isFirstPhase($ev['first'], $ph),
                'rows' => [],
            ];
        }
        $pos = useGrPostion2($ev['first'], $ph) ? intval($r->GrPosition2) : intval($r->GrPosition);
        $ev['tours'][$ph]['rows'][intval($r->GrMatchNo)] = ['m' => intval($r->GrMatchNo), 'pos' => $pos];
        unset($ev);
    }
    Finale_link_events($events);   // avant les byes : ceux d'une épreuve liée dépendent de sa mère
    Finale_mark_byes($events);
    return $events;
}

/**
 * Épreuves liées (Finales › Règles de l'épreuve dans IANSEO : « épreuve parente ») : une épreuve fille reçoit les
 * perdants (EvCodeParentWinnerBranch=0, ex. places 5–8) ou les gagnants (=1) d'une phase de sa mère.
 *
 * Comme moveToNextPhaseLoosersTeam() (Common/Lib/Fun_Phases.inc.php), la phase de la mère qui alimente la fille est la
 * phase standard (getStandardPhases()) qui précède la 1re phase de la fille : 1re phase 1/2 ⇒ perdants des 1/4.
 * Ajoute à chaque épreuve : 'parent' (clé de la mère ou ''), 'feed' (GrPhase de la mère qui l'alimente),
 * 'family' (clé de l'épreuve racine), 'depth' (0 pour une racine).
 */
function Finale_link_events(array &$events)
{
    $phases = getStandardPhases();
    foreach ($events as $key => &$ev) {
        $ev['parent'] = '';
        $ev['feed'] = null;
        if ($ev['parentCode'] === '') continue;
        $pk = $ev['team'] . '|' . $ev['parentCode'];
        if (!isset($events[$pk])) continue;   // mère sans phases finales : lien ignoré
        $ev['parent'] = $pk;
        $i = array_search(valueFirstPhase($ev['first']), $phases);
        $ev['feed'] = ($i !== false && $i > 0) ? intval($phases[$i - 1]) : null;
    }
    unset($ev);
    foreach ($events as $key => &$ev) {
        $root = $key;
        $depth = 0;
        while ($events[$root]['parent'] !== '' && $depth < 10) { $root = $events[$root]['parent']; $depth++; }
        $ev['family'] = $root;
        $ev['depth'] = $depth;
    }
    unset($ev);
}

/**
 * Repère les byes : ligne sans adversaire.
 *
 * Tableau déjà rempli (Finals / TeamFinals) : la ligne d'en face n'a personne.
 * Sinon, au premier tour seulement : place du tableau vide (0) ou au-delà du nombre d'inscrits
 * (et du nombre de qualifiés), comme le mode « - » de l'écran natif N° de cible.
 * Chaque ligne reçoit 'empty' (personne) ; chaque match (paire 2k, 2k+1) 'bye' si une seule ligne est vide.
 */
function Finale_mark_byes(array &$events)
{
    $tid = Finale_tid();
    $filled = [];
    foreach ([0 => "SELECT FinEvent AS e, FinMatchNo AS m, FinAthlete AS a FROM Finals WHERE FinTournament=$tid",
              1 => "SELECT TfEvent AS e, TfMatchNo AS m, TfTeam AS a FROM TeamFinals WHERE TfTournament=$tid"] as $team => $sql) {
        $rs = safe_r_SQL($sql);
        while ($r = safe_fetch($rs)) $filled[$team . '|' . $r->e][intval($r->m)] = intval($r->a);
    }
    // Mères avant filles : la prévision d'une épreuve liée dépend des byes du tour de sa mère qui l'alimente.
    $order = array_keys($events);
    usort($order, function ($a, $b) use ($events) { return $events[$a]['depth'] <=> $events[$b]['depth']; });
    foreach ($order as $key) {
        $ev = &$events[$key];
        $max = $ev['entrants'] === null ? $ev['nq'] : min($ev['nq'], $ev['entrants']);
        // Épreuve liée : sa place k reçoit le perdant (ou le gagnant) du match 2k / 2k+1 de la mère, comme
        // moveToNextPhaseLoosers() ; un bye (pas de perdant) ou un match sans personne laisse la place vide.
        $feedMatches = null;
        if ($ev['parent'] !== '' && $ev['feed'] !== null && isset($events[$ev['parent']]['tours'][$ev['feed']]['matches'])) {
            $feedMatches = [];
            foreach ($events[$ev['parent']]['tours'][$ev['feed']]['matches'] as $fm) $feedMatches[$fm['m']] = $fm;
        }
        foreach ($ev['tours'] as &$tour) {
            $known = $filled[$ev['key']] ?? [];
            $any = false;
            foreach ($tour['rows'] as $m => $row) if (!empty($known[$m])) { $any = true; break; }
            foreach ($tour['rows'] as $m => &$row) {
                if ($any) {
                    $row['empty'] = empty($known[$m]);
                } elseif ($tour['firstPhase'] && $feedMatches !== null) {
                    $fm = $feedMatches[2 * $m] ?? null;
                    $row['empty'] = !$fm || $fm['void'] || ($fm['bye'] && !$ev['winners']);
                } elseif ($tour['firstPhase']) {
                    $row['empty'] = $row['pos'] <= 0 || $row['pos'] > $max;
                } else {
                    $row['empty'] = false;
                }
            }
            unset($row);
            $tour['matches'] = [];
            foreach ($tour['rows'] as $m => $row) {
                if ($m % 2) continue;
                $a = $row['empty'];
                $b = $tour['rows'][$m + 1]['empty'] ?? true;
                $tour['matches'][] = ['m' => $m, 'bye' => $a !== $b, 'void' => $a && $b];
            }
        }
        unset($tour, $ev);
    }
}

/**
 * Disposition d'un tour à partir de sa cible de départ : cible relative et lettre de chaque ligne.
 *
 * Mêmes règles que SetTargetDb() (Final/LibFinals.php), selon la phase :
 *   1 archer/cible, simple : 2 cibles par match, sans lettre ;   2 archers/cible : 1 cible, A et B ;
 *   double match : idem, lettres A (et B) pour la vague « AB », C (et D) pour la vague « CD » ;
 *                  « ABCD » : deux matchs de l'épreuve par cible (ou paire de cibles), le 1er en A/B, le 2e en C/D.
 * Byes regroupés : les matchs réels d'abord, puis les archers qualifiés d'office, la ligne vide d'un bye n'ayant pas
 * de cible ; FINALE_BYES_NATIVE : autant par cible qu'IANSEO en accepte (2 en A/B si 2 archers par cible, sinon 1, sans
 * lettre), donc jamais de rouge dans N° de cible ; FINALE_BYES_MAX : 4 par cible (A à D). Match sans personne : pas de cible.
 *
 * @param string $wave 'AB', 'CD' ou 'ABCD' (les deux derniers seulement si la phase autorise le double match).
 * @param int $groupByes 0, FINALE_BYES_NATIVE ou FINALE_BYES_MAX.
 * @return array ['width' => cibles occupées, 'rows' => [matchNo => ['off' => int|null, 'let' => lettre, 'half' => 'AB'|'CD'|'', 'bye' => bool]]]
 */
function Finale_layout(array $tour, $wave, $groupByes)
{
    $wave = $tour['mm'] && in_array($wave, ['CD', 'ABCD'], true) ? $wave : 'AB';
    $rows = [];
    $off = 0;
    $byes = [];
    $i = 0;   // rang du match parmi ceux qui reçoivent une cible
    foreach ($tour['matches'] as $match) {
        $m = $match['m'];
        if ($match['void'] || ($match['bye'] && $groupByes)) {
            $rows[$m] = $rows[$m + 1] = ['off' => null, 'let' => '', 'half' => '', 'bye' => $match['bye']];
            if ($match['bye']) $byes[] = $tour['rows'][$m]['empty'] ? $m + 1 : $m;
            continue;
        }
        // Vague de ce match : celle du tour, ou alternée en « ABCD ».
        $w = $wave === 'ABCD' ? ($i % 2 ? 'CD' : 'AB') : $wave;
        $half = $tour['mm'] ? $w : '';
        $l1 = $tour['mm'] ? ($w === 'CD' ? 'C' : 'A') : ($tour['ath'] ? 'A' : '');
        $l2 = $tour['ath'] ? ($tour['mm'] && $w === 'CD' ? 'D' : 'B') : $l1;
        $base = $wave === 'ABCD' ? ($tour['ath'] ? intdiv($i, 2) : 2 * intdiv($i, 2)) : $off;
        if ($tour['ath']) {
            $rows[$m] = ['off' => $base, 'let' => $l1, 'half' => $half, 'bye' => $match['bye']];
            $rows[$m + 1] = ['off' => $base, 'let' => $l2, 'half' => $half, 'bye' => $match['bye']];
            $off = max($off, $base + 1);
        } else {
            $rows[$m] = ['off' => $base, 'let' => $l1, 'half' => $half, 'bye' => $match['bye']];
            $rows[$m + 1] = ['off' => $base + 1, 'let' => $l1, 'half' => $half, 'bye' => $match['bye']];
            $off = max($off, $base + 2);
        }
        $i++;
    }
    $per = intval($groupByes) === FINALE_BYES_MAX ? FINALE_BYE_PER_TARGET : ($tour['ath'] ? 2 : 1);
    foreach (array_values($byes) as $i => $m) {
        $rows[$m] = ['off' => $off + intdiv($i, $per), 'let' => $per > 1 ? 'ABCD'[$i % $per] : '', 'half' => '', 'bye' => true, 'grouped' => true];
    }
    if ($byes) $off += intdiv(count($byes) - 1, $per) + 1;
    ksort($rows);
    return ['width' => $off, 'rows' => $rows];
}

// ── Planning enregistré ──────────────────────────────────────────────────────

/** Lignes FinSchedule de la compétition : « équipe|code » => [matchNo => ligne]. */
function Finale_schedule_rows()
{
    $out = [];
    $rs = safe_r_SQL("SELECT FSEvent, FSTeamEvent, FSMatchNo, FSTarget, FSLetter, FSScheduledDate, FSScheduledTime, FSScheduledLen
        FROM FinSchedule WHERE FSTournament=" . Finale_tid());
    while ($r = safe_fetch($rs)) {
        $date = (string) $r->FSScheduledDate;
        $out[intval($r->FSTeamEvent) . '|' . $r->FSEvent][intval($r->FSMatchNo)] = [
            't' => (string) $r->FSTarget, 'l' => (string) $r->FSLetter,
            'd' => ($date !== '' && $date !== '0000-00-00') ? $date : '',
            'h' => $r->FSScheduledTime ? substr($r->FSScheduledTime, 0, 5) : '',
            'len' => intval($r->FSScheduledLen),
        ];
    }
    return $out;
}

function Finale_warmups()
{
    $out = [];
    $rs = safe_r_SQL("SELECT FwEvent, FwTeamEvent, FwDay, FwTime, FwDuration, FwMatchTime, FwTargets, FwOptions
        FROM FinWarmup WHERE FwTournament=" . Finale_tid() . " ORDER BY FwDay, FwTime");
    while ($r = safe_fetch($rs)) {
        $out[] = ['ev' => intval($r->FwTeamEvent) . '|' . $r->FwEvent, 'day' => (string) $r->FwDay, 'time' => substr($r->FwTime, 0, 5),
                  'dur' => intval($r->FwDuration), 'match' => substr($r->FwMatchTime, 0, 5), 'targets' => (string) $r->FwTargets,
                  'options' => (string) $r->FwOptions];
    }
    return $out;
}

/**
 * Où est placé un tour d'après FinSchedule ?
 *
 * @return array|null null si aucune ligne n'a de date ni de cible ; sinon day, time, len, start, wave et
 *                    'regular' (vrai si les lignes sont exactement celles que le module écrirait).
 */
function Finale_tour_place(array $tour, array $rows, $groupByes)
{
    $mine = [];
    foreach ($tour['rows'] as $m => $_) if (isset($rows[$m])) $mine[$m] = $rows[$m];
    $dated = array_filter($mine, function ($r) { return $r['d'] !== '' || $r['t'] !== ''; });
    if (!$dated) return null;
    $times = array_unique(array_map(function ($r) { return $r['d'] . ' ' . $r['h']; }, $dated));
    $first = reset($dated);
    $targets = array_filter(array_map(function ($r) { return intval($r['t']); }, $dated));
    $start = $targets ? min($targets) : 0;
    $ab = $cd = false;
    foreach ($dated as $r) {
        if (preg_match('/[0-9][AB]$/', $r['l'])) $ab = true;
        if (preg_match('/[0-9][CD]$/', $r['l'])) $cd = true;
    }
    $wave = $cd ? ($ab && $tour['mm'] ? 'ABCD' : 'CD') : 'AB';
    $place = ['day' => $first['d'], 'time' => $first['h'], 'len' => $first['len'], 'start' => $start, 'wave' => $wave, 'regular' => false];
    if (count($times) === 1 && $start > 0) {
        $expect = Finale_tour_target_rows($tour, $start, $wave, $groupByes);
        $same = true;
        foreach ($expect as $m => $e) {
            $have = $mine[$m] ?? ['t' => '', 'l' => ''];
            // Numéros comparés sans les zéros de tête : les anciennes versions d'IANSEO écrivaient « 001A ».
            if (intval($have['t']) !== intval($e['t']) || ltrim($have['l'], '0123456789') !== ltrim($e['l'], '0123456789')) { $same = false; break; }
        }
        $place['regular'] = $same;
    }
    return $place;
}

/** Cible et lettre (format FinSchedule) de chaque ligne d'un tour placé à partir de $start. */
function Finale_tour_target_rows(array $tour, $start, $wave, $groupByes)
{
    $lay = Finale_layout($tour, $wave, $groupByes);
    $out = [];
    foreach ($tour['rows'] as $m => $_) {
        $r = $lay['rows'][$m] ?? ['off' => null, 'let' => ''];
        if ($r['off'] === null || !$start) {
            $out[$m] = ['t' => '', 'l' => ''];
        } else {
            $t = str_pad((string) ($start + $r['off']), TargetNoPadding, '0', STR_PAD_LEFT);
            $out[$m] = ['t' => $t, 'l' => $t . $r['let']];
        }
    }
    return $out;
}

/** Empreinte de l'état lu (planning, échauffements, réglages des épreuves) : détecte un changement fait ailleurs. */
function Finale_state_hash()
{
    $tid = Finale_tid();
    $parts = [];
    foreach (["SELECT FSEvent, FSTeamEvent, FSMatchNo, FSTarget, FSLetter, FSScheduledDate, FSScheduledTime, FSScheduledLen FROM FinSchedule WHERE FSTournament=$tid ORDER BY FSTeamEvent, FSEvent, FSMatchNo",
              "SELECT FwEvent, FwTeamEvent, FwDay, FwTime, FwDuration, FwMatchTime, FwTargets FROM FinWarmup WHERE FwTournament=$tid ORDER BY FwTeamEvent, FwEvent, FwDay, FwMatchTime, FwTime",
              "SELECT EvCode, EvTeamEvent, EvFinalFirstPhase, EvNumQualified, EvFinalAthTarget, EvMatchMultipleMatches, EvElimType, EvDistance FROM Events WHERE EvTournament=$tid ORDER BY EvTeamEvent, EvCode"] as $sql) {
        $rs = safe_r_SQL($sql);
        while ($r = safe_fetch($rs)) $parts[] = implode('|', (array) $r);
    }
    return sha1(implode("\n", $parts));
}

/**
 * Tout ce dont la page Planning a besoin.
 */
function Finale_load()
{
    $s = Finale_settings();
    $rows = Finale_schedule_rows();
    $events = [];
    $tours = [];
    foreach (Finale_events() as $key => $ev) {
        $events[] = [
            'key' => $key, 'code' => $ev['code'], 'team' => $ev['team'], 'name' => $ev['name'], 'dist' => $ev['dist'],
            'size' => $ev['size'], 'face' => $ev['face'], 'entrants' => $ev['entrants'], 'nq' => $ev['nq'],
            'managed' => $ev['managed'],
            'parent' => $ev['parent'], 'feed' => $ev['feed'], 'winners' => $ev['winners'], 'family' => $ev['family'], 'depth' => $ev['depth'],
            'feedLabel' => $ev['parent'] !== '' && $ev['feed'] !== null ? Finale_phase_label(Finale_events()[$ev['parent']]['first'], $ev['feed']) : '',
            'summary' => Finale_event_summary($ev),
        ];
        foreach ($ev['tours'] as $ph => $tour) {
            $place = Finale_tour_place($tour, $rows[$key] ?? [], $s['group_byes']);
            $n = 0;
            $byes = 0;
            foreach ($tour['matches'] as $mt) {
                if ($mt['void']) continue;
                $n++;
                if ($mt['bye']) $byes++;
            }
            $tours[] = [
                'key' => $tour['key'], 'ev' => $key, 'phase' => $ph, 'label' => $tour['label'], 'level' => $tour['level'],
                // Nom court pour les cases étroites de la grille.
                'short' => $ph === 0 ? 'Or' : ($ph === 1 ? 'Br.' : $tour['label']),
                'ath' => $tour['ath'], 'mm' => $tour['mm'], 'matches' => $n, 'byes' => $byes,
                'managed' => $ev['managed'],
                'layout' => $tour['mm']
                    ? ['AB' => Finale_layout($tour, 'AB', $s['group_byes']), 'CD' => Finale_layout($tour, 'CD', $s['group_byes']), 'ABCD' => Finale_layout($tour, 'ABCD', $s['group_byes'])]
                    : ['AB' => Finale_layout($tour, 'AB', $s['group_byes'])],
                'place' => $place,
            ];
        }
    }
    $t = Finale_tournament();
    $days = [];
    for ($d = strtotime($t['from']); $d && $d <= strtotime($t['to']); $d += 86400) $days[] = date('Y-m-d', $d);
    return [
        'tournament' => $t, 'scope' => Finale_scope(), 'locked' => Finale_locked(),
        'settings' => $s, 'warmMinutes' => Finale_warm_minutes($s),
        'days' => $days ?: [date('Y-m-d')],
        'events' => $events, 'tours' => $tours, 'warmups' => Finale_warmups(),
        'hash' => Finale_state_hash(),
        'undo' => Finale_undo_info(),
    ];
}

// ── Contrôle des conflits (règle native getRedTargets) ───────────────────────

/**
 * Cibles en conflit dans un planning complet (lignes FinSchedule simulées).
 *
 * Même règle que getRedTargets() (Final/LibFinals.php) : par date, heure et cible, une seule épreuve au plus
 * (Ath4Tgt+1)×(Match4Tgt+1) lignes ; plusieurs épreuves seulement si toutes autorisent le double match, chacune
 * au plus 1 ligne (ou 2 en A/B). Une cible qui ne porte que des byes regroupés par le module est acceptée.
 *
 * @param array $sched « équipe|code » => [matchNo => ['t','d','h']] ; $byeRows « équipe|code|matchNo » => vrai.
 * @return array Liste de messages.
 */
function Finale_conflicts(array $sched, array $byeRows)
{
    $events = Finale_events();
    $tourOf = [];
    foreach ($events as $key => $ev) foreach ($ev['tours'] as $tour) foreach ($tour['rows'] as $m => $_) $tourOf[$key][$m] = $tour;
    $groups = [];
    foreach ($sched as $key => $rows) {
        foreach ($rows as $m => $r) {
            if (intval($r['t']) <= 0 || !isset($tourOf[$key][$m])) continue;
            $g = $r['d'] . ' ' . $r['h'] . ' ' . intval($r['t']);
            $groups[$g][$key][] = $m;
        }
    }
    $msgs = [];
    foreach ($groups as $g => $byEvent) {
        [$d, $h, $t] = explode(' ', $g);
        $allBye = true;
        foreach ($byEvent as $key => $ms) foreach ($ms as $m) if (empty($byeRows[$key . '|' . $m])) $allBye = false;
        if ($allBye) continue;
        $bad = false;
        if (count($byEvent) > 1) {
            foreach ($byEvent as $key => $ms) {
                $tour = $tourOf[$key][$ms[0]];
                if (!$tour['mm'] || count($ms) > ($tour['ath'] ? 2 : 1)) $bad = true;
            }
        } else {
            $key = key($byEvent);
            $ms = current($byEvent);
            $tour = $tourOf[$key][$ms[0]];
            $bad = count($ms) > ($tour['ath'] + 1) * ($tour['mm'] + 1);
        }
        if ($bad) {
            $names = array_map(function ($k) use ($events) { return $events[$k]['code']; }, array_keys($byEvent));
            $msgs[] = 'Cible ' . $t . ' le ' . Finale_date_fr($d) . ' à ' . $h . ' : trop d\'archers (' . implode(', ', $names) . ').';
        }
    }
    return $msgs;
}

function Finale_date_fr($d)
{
    $t = strtotime($d);
    return $t ? date('d/m/Y', $t) : $d;
}

// ── Écriture ─────────────────────────────────────────────────────────────────

/**
 * Applique un planning : un placement par tour modifié.
 *
 * @param array $changes Liste de ['tour' => clé, 'day' => AAAA-MM-JJ|'' , 'time' => HH:MM|'', 'start' => cible|0, 'wave' => 'AB'|'CD']
 *                       (day vide ou start 0 = tour retiré du planning).
 * @param string $hash   Empreinte lue à l'ouverture de la page.
 * @return array ['ok' => bool, 'msg' => texte]
 */
function Finale_apply(array $changes, $hash)
{
    $s = Finale_settings();
    $t = Finale_tournament();
    if (!hash_equals(Finale_state_hash(), (string) $hash)) {
        return ['ok' => false, 'msg' => 'Le planning a changé depuis l\'ouverture de la page (modifié dans IANSEO ou sur un autre poste) : rechargez la page.'];
    }
    $events = Finale_events();
    $toursByKey = [];
    foreach ($events as $key => $ev) foreach ($ev['tours'] as $tour) $toursByKey[$tour['key']] = $tour;

    // 1. Contrôle de chaque placement et calcul des lignes.
    $sched = Finale_schedule_rows();
    $before = $sched;
    $writes = [];      // « équipe|code » => [matchNo => ['t','l','d','h','len']]
    $moves = [];       // tours déplacés, pour leurs échauffements : ev, oldDay, oldTime, day, time, dt (décalage de cibles)
    $summary = [];
    foreach ($changes as $c) {
        $key = (string) ($c['tour'] ?? '');
        if (!isset($toursByKey[$key])) return ['ok' => false, 'msg' => 'Tour inconnu : ' . $key . '. Rechargez la page.'];
        $tour = $toursByKey[$key];
        $ev = $events[$tour['ev']];
        if (!$ev['managed']) return ['ok' => false, 'msg' => $ev['code'] . ' : épreuve en poules ou round robin, gérée par les écrans d\'IANSEO.'];
        $day = (string) ($c['day'] ?? '');
        $time = (string) ($c['time'] ?? '');
        $start = intval($c['start'] ?? 0);
        $wave = $tour['mm'] && in_array($c['wave'] ?? '', ['CD', 'ABCD'], true) ? $c['wave'] : 'AB';
        $remove = $day === '' || $start <= 0;
        if (!$remove) {
            if ($day < $t['from'] || $day > $t['to']) return ['ok' => false, 'msg' => $ev['code'] . ' ' . $tour['label'] . ' : le ' . Finale_date_fr($day) . ' est hors des dates de la compétition.'];
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) return ['ok' => false, 'msg' => $ev['code'] . ' ' . $tour['label'] . ' : heure invalide.'];
            $lay = Finale_layout($tour, $wave, $s['group_byes']);
            if ($start < $s['tgt_first'] || $start + $lay['width'] - 1 > $s['tgt_last']) {
                return ['ok' => false, 'msg' => $ev['code'] . ' ' . $tour['label'] . ' : cibles ' . $start . '–' . ($start + $lay['width'] - 1) . ' hors des cibles des finales (' . $s['tgt_first'] . '–' . $s['tgt_last'] . ').'];
            }
        }
        $old = Finale_tour_place($tour, $sched[$tour['ev']] ?? [], $s['group_byes']);
        $targetRows = Finale_tour_target_rows($tour, $remove ? 0 : $start, $wave, $s['group_byes']);
        // Durée : IANSEO est maître. Chaque match garde la sienne ; sans durée, celle du tour, sinon le réglage
        // (= durée la plus fréquente dans IANSEO, Finale_settings()).
        $tourLen = 0;
        foreach ($tour['rows'] as $m => $_) if (($before[$tour['ev']][$m]['len'] ?? 0) > 0) { $tourLen = $before[$tour['ev']][$m]['len']; break; }
        foreach ($targetRows as $m => $tr) {
            $len = ($before[$tour['ev']][$m]['len'] ?? 0) ?: ($tourLen ?: $s['match_len']);
            $row = $remove ? ['t' => '', 'l' => '', 'd' => '', 'h' => '', 'len' => 0]
                           : ['t' => $tr['t'], 'l' => $tr['l'], 'd' => $day, 'h' => $time, 'len' => $len];
            $writes[$tour['ev']][$m] = $row;
            $sched[$tour['ev']][$m] = $row;
        }
        if ($old && $old['day'] !== '' && $old['time'] !== '' && !$remove
            && ($old['day'] !== $day || $old['time'] !== $time || ($old['start'] > 0 && $old['start'] !== $start))) {
            $moves[] = ['ev' => $tour['ev'], 'oldDay' => $old['day'], 'oldTime' => $old['time'], 'day' => $day, 'time' => $time,
                        'dt' => $old['start'] > 0 ? $start - $old['start'] : 0];
        }
        $summary[] = $ev['code'] . ' ' . $tour['label'] . ($remove ? ' retiré' : ' : ' . Finale_date_fr($day) . ' ' . $time . ', cibles ' . $start . '–' . ($start + Finale_layout($tour, $wave, $s['group_byes'])['width'] - 1));
    }
    if (!$writes) return ['ok' => true, 'msg' => 'Aucune modification à appliquer.'];

    // 2. Conflits sur le planning complet, avec la règle native.
    $byeRows = [];
    // Seul le regroupement à 4 dépasse la règle native : ces cibles de byes sont acceptées.
    if ($s['group_byes'] === FINALE_BYES_MAX) {
        foreach ($toursByKey as $tour) {
            foreach (Finale_layout($tour, 'AB', FINALE_BYES_MAX)['rows'] as $m => $r) if (!empty($r['grouped'])) $byeRows[$tour['ev'] . '|' . $m] = true;
        }
    }
    // Seuls les conflits créés par ces changements bloquent : ceux déjà saisis dans IANSEO restent signalés ailleurs.
    $conflicts = array_values(array_diff(Finale_conflicts($sched, $byeRows), Finale_conflicts($before, $byeRows)));
    if ($conflicts) return ['ok' => false, 'msg' => 'Conflits de cibles : ' . implode(' ', array_slice($conflicts, 0, 5))];

    // 3. Sauvegarde pour annulation, écriture en une transaction, échauffements, journal.
    $snapshot = ['FinSchedule' => Finale_snapshot_schedule(), 'FinWarmup' => Finale_warmups()];
    $tid = Finale_tid();
    safe_w_BeginTransaction();
    try {
        foreach ($writes as $evKey => $rowsW) {
            [$team, $code] = explode('|', $evKey, 2);
            foreach ($rowsW as $m => $r) {
                safe_w_SQL("INSERT INTO FinSchedule (FSEvent, FSTeamEvent, FSMatchNo, FSTournament, FSTarget, FSLetter, FSScheduledDate, FSScheduledTime, FSScheduledLen)
                    VALUES (" . StrSafe_DB($code) . ", " . intval($team) . ", " . intval($m) . ", $tid, " . StrSafe_DB($r['t']) . ", " . StrSafe_DB($r['l']) . ",
                        " . StrSafe_DB($r['d'] !== '' ? $r['d'] : '0000-00-00') . ", " . ($r['h'] !== '' ? StrSafe_DB($r['h'] . ':00') : 'NULL') . ", " . intval($r['len']) . ")
                    ON DUPLICATE KEY UPDATE FSTarget=VALUES(FSTarget), FSLetter=VALUES(FSLetter), FSScheduledDate=VALUES(FSScheduledDate),
                        FSScheduledTime=VALUES(FSScheduledTime), FSScheduledLen=VALUES(FSScheduledLen)");
            }
        }
        Finale_warmups_follow($moves);
        // Seulement les épreuves modifiées par cet enregistrement : une épreuve non touchée garde ses échauffements tels quels.
        if ($s['warm_auto']) Finale_warmups_ensure($sched, $s, array_keys($writes));
        // Tour retiré (ou épreuve entière) : son échauffement n'a plus de match, il ne doit pas rester dans IANSEO.
        Finale_warmups_drop_orphans($sched, array_keys($writes), true);
        safe_w_Commit();
    } catch (Throwable $e) {
        safe_w_Rollback();
        return ['ok' => false, 'msg' => 'Écriture interrompue, rien n\'a été modifié : ' . $e->getMessage()];
    }
    setModuleParameter(FINALE_MODULE, 'Undo', ['at' => date('Y-m-d H:i:s'), 'user' => Finale_user(), 'n' => count($changes),
        'snapshot' => $snapshot, 'hash' => Finale_state_hash()]);
    Finale_log('Application', count($changes) . ' tour(s) : ' . implode(' ; ', $summary));
    return ['ok' => true, 'msg' => count($changes) . ' tour(s) enregistré(s) dans le planning d\'IANSEO.'];
}

/** Planning complet, pour l'annulation. */
function Finale_snapshot_schedule()
{
    $out = [];
    $rs = safe_r_SQL("SELECT FSEvent, FSTeamEvent, FSMatchNo, FSTarget, FSLetter, FSScheduledDate, FSScheduledTime, FSScheduledLen
        FROM FinSchedule WHERE FSTournament=" . Finale_tid());
    while ($r = safe_fetch($rs)) $out[] = (array) $r;
    return $out;
}

/**
 * Des tours ont bougé : l'échauffement rattaché à chacun (même épreuve, même jour, heure du match = ancienne heure
 * du tour) le suit, avec le même décalage d'heure et de cibles.
 *
 * Tous les échauffements concernés sont lus avant d'en modifier un : quand toute une épreuve se décale d'un créneau,
 * la 1/2 prend l'ancienne heure de la 1/4, et un échauffement ne doit pas être déplacé deux fois.
 *
 * @param array $moves [['ev' => « équipe|code », 'oldDay', 'oldTime', 'day', 'time', 'dt' => décalage de cibles], …]
 */
function Finale_warmups_follow(array $moves)
{
    $tid = Finale_tid();
    $found = [];
    foreach ($moves as $mv) {
        [$team, $code] = explode('|', $mv['ev'], 2);
        $rs = safe_r_SQL("SELECT FwEvent, FwTeamEvent, FwDay, FwTime, FwDuration, FwMatchTime, FwTargets, FwOptions FROM FinWarmup
            WHERE FwTournament=$tid AND FwTeamEvent=" . intval($team) . " AND FwEvent=" . StrSafe_DB($code) . "
            AND FwDay=" . StrSafe_DB($mv['oldDay']) . " AND FwMatchTime=" . StrSafe_DB($mv['oldTime'] . ':00'));
        while ($r = safe_fetch($rs)) $found[] = [$r, $mv];
    }
    foreach ($found as [$r, $mv]) {
        safe_w_SQL("DELETE FROM FinWarmup WHERE FwTournament=$tid AND FwTeamEvent=" . intval($r->FwTeamEvent) . " AND FwEvent=" . StrSafe_DB($r->FwEvent) . "
            AND FwDay=" . StrSafe_DB($r->FwDay) . " AND FwMatchTime=" . StrSafe_DB($r->FwMatchTime) . " AND FwTime=" . StrSafe_DB($r->FwTime));
    }
    foreach ($found as [$r, $mv]) {
        $delta = strtotime($mv['day'] . ' ' . $mv['time']) - strtotime($mv['oldDay'] . ' ' . $mv['oldTime']);
        $start = date('H:i:s', strtotime($r->FwDay . ' ' . $r->FwTime) + $delta);
        safe_w_SQL("INSERT IGNORE INTO FinWarmup (FwTournament, FwEvent, FwTeamEvent, FwDay, FwTime, FwDuration, FwMatchTime, FwTargets, FwOptions)
            VALUES ($tid, " . StrSafe_DB($r->FwEvent) . ", " . intval($r->FwTeamEvent) . ", " . StrSafe_DB($mv['day']) . ", " . StrSafe_DB($start) . ",
                " . intval($r->FwDuration) . ", " . StrSafe_DB($mv['time'] . ':00') . ", " . StrSafe_DB(Finale_shift_targets($r->FwTargets, $mv['dt'])) . ",
                " . StrSafe_DB($r->FwOptions) . ")");
    }
}

/** Cibles d'un échauffement (« 3-10 », « 5 », « 1-2, 7-8 ») décalées de $dt. Fonction pure. */
/**
 * Échauffements orphelins : rattachés (jour, heure du match) à un créneau où l'épreuve n'a plus aucun match.
 *
 * @param array $sched    Planning (Finale_schedule_rows(), ou simulé pendant un enregistrement).
 * @param array|null $only Épreuves concernées (« équipe|code ») ; null = toutes.
 * @param bool $inTransaction Lire par la connexion d'écriture (pendant un enregistrement, la connexion de lecture
 *                            d'IANSEO ne voit pas encore les échauffements déplacés).
 * @return array Échauffements supprimés : [['ev', 'day', 'time', 'match'], …]
 */
function Finale_warmups_drop_orphans(array $sched, $only, $inTransaction)
{
    $tid = Finale_tid();
    $sql = "SELECT FwEvent, FwTeamEvent, FwDay, FwTime, FwMatchTime FROM FinWarmup WHERE FwTournament=$tid";
    $rs = $inTransaction ? safe_w_SQL($sql) : safe_r_SQL($sql);
    $orphans = [];
    while ($r = safe_fetch($rs)) {
        $key = intval($r->FwTeamEvent) . '|' . $r->FwEvent;
        if ($only !== null && !in_array($key, $only, true)) continue;
        $match = substr($r->FwMatchTime, 0, 5);
        $alive = false;
        foreach ($sched[$key] ?? [] as $row) if ($row['d'] === $r->FwDay && $row['h'] === $match) { $alive = true; break; }
        if (!$alive) $orphans[] = $r;
    }
    $out = [];
    foreach ($orphans as $r) {
        safe_w_SQL("DELETE FROM FinWarmup WHERE FwTournament=$tid AND FwTeamEvent=" . intval($r->FwTeamEvent) . " AND FwEvent=" . StrSafe_DB($r->FwEvent) . "
            AND FwDay=" . StrSafe_DB($r->FwDay) . " AND FwMatchTime=" . StrSafe_DB($r->FwMatchTime) . " AND FwTime=" . StrSafe_DB($r->FwTime));
        $out[] = ['ev' => intval($r->FwTeamEvent) . '|' . $r->FwEvent, 'day' => $r->FwDay, 'time' => substr($r->FwTime, 0, 5), 'match' => substr($r->FwMatchTime, 0, 5)];
    }
    return $out;
}

/**
 * Chaque jour planifié (FinSchedule) : jour => ['first' => 1er match HH:MM, 'last' => dernier match, 'matches' => n,
 * 'start' => début des phases finales]. Le début des phases finales est celui de l'échauffement de la première phase
 * (le plus tôt du jour dans FinWarmup) ; sans échauffement : 1er match moins la durée d'échauffement des réglages.
 */
function Finale_day_starts()
{
    $tid = Finale_tid();
    $warm = [];
    $rs = safe_r_SQL("SELECT FwDay AS d, LEFT(MIN(FwTime), 5) AS t FROM FinWarmup WHERE FwTournament=$tid GROUP BY FwDay");
    while ($r = safe_fetch($rs)) $warm[$r->d] = $r->t;
    $wm = Finale_warm_minutes(Finale_settings());
    $out = [];
    $rs = safe_r_SQL("SELECT FSScheduledDate AS d, LEFT(MIN(FSScheduledTime), 5) AS f, LEFT(MAX(FSScheduledTime), 5) AS l, COUNT(*) AS n
        FROM FinSchedule WHERE FSTournament=$tid AND FSScheduledDate>'2000-01-01' AND FSScheduledTime IS NOT NULL
        GROUP BY FSScheduledDate ORDER BY FSScheduledDate");
    while ($r = safe_fetch($rs)) {
        $start = isset($warm[$r->d]) && $warm[$r->d] < $r->f ? $warm[$r->d] : Finale_hhmm(max(0, Finale_minutes($r->f) - $wm));
        $out[$r->d] = ['first' => $r->f, 'last' => $r->l, 'matches' => intdiv(intval($r->n) + 1, 2), 'start' => $start];
    }
    return $out;
}

/**
 * Décale toutes les heures d'un ou plusieurs jours (Réglages › premier créneau) : matchs (FSScheduledTime) et
 * échauffements (FwTime, FwMatchTime). Les cibles ne bougent pas : un planning saisi à la main dans IANSEO reste tel
 * quel, seul l'horaire avance ou recule. Une transaction, sauvegarde pour annulation, journal.
 *
 * @param array $shifts [['day' => AAAA-MM-JJ, 'delta' => minutes], …]
 * @param string $hash  Empreinte lue à l'ouverture de la page.
 */
function Finale_shift_days(array $shifts, $hash)
{
    if (!hash_equals(Finale_state_hash(), (string) $hash)) {
        return ['ok' => false, 'msg' => 'Le planning a changé depuis l\'ouverture de la page (modifié dans IANSEO ou sur un autre poste) : rechargez la page.'];
    }
    $t = Finale_tournament();
    $starts = Finale_day_starts();
    $tid = Finale_tid();
    $todo = [];
    foreach ($shifts as $sh) {
        $day = (string) ($sh['day'] ?? '');
        $delta = intval($sh['delta'] ?? 0);
        if (!$delta) continue;
        if (!isset($starts[$day]) || $day < $t['from'] || $day > $t['to']) return ['ok' => false, 'msg' => 'Jour inconnu : ' . $day . '.'];
        if (abs($delta) > 720) return ['ok' => false, 'msg' => 'Décalage trop grand (plus de 12 h).'];
        // Le jour doit rester dans la journée, échauffements compris.
        $rs = safe_r_SQL("SELECT LEFT(MIN(FwTime), 5) AS f FROM FinWarmup WHERE FwTournament=$tid AND FwDay=" . StrSafe_DB($day));
        $wf = ($r = safe_fetch($rs)) && $r->f ? $r->f : $starts[$day]['first'];
        $min = min(Finale_minutes($starts[$day]['first']), Finale_minutes($wf));
        if ($min + $delta < 0 || Finale_minutes($starts[$day]['last']) + $delta > 23 * 60 + 59) {
            return ['ok' => false, 'msg' => Finale_date_fr($day) . ' : le décalage ferait sortir des matchs ou des échauffements de la journée.'];
        }
        $todo[$day] = $delta;
    }
    if (!$todo) return ['ok' => true, 'msg' => 'Aucun jour à décaler.'];

    $snapshot = ['FinSchedule' => Finale_snapshot_schedule(), 'FinWarmup' => Finale_warmups()];
    safe_w_BeginTransaction();
    try {
        foreach ($todo as $day => $delta) {
            safe_w_SQL("UPDATE FinSchedule SET FSScheduledTime=ADDTIME(FSScheduledTime, SEC_TO_TIME(" . ($delta * 60) . "))
                WHERE FSTournament=$tid AND FSScheduledDate=" . StrSafe_DB($day) . " AND FSScheduledTime IS NOT NULL");
            // Échauffements : lus, supprimés puis réécrits décalés (leur clé contient les heures : pas de collision en cours de route).
            $rows = [];
            $rs = safe_w_SQL("SELECT FwEvent, FwTeamEvent, FwTime, FwDuration, FwMatchTime, FwTargets, FwOptions FROM FinWarmup WHERE FwTournament=$tid AND FwDay=" . StrSafe_DB($day));
            while ($r = safe_fetch($rs)) $rows[] = $r;
            safe_w_SQL("DELETE FROM FinWarmup WHERE FwTournament=$tid AND FwDay=" . StrSafe_DB($day));
            foreach ($rows as $r) {
                $time = Finale_hhmm(Finale_minutes(substr($r->FwTime, 0, 5)) + $delta) . ':00';
                $match = Finale_hhmm(Finale_minutes(substr($r->FwMatchTime, 0, 5)) + $delta) . ':00';
                safe_w_SQL("INSERT IGNORE INTO FinWarmup (FwTournament, FwEvent, FwTeamEvent, FwDay, FwTime, FwDuration, FwMatchTime, FwTargets, FwOptions)
                    VALUES ($tid, " . StrSafe_DB($r->FwEvent) . ", " . intval($r->FwTeamEvent) . ", " . StrSafe_DB($day) . ", " . StrSafe_DB($time) . ",
                        " . intval($r->FwDuration) . ", " . StrSafe_DB($match) . ", " . StrSafe_DB($r->FwTargets) . ", " . StrSafe_DB($r->FwOptions) . ")");
            }
        }
        safe_w_Commit();
    } catch (Throwable $e) {
        safe_w_Rollback();
        return ['ok' => false, 'msg' => 'Décalage interrompu, rien n\'a été modifié : ' . $e->getMessage()];
    }
    $list = [];
    foreach ($todo as $day => $delta) $list[] = Finale_date_fr($day) . ' ' . ($delta > 0 ? '+' : '−') . abs($delta) . ' min';
    setModuleParameter(FINALE_MODULE, 'Undo', ['at' => date('Y-m-d H:i:s'), 'user' => Finale_user(), 'n' => 0,
        'label' => 'horaires décalés (' . implode(', ', $list) . ')', 'snapshot' => $snapshot, 'hash' => Finale_state_hash()]);
    Finale_log('Décalage des horaires', implode(' ; ', $list));
    return ['ok' => true, 'msg' => 'Horaires décalés : ' . implode(', ', $list) . '. Matchs et échauffements ont suivi ; les cibles n\'ont pas changé.'];
}

function Finale_minutes($hhmm)
{
    $p = explode(':', (string) $hhmm);
    return intval($p[0]) * 60 + intval($p[1] ?? 0);
}

function Finale_hhmm($minutes)
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

/**
 * Supprime tous les échauffements orphelins de la compétition (bouton de la page Contrôles), en une transaction,
 * avec sauvegarde pour « Annuler cette application » et ligne de journal.
 */
function Finale_clean_orphan_warmups()
{
    $snapshot = ['FinSchedule' => Finale_snapshot_schedule(), 'FinWarmup' => Finale_warmups()];
    safe_w_BeginTransaction();
    try {
        $gone = Finale_warmups_drop_orphans(Finale_schedule_rows(), null, true);
        safe_w_Commit();
    } catch (Throwable $e) {
        safe_w_Rollback();
        return ['ok' => false, 'msg' => 'Suppression interrompue, rien n\'a été modifié : ' . $e->getMessage()];
    }
    if (!$gone) return ['ok' => true, 'msg' => 'Aucun échauffement orphelin.'];
    $list = array_map(function ($w) { return explode('|', $w['ev'])[1] . ' ' . Finale_date_fr($w['day']) . ' ' . $w['time']; }, $gone);
    setModuleParameter(FINALE_MODULE, 'Undo', ['at' => date('Y-m-d H:i:s'), 'user' => Finale_user(), 'n' => 0,
        'label' => count($gone) . ' échauffement(s) orphelin(s) supprimé(s)',
        'snapshot' => $snapshot, 'hash' => Finale_state_hash()]);
    Finale_log('Échauffements orphelins', count($gone) . ' supprimé(s) : ' . implode(' ; ', $list));
    return ['ok' => true, 'msg' => count($gone) . ' échauffement(s) orphelin(s) supprimé(s) : ' . implode(', ', $list) . '.'];
}

/**
 * Échauffements du premier match d'une épreuve dont l'horaire ou la durée diffère des réglages (souvent saisis dans
 * IANSEO : Finales › Échauffement). Épreuves liées exclues (elles n'en ont pas), échauffements des tours suivants
 * aussi : le module n'en crée pas.
 *
 * @return array Liste de ['id' => clé, 'code', 'team', 'day', 'time', 'dur', 'match', 'targets', 'options', 'new', 'min'].
 */
function Finale_warmup_gaps()
{
    $min = Finale_warm_minutes(Finale_settings());
    if ($min <= 0) return [];
    $events = Finale_events();
    $sched = Finale_schedule_rows();
    $first = [];
    foreach ($sched as $key => $rows) {
        foreach ($rows as $r) {
            if ($r['d'] === '' || $r['h'] === '') continue;
            $k = $r['d'] . ' ' . $r['h'];
            if (!isset($first[$key]) || $k < $first[$key]) $first[$key] = $k;
        }
    }
    $out = [];
    foreach (Finale_warmups() as $w) {
        $ev = $events[$w['ev']] ?? null;
        if (!$ev || !$ev['managed'] || $ev['parent'] !== '') continue;
        if (($first[$w['ev']] ?? '') !== $w['day'] . ' ' . $w['match']) continue;
        $start = Finale_minutes($w['match']) - $min;
        if ($start < 0) continue;
        $new = Finale_hhmm($start);
        if ($new === $w['time'] && $w['dur'] === $min) continue;
        $out[] = ['id' => $w['ev'] . '|' . $w['day'] . '|' . $w['time'] . '|' . $w['match'], 'code' => $ev['code'], 'team' => $ev['team'],
                  'day' => $w['day'], 'time' => $w['time'], 'dur' => $w['dur'], 'match' => $w['match'], 'targets' => $w['targets'],
                  'options' => $w['options'], 'new' => $new, 'min' => $min];
    }
    return $out;
}

/**
 * Recale sur les réglages les échauffements choisis parmi Finale_warmup_gaps() : début = 1er match − durée réglée,
 * durée = volées × minutes. Cibles et commentaire inchangés. Une transaction, sauvegarde pour annulation, journal.
 *
 * @param array  $ids  Clés « équipe|code|jour|heure|match » cochées sur la page Contrôles.
 * @param string $hash Empreinte lue à l'ouverture de la page.
 */
function Finale_warmups_realign(array $ids, $hash)
{
    if (!hash_equals(Finale_state_hash(), (string) $hash)) {
        return ['ok' => false, 'msg' => 'Le planning a changé depuis l\'ouverture de la page (modifié dans IANSEO ou sur un autre poste) : rechargez la page.'];
    }
    $ids = array_map('strval', $ids);
    $todo = array_values(array_filter(Finale_warmup_gaps(), function ($g) use ($ids) { return in_array($g['id'], $ids, true); }));
    if (!$todo) return ['ok' => true, 'msg' => 'Aucun échauffement à recaler.'];

    $tid = Finale_tid();
    $snapshot = ['FinSchedule' => Finale_snapshot_schedule(), 'FinWarmup' => Finale_warmups()];
    safe_w_BeginTransaction();
    try {
        foreach ($todo as $g) {
            safe_w_SQL("UPDATE FinWarmup SET FwTime=" . StrSafe_DB($g['new'] . ':00') . ", FwDuration=" . intval($g['min']) . "
                WHERE FwTournament=$tid AND FwTeamEvent=" . intval($g['team']) . " AND FwEvent=" . StrSafe_DB($g['code']) . "
                AND FwDay=" . StrSafe_DB($g['day']) . " AND FwTime=" . StrSafe_DB($g['time'] . ':00') . " AND FwMatchTime=" . StrSafe_DB($g['match'] . ':00'));
        }
        safe_w_Commit();
    } catch (Throwable $e) {
        safe_w_Rollback();
        return ['ok' => false, 'msg' => 'Recalage interrompu, rien n\'a été modifié : ' . $e->getMessage()];
    }
    $list = array_map(function ($g) { return $g['code'] . ' ' . Finale_date_fr($g['day']) . ' ' . $g['time'] . ' → ' . $g['new']; }, $todo);
    setModuleParameter(FINALE_MODULE, 'Undo', ['at' => date('Y-m-d H:i:s'), 'user' => Finale_user(), 'n' => 0,
        'label' => count($todo) . ' échauffement(s) recalé(s) sur les réglages',
        'snapshot' => $snapshot, 'hash' => Finale_state_hash()]);
    Finale_log('Échauffements recalés', implode(' ; ', $list) . ' (' . $todo[0]['min'] . ' min)');
    return ['ok' => true, 'msg' => count($todo) . ' échauffement(s) recalé(s) : ' . implode(', ', $list) . '.'];
}

function Finale_shift_targets($targets, $dt)
{
    if (!$dt) return (string) $targets;
    return preg_replace_callback('/\d+/', function ($m) use ($dt) { return (string) max(1, intval($m[0]) + $dt); }, (string) $targets);
}

/**
 * Échauffement avant le premier match de chaque épreuve modifiée ($only) : créé s'il n'en a aucun à ce créneau.
 * Durée = volées × minutes par volée (réglages) ; cibles = celles du premier tour (« 3-10 »).
 * Un échauffement existant (créé ici ou dans IANSEO) n'est pas modifié ; épreuve liée : aucun.
 *
 * @param array $only Clés « équipe|code » des épreuves écrites par cet enregistrement.
 */
function Finale_warmups_ensure(array $sched, array $s, array $only)
{
    $min = Finale_warm_minutes($s);
    if ($min <= 0) return;
    $tid = Finale_tid();
    foreach (Finale_events() as $key => $ev) {
        if (!in_array($key, $only, true)) continue;
        // Épreuve liée (places 5–8…) : ses archers sortent d'un match de l'épreuve mère, déjà échauffés.
        if (!$ev['managed'] || $ev['parent'] !== '') continue;
        $first = null;
        foreach ($sched[$key] ?? [] as $r) {
            if ($r['d'] === '' || $r['h'] === '') continue;
            $k = $r['d'] . ' ' . $r['h'];
            if ($first === null || $k < $first) $first = $k;
        }
        if ($first === null) continue;
        [$day, $time] = explode(' ', $first);
        $targets = [];
        foreach ($sched[$key] as $r) if ($r['d'] === $day && $r['h'] === $time && intval($r['t']) > 0) $targets[] = intval($r['t']);
        $range = $targets ? (min($targets) === max($targets) ? (string) min($targets) : min($targets) . '-' . max($targets)) : '';
        $start = date('H:i:s', strtotime("$day $time") - $min * 60);
        // Connexion d'écriture : elle voit les échauffements déplacés plus tôt dans la même transaction
        // (la connexion de lecture d'IANSEO ne les voit qu'après validation).
        $rs = safe_w_SQL("SELECT COUNT(*) AS n FROM FinWarmup WHERE FwTournament=$tid AND FwTeamEvent=" . $ev['team'] . " AND FwEvent=" . StrSafe_DB($ev['code']) . "
            AND FwDay=" . StrSafe_DB($day) . " AND FwMatchTime=" . StrSafe_DB($time . ':00'));
        if (intval(safe_fetch($rs)->n) > 0) continue;
        safe_w_SQL("INSERT INTO FinWarmup (FwTournament, FwEvent, FwTeamEvent, FwDay, FwTime, FwDuration, FwMatchTime, FwTargets, FwOptions)
            VALUES ($tid, " . StrSafe_DB($ev['code']) . ", " . $ev['team'] . ", " . StrSafe_DB($day) . ", " . StrSafe_DB($start) . ", $min,
                " . StrSafe_DB($time . ':00') . ", " . StrSafe_DB($range) . ", '')");
    }
}

// ── Annulation et journal ────────────────────────────────────────────────────

function Finale_undo_info()
{
    $u = getModuleParameter(FINALE_MODULE, 'Undo', '', 0, true);
    if (!is_array($u) || empty($u['snapshot'])) return null;
    return ['at' => $u['at'], 'user' => $u['user'], 'n' => $u['n'], 'label' => $u['label'] ?? ($u['n'] . ' tour(s)'), 'current' => hash_equals((string) $u['hash'], Finale_state_hash())];
}

/** Remet le planning et les échauffements tels qu'avant la dernière application. */
function Finale_undo()
{
    $u = getModuleParameter(FINALE_MODULE, 'Undo', '', 0, true);
    if (!is_array($u) || empty($u['snapshot'])) return ['ok' => false, 'msg' => 'Rien à annuler.'];
    if (!hash_equals((string) $u['hash'], Finale_state_hash())) {
        return ['ok' => false, 'msg' => 'Le planning a été modifié depuis (dans IANSEO ou par le module) : annulation refusée pour ne pas effacer ces changements.'];
    }
    $tid = Finale_tid();
    safe_w_BeginTransaction();
    try {
        // Seules les colonnes écrites par le module sont remises : FSGroup, FsShift, arbitres et code ODF ne bougent pas.
        $keep = [];
        foreach ($u['snapshot']['FinSchedule'] as $r) {
            $keep[intval($r['FSTeamEvent']) . '|' . $r['FSEvent'] . '|' . intval($r['FSMatchNo'])] = true;
            safe_w_SQL("INSERT INTO FinSchedule (FSEvent, FSTeamEvent, FSMatchNo, FSTournament, FSTarget, FSLetter, FSScheduledDate, FSScheduledTime, FSScheduledLen)
                VALUES (" . StrSafe_DB($r['FSEvent']) . ", " . intval($r['FSTeamEvent']) . ", " . intval($r['FSMatchNo']) . ", $tid, " . StrSafe_DB($r['FSTarget']) . ",
                    " . StrSafe_DB($r['FSLetter']) . ", " . StrSafe_DB($r['FSScheduledDate']) . ", " . ($r['FSScheduledTime'] === null ? 'NULL' : StrSafe_DB($r['FSScheduledTime'])) . ",
                    " . intval($r['FSScheduledLen']) . ")
                ON DUPLICATE KEY UPDATE FSTarget=VALUES(FSTarget), FSLetter=VALUES(FSLetter), FSScheduledDate=VALUES(FSScheduledDate),
                    FSScheduledTime=VALUES(FSScheduledTime), FSScheduledLen=VALUES(FSScheduledLen)");
        }
        // Lignes créées par l'application annulée (matchs qui n'avaient pas encore de ligne) : supprimées.
        $rs = safe_r_SQL("SELECT FSEvent, FSTeamEvent, FSMatchNo FROM FinSchedule WHERE FSTournament=$tid");
        while ($r = safe_fetch($rs)) {
            if (isset($keep[intval($r->FSTeamEvent) . '|' . $r->FSEvent . '|' . intval($r->FSMatchNo)])) continue;
            safe_w_SQL("DELETE FROM FinSchedule WHERE FSTournament=$tid AND FSTeamEvent=" . intval($r->FSTeamEvent) . "
                AND FSEvent=" . StrSafe_DB($r->FSEvent) . " AND FSMatchNo=" . intval($r->FSMatchNo));
        }
        safe_w_SQL("DELETE FROM FinWarmup WHERE FwTournament=$tid");
        foreach ($u['snapshot']['FinWarmup'] as $w) {
            [$team, $code] = explode('|', $w['ev'], 2);
            safe_w_SQL("INSERT INTO FinWarmup (FwTournament, FwEvent, FwTeamEvent, FwDay, FwTime, FwDuration, FwMatchTime, FwTargets, FwOptions)
                VALUES ($tid, " . StrSafe_DB($code) . ", " . intval($team) . ", " . StrSafe_DB($w['day']) . ", " . StrSafe_DB($w['time'] . ':00') . ", " . intval($w['dur']) . ",
                    " . StrSafe_DB($w['match'] . ':00') . ", " . StrSafe_DB($w['targets']) . ", " . StrSafe_DB($w['options']) . ")");
        }
        safe_w_Commit();
    } catch (Throwable $e) {
        safe_w_Rollback();
        return ['ok' => false, 'msg' => 'Annulation interrompue, rien n\'a été modifié : ' . $e->getMessage()];
    }
    setModuleParameter(FINALE_MODULE, 'Undo', '');
    Finale_log('Annulation', 'retour au planning du ' . $u['at'] . ' (' . $u['user'] . ')');
    return ['ok' => true, 'msg' => 'Dernière application annulée : planning et échauffements remis comme avant.'];
}

function Finale_log($action, $detail)
{
    $log = getModuleParameter(FINALE_MODULE, 'Log', [], 0, true);
    if (!is_array($log)) $log = [];
    $log[] = [date('Y-m-d H:i:s'), Finale_user(), $action, $detail];
    if (count($log) > FINALE_LOG_MAX) $log = array_slice($log, -FINALE_LOG_MAX);
    setModuleParameter(FINALE_MODULE, 'Log', $log);
}

function Finale_log_read()
{
    $log = getModuleParameter(FINALE_MODULE, 'Log', [], 0, true);
    return is_array($log) ? array_reverse($log) : [];
}

// ── Effectifs par épreuve ────────────────────────────────────────────────────

/**
 * Effectif d'une épreuve et son premier tour, pour choisir la 1re phase (Gestion des épreuves d'IANSEO).
 *
 * Inscrits : nombre natif (getStatEntriesByEvent()) ; épreuve liée : places occupées de son premier tour (perdants
 * ou gagnants du tour de la mère, byes déduits). 1re phase conseillée : le plus petit tableau standard qui contient
 * tout le monde (2 inscrits ou moins : 1/2), pour une épreuve non liée à phases standard.
 *
 * @return array participants, firstLabel, places, matches (réels), byes, void, fit (GrPhase conseillée ou null), fitLabel
 */
function Finale_event_summary(array $ev)
{
    $first = $ev['tours'][valueFirstPhase($ev['first'])] ?? null;
    $matches = $byes = $void = $people = 0;
    foreach ($first['matches'] ?? [] as $mt) {
        if ($mt['void']) { $void++; continue; }
        if ($mt['bye']) { $byes++; $people++; } else { $matches++; $people += 2; }
    }
    $participants = $ev['parent'] === '' && $ev['entrants'] !== null ? $ev['entrants'] : $people;
    $fit = null;
    if ($ev['parent'] === '' && $ev['entrants'] !== null && $ev['entrants'] >= 1 && in_array($ev['first'], [2, 4, 8, 16, 32, 64], true)) {
        $fit = 2;
        while ($fit * 2 < $ev['entrants']) $fit *= 2;
    }
    return [
        'participants' => $participants,
        'firstLabel' => $first ? Finale_phase_label($ev['first'], valueFirstPhase($ev['first'])) : '',
        'places' => $ev['nq'],
        'matches' => $matches, 'byes' => $byes, 'void' => $void,
        'fit' => $fit, 'fitLabel' => $fit !== null ? Finale_phase_label($fit, $fit) : '',
    ];
}

// ── Contrôles de la configuration native ─────────────────────────────────────

/**
 * Ce qui manque ou mérite attention dans la configuration d'IANSEO, avant de planifier.
 *
 * @return array Liste de ['level' => 'red|orange', 'text' => …, 'link' => adresse de l'écran natif].
 */
function Finale_config_checks()
{
    global $CFG;
    $out = [];
    $events = Finale_events();
    if (!$events) {
        $out[] = ['level' => 'orange', 'text' => 'Aucune épreuve n\'a de phases finales : choisissez la 1re phase de chaque épreuve dans « Gestion des épreuves ».',
                  'link' => $CFG->ROOT_DIR . 'Final/Individual/ListEvents.php'];
    }
    foreach ($events as $ev) {
        $page = $ev['team'] ? 'Final/Team/ListEvents.php' : 'Final/Individual/ListEvents.php';
        if (!$ev['managed']) {
            $out[] = ['level' => 'orange', 'text' => $ev['code'] . ' : épreuve en poules ou round robin, non gérée par le module.', 'link' => $CFG->ROOT_DIR . $page];
        }
        if ($ev['dist'] === '') {
            $out[] = ['level' => 'orange', 'text' => $ev['code'] . ' : distance des finales non renseignée (option « une seule distance par cible » sans effet).', 'link' => $CFG->ROOT_DIR . $page];
        }
        // Tableau trop grand : des matchs sans personne (ils n'ont pas de cible, mais le tableau est trompeur).
        $sum = Finale_event_summary($ev);
        if ($sum['fit'] !== null && $sum['fit'] < $ev['first']) {
            $out[] = ['level' => 'orange', 'text' => $ev['code'] . ' : ' . $ev['entrants'] . ' inscrit(s) pour un tableau à ' . $ev['nq'] . ' places ('
                . $sum['firstLabel'] . ', ' . $sum['void'] . ' match(s) sans personne) : une 1re phase en ' . $sum['fitLabel'] . ' suffirait.',
                      'link' => $CFG->ROOT_DIR . $page];
        }
        if ($ev['entrants'] !== null && $ev['entrants'] < 2) {
            $out[] = ['level' => 'orange', 'text' => $ev['code'] . ' : ' . $ev['entrants'] . ' inscrit(s) pour un tableau à ' . $ev['nq'] . ' places.', 'link' => $CFG->ROOT_DIR . $page];
        }
    }
    $ws = Finale_warmups();
    $sched = Finale_schedule_rows();
    foreach ($ws as $w) {
        $wev = $events[$w['ev']] ?? null;
        if ($wev && $wev['parent'] !== '') {
            $out[] = ['level' => 'orange', 'text' => 'Échauffement ' . $wev['code'] . ' du ' . Finale_date_fr($w['day']) . ' à ' . $w['time'] . ' : épreuve liée à '
                . $events[$wev['parent']]['code'] . ', ses archers sortent d\'un match et ne devraient pas avoir d\'échauffement.',
                      'link' => $CFG->ROOT_DIR . 'Final/ManTraining.php'];
        }
        $found = false;
        foreach ($sched[$w['ev']] ?? [] as $r) if ($r['d'] === $w['day'] && $r['h'] === $w['match']) $found = true;
        if (!$found) {
            $out[] = ['level' => 'orange', 'text' => 'Échauffement ' . explode('|', $w['ev'])[1] . ' du ' . Finale_date_fr($w['day']) . ' à ' . $w['time'] . ' : rattaché à un match de ' . $w['match'] . ' qui n\'existe plus.',
                      'link' => $CFG->ROOT_DIR . 'Final/ManTraining.php'];
        }
    }
    return $out;
}
