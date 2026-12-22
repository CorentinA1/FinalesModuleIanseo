<?php
/**
 * reglages.php — réglages du planning des finales, propres à la compétition ouverte.
 *
 * Enregistrés dans ModulesParameters (module « Finale », compétition ouverte) par action.php (act=settings).
 * La configuration des épreuves (phases, archers par cible, distances) reste dans les écrans d'IANSEO : liens sur la
 * page Planning (bloc « Configuration des épreuves »).
 */
require_once __DIR__ . '/config.php';

$s = Finale_settings();
[$defFirst, $defLast] = Finale_default_targets();
$block = Finale_write_block();
$gaps = Finale_warmup_gaps();
// Durée des matchs : IANSEO est maître (Finale_settings(), Finale_ianseo_lengths()).
$lens = Finale_ianseo_lengths();
$JS_SCRIPT[] = '<link href="./index.css" rel="stylesheet" type="text/css">';
// Début des phases finales, jour par jour : un jour déjà planifié affiche son vrai début (premier échauffement) ;
// le changer propose de décaler tout le jour (Finale_shift_days()).
$t = Finale_tournament();
$starts = Finale_day_starts();
$dayStart = [];
for ($d = strtotime($t['from']); $d && $d <= strtotime($t['to']); $d += 86400) {
    $day = date('Y-m-d', $d);
    $dayStart[$day] = isset($starts[$day]) ? $starts[$day]['start'] : Finale_day_start($s, $day);
}
$JS_SCRIPT[] = '<script>window.FINALE = ' . json_encode(['action' => $FINALE_URL . 'action.php', 'token' => Finale_token(),
    'dayStart' => $dayStart, 'days' => $starts, 'hash' => Finale_state_hash(),
    'lenIanseo' => $lens['main'], 'lenEmpty' => $lens['empty'], 'lenCount' => array_sum($lens['counts'])]) . ';</script>';
$dayName = function ($day) {
    $names = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $months = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $ts = strtotime($day);
    return $names[intval(date('w', $ts))] . ' ' . intval(date('j', $ts)) . ' ' . $months[intval(date('n', $ts))];
};
$PAGE_TITLE = 'Finale — réglages';
include('Common/Templates/head.php');
$dis = $block !== '' ? ' disabled' : '';
?>
<div id="fi">
    <?= Finale_page_header('reglages') ?>
    <div id="fi-msg"><?= $block !== '' ? '<div class="fi-banner fi-orange">' . Finale_h($block) . '</div>' : '' ?></div>

    <form class="fi-card" id="fi-settings">
        <h3>Créneaux</h3>
        <div class="fi-form">
            <label for="r-len">Durée d'un match <span class="fi-muted">(IANSEO)</span></label>
            <span><input type="number" id="r-len" name="match_len" min="5" max="240" step="5" value="<?= $s['match_len'] ?>"<?= $dis ?>> min
                <span class="fi-muted">(un créneau de la grille = un tour de matchs)</span>
                <span class="fi-muted" style="display:block">
                <?php if ($lens['main']): ?>
                    Lue dans IANSEO (Programme, champ « / durée » de chaque match) : <b><?= $lens['main'] ?> min</b> pour <?= $lens['counts'][$lens['main']] ?> match<?= $lens['counts'][$lens['main']] > 1 ? 's' : '' ?><?php
                    foreach ($lens['others'] as $l => $evs) echo ' ; ' . $l . ' min : ' . Finale_h(implode(', ', $evs));
                    ?>. Changer la valeur l'écrit dans IANSEO.
                <?php else: ?>
                    Aucune durée dans IANSEO pour l'instant : celle-ci y sera écrite à l'enregistrement du planning.
                <?php endif; ?>
                <?php if ($lens['empty']): ?>
                    <br><span class="fi-orange-t"><?= $lens['empty'] ?> match<?= $lens['empty'] > 1 ? 's' : '' ?> programmé<?= $lens['empty'] > 1 ? 's' : '' ?> sans durée dans IANSEO.</span>
                    <button type="button" class="ghost small" id="fi-len-fill"<?= $dis ?>>Leur donner cette durée</button>
                <?php endif; ?>
                </span></span>
            <label>Début des phases finales</label>
            <span class="fi-days">
                <?php foreach ($dayStart as $day => $time): ?>
                    <label class="fi-day-start"><?= Finale_h($dayName($day)) ?>
                        <input type="time" name="day_start" data-day="<?= Finale_h($day) ?>" value="<?= Finale_h($time) ?>"<?= $dis ?>>
                        <?= isset($starts[$day]) ? '<span class="fi-muted">planifié, premier match ' . Finale_h($starts[$day]['first']) . '</span>' : '<span class="fi-muted">pas encore planifié</span>' ?></label>
                <?php endforeach; ?>
                <span class="fi-muted">Début de l'échauffement de la première phase, jour par jour ; le premier match suit l'échauffement.
                    Pour un jour déjà planifié, l'enregistrement propose de décaler tous ses horaires.</span>
            </span>
        </div>

        <h3 style="margin-top:18px">Cibles</h3>
        <div class="fi-form">
            <label>Cibles des finales</label>
            <span>de <input type="number" name="tgt_first" min="1" max="999" value="<?= $s['tgt_first'] ?>"<?= $dis ?>>
                à <input type="number" name="tgt_last" min="1" max="999" value="<?= $s['tgt_last'] ?>"<?= $dis ?>>
                <span class="fi-muted">(par défaut <?= $defFirst ?>–<?= $defLast ?>, d'après les départs de la compétition)</span></span>
            <span></span>
            <label class="fi-check"><input type="checkbox" name="one_dist" value="1"<?= $s['one_dist'] ? ' checked' : '' ?><?= $dis ?>>
                Placement automatique : une seule distance par cible (beaucoup de cibles : on ne déplace aucune butte)</label>
            <label>Byes</label>
            <span class="fi-choices">
                <label class="fi-check"><input type="radio" name="group_byes" value="0"<?= $s['group_byes'] === 0 ? ' checked' : '' ?><?= $dis ?>>
                    Comme IANSEO : chaque match avec un bye garde ses cibles, comme un vrai match</label><br>
                <label class="fi-check"><input type="radio" name="group_byes" value="<?= FINALE_BYES_NATIVE ?>"<?= $s['group_byes'] === FINALE_BYES_NATIVE ? ' checked' : '' ?><?= $dis ?>>
                    Regrouper sans dépasser ce qu'IANSEO accepte : 2 archers par cible en A/B, sinon 1 (pas de rouge dans N° de cible)</label><br>
                <label class="fi-check"><input type="radio" name="group_byes" value="<?= FINALE_BYES_MAX ?>"<?= $s['group_byes'] === FINALE_BYES_MAX ? ' checked' : '' ?><?= $dis ?>>
                    Regrouper au maximum : 4 archers par cible (A à D)</label>
            </span>
            <span></span>
            <span class="fi-muted">Un archer (ou une équipe) qualifié d'office ne tire pas ce tour, mais IANSEO lui donne une cible.
                Regrouper ces byes après les vrais matchs libère des cibles. Au maximum, l'écran N° de cible d'IANSEO affiche
                ces cibles en rouge (plus d'archers que prévu), sans autre conséquence connue.</span>
        </div>

        <h3 style="margin-top:18px">Échauffement</h3>
        <div class="fi-form">
            <span></span>
            <label class="fi-check"><input type="checkbox" name="warm_auto" value="1"<?= $s['warm_auto'] ? ' checked' : '' ?><?= $dis ?>>
                Prévoir un échauffement avant le premier match de chaque épreuve</label>
            <label>Durée</label>
            <span><input type="number" name="warm_ends" min="0" max="10" value="<?= $s['warm_ends'] ?>"<?= $dis ?>> volée(s)
                × <input type="number" name="warm_end_min" min="1" max="20" value="<?= $s['warm_end_min'] ?>"<?= $dis ?>> min par volée
                = <b id="r-warm"><?= $s['warm_ends'] * $s['warm_end_min'] ?></b> min</span>
            <span></span>
            <span class="fi-muted">Enregistré dans IANSEO (<a href="<?= Finale_h($CFG->ROOT_DIR) ?>Final/ManTraining.php">Finales › Échauffement</a>,
                modifiable aussi là-bas) à l'application du planning, sur les cibles du premier tour de l'épreuve. Un échauffement
                déjà saisi n'est pas modifié ; il suit son match si celui-ci change d'heure.</span>
            <?php if ($gaps): ?>
                <span></span>
                <span><span class="b orange"><?= count($gaps) ?> échauffement(s)</span> ne suivent pas ce réglage
                    (<?= Finale_h(implode(', ', array_unique(array_column($gaps, 'code')))) ?>) :
                    <a href="./controles.php#echauffements">les recaler (Contrôles)</a>.</span>
            <?php endif; ?>
        </div>

        <div class="fi-actions"><button type="submit"<?= $dis ?>>Enregistrer</button></div>

        <!-- Proposé quand la durée d'un match change : elle est écrite dans IANSEO (maître). -->
        <div class="fi-save" id="fi-len" hidden>
            <div>
                <b>Écrire la nouvelle durée dans IANSEO ?</b>
                <div id="fi-len-text"></div>
                <label class="fi-check"><input type="radio" name="len_scope" value="all" checked> tous les matchs programmés</label>
                <label class="fi-check"><input type="radio" name="len_scope" value="empty"> seulement les matchs sans durée</label>
                <span class="fi-muted">Seule la durée change : heures et cibles restent les mêmes.
                    <b>Avant : <a href="<?= Finale_h($CFG->ROOT_DIR) ?>Tournament/TournamentExport.php" target="_blank">sauvegardez la compétition</a>.</b>
                    Annulable (« Annuler cette application »).</span>
            </div>
            <span class="fi-actions" style="margin:0">
                <button type="button" id="fi-len-go">Écrire dans IANSEO et enregistrer</button>
                <button type="button" class="ghost" id="fi-len-no">Annuler</button>
            </span>
        </div>

        <!-- Proposé quand l'heure du premier créneau change et que des jours sont déjà planifiés. -->
        <div class="fi-save" id="fi-shift" hidden>
            <div>
                <b>Décaler aussi les jours déjà planifiés ?</b>
                <div id="fi-shift-days"></div>
                <span class="fi-muted">Toutes les heures du jour bougent du même écart : matchs et échauffements. Les cibles ne changent pas.
                    <b>Avant : <a href="<?= Finale_h($CFG->ROOT_DIR) ?>Tournament/TournamentExport.php" target="_blank">sauvegardez la compétition</a>.</b>
                    Annulable (« Annuler cette application »).</span>
            </div>
            <span class="fi-actions" style="margin:0">
                <button type="button" id="fi-shift-go">Enregistrer et décaler</button>
                <button type="button" class="ghost" id="fi-shift-no">Enregistrer sans décaler</button>
            </span>
        </div>
    </form>

    <?= Finale_page_footer() ?>
</div>
<script>
(function () {
    const f = document.getElementById('fi-settings');
    const warm = function () {
        document.getElementById('r-warm').textContent = (+f.warm_ends.value || 0) * (+f.warm_end_min.value || 0);
    };
    f.warm_ends.addEventListener('input', warm);
    f.warm_end_min.addEventListener('input', warm);
    const F = window.FINALE;
    const panel = document.getElementById('fi-shift');
    const mins = function (h) { const p = h.split(':'); return (+p[0]) * 60 + (+p[1]); };
    const esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); };
    const show = function (text, error) {
        document.getElementById('fi-msg').innerHTML = '<div class="fi-banner ' + (error ? 'fi-red' : 'fi-green') + '">' + esc(text) + '</div>';
    };
    const post = function (body) {
        return fetch(F.action, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(Object.assign({ token: F.token }, body)) }).then(function (r) { return r.json(); });
    };
    const dayInputs = [].slice.call(f.querySelectorAll('input[name=day_start]'));
    const settings = function () {
        const s = { day_start: {} };
        ['match_len', 'tgt_first', 'tgt_last', 'warm_ends', 'warm_end_min'].forEach(function (k) { s[k] = f[k].value; });
        ['one_dist', 'warm_auto'].forEach(function (k) { s[k] = f[k].checked ? 1 : 0; });
        s.group_byes = f.group_byes.value;
        dayInputs.forEach(function (i) { s.day_start[i.dataset.day] = i.value; });
        if (dayInputs.length) s.first_time = dayInputs[0].value;   // par défaut, pour un jour sans réglage propre
        return s;
    };
    const save = function (shifts) {
        panel.hidden = true;
        post({ act: 'settings', settings: settings() }).then(function (r) {
            if (r.error || !shifts.length) {
                show(r.msg, r.error);
                if (!r.error) dayInputs.forEach(function (i) { F.dayStart[i.dataset.day] = i.value; });
                return;
            }
            return post({ act: 'shift', shifts: shifts, hash: F.hash }).then(function (s) {
                if (s.error) { show('Réglages enregistrés, mais horaires non décalés : ' + s.msg, true); return; }
                location.reload();
            });
        });
    };
    // Durée d'un match : IANSEO est maître. Une nouvelle valeur y est écrite (act=matchlen), puis l'empreinte du
    // planning est relue (elle a changé) avant la suite de l'enregistrement.
    const lenPanel = document.getElementById('fi-len');
    let lenDone = false;
    const writeLen = function (onlyEmpty) {
        return post({ act: 'matchlen', len: +f.match_len.value, onlyEmpty: onlyEmpty ? 1 : 0, hash: F.hash }).then(function (r) {
            if (r.error) { show(r.msg, true); throw new Error(r.msg); }
            return post({ act: 'hash' }).then(function (h) { F.hash = h.hash; return r; });
        });
    };
    const fill = document.getElementById('fi-len-fill');
    if (fill) fill.addEventListener('click', function () {
        if (!confirm('Donner ' + f.match_len.value + ' min aux ' + F.lenEmpty + ' match(s) sans durée dans IANSEO ?')) return;
        writeLen(true).then(function (r) { show(r.msg); setTimeout(function () { location.reload(); }, 900); }).catch(function () {});
    });
    document.getElementById('fi-len-no').addEventListener('click', function () { lenPanel.hidden = true; });
    document.getElementById('fi-len-go').addEventListener('click', function () {
        const onlyEmpty = (lenPanel.querySelector('input[name=len_scope]:checked') || {}).value === 'empty';
        writeLen(onlyEmpty).then(function () { lenPanel.hidden = true; lenDone = true; f.requestSubmit(); }).catch(function () {});
    });

    // Début changé pour un jour déjà planifié : on propose de décaler ce jour jusqu'à la nouvelle heure.
    f.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!lenDone && F.lenCount && +f.match_len.value !== +F.lenIanseo) {
            document.getElementById('fi-len-text').innerHTML = 'Durée dans IANSEO : ' + F.lenIanseo + ' min → <b>' + esc(f.match_len.value) + ' min</b> ('
                + F.lenCount + ' match' + (F.lenCount > 1 ? 's' : '') + ' avec une durée' + (F.lenEmpty ? ', ' + F.lenEmpty + ' sans' : '') + ').';
            lenPanel.hidden = false;
            lenPanel.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        lenDone = false;
        // Le début d'un jour planifié est celui de l'échauffement de sa première phase (Finale_day_starts()).
        const changed = dayInputs.filter(function (i) { const d = i.dataset.day; return F.days[d] && i.value && i.value !== F.dayStart[d]; });
        if (!changed.length) { save([]); return; }
        const hm = function (m) { return String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0'); };
        document.getElementById('fi-shift-days').innerHTML = changed.map(function (i) {
            const d = i.dataset.day, nv = i.value, x = F.days[d], delta = mins(nv) - mins(x.start);
            const when = new Date(d + 'T12:00:00').toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' });
            return '<label class="fi-check"><input type="checkbox" value="' + d + '" data-delta="' + delta + '" checked> '
                + esc(when) + ' : début (échauffement) ' + x.start + ' → <b>' + nv + '</b>, premier match ' + x.first + ' → <b>' + hm(mins(x.first) + delta)
                + '</b> (' + (delta > 0 ? '+' : '−') + Math.abs(delta) + ' min, ' + x.matches + ' match' + (x.matches > 1 ? 's' : '')
                + ', dernier ' + x.last + ' → ' + hm(mins(x.last) + delta) + ')</label>';
        }).join('<br>');
        panel.hidden = false;
        panel.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
    document.getElementById('fi-shift-go').addEventListener('click', function () {
        const shifts = [].slice.call(panel.querySelectorAll('input[type=checkbox]:checked')).map(function (c) { return { day: c.value, delta: +c.dataset.delta }; });
        if (shifts.length && !confirm('Décaler les horaires de ' + shifts.length + ' jour(s) dans IANSEO ?')) return;
        save(shifts);
    });
    document.getElementById('fi-shift-no').addEventListener('click', function () { save([]); });
})();
</script>
<?php
include('Common/Templates/tail.php');
