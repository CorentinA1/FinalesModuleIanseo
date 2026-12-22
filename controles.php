<?php
/**
 * controles.php — configuration d'IANSEO à vérifier, conflits de cibles, garde-fou, journal, annulation.
 */
require_once __DIR__ . '/config.php';

$block = Finale_write_block();
$checks = Finale_config_checks();
$conflicts = Finale_conflicts(Finale_schedule_rows(), []);
$undo = Finale_undo_info();
$log = Finale_log_read();
// Échauffements dont le match n'existe plus (épreuve retirée du planning…).
$sched = Finale_schedule_rows();
$orphans = array_filter(Finale_warmups(), function ($w) use ($sched) {
    foreach ($sched[$w['ev']] ?? [] as $r) if ($r['d'] === $w['day'] && $r['h'] === $w['match']) return false;
    return true;
});
// Échauffements des premiers matchs qui ne suivent pas le réglage (souvent saisis dans IANSEO).
$warmMin = Finale_warm_minutes(Finale_settings());
$gaps = Finale_warmup_gaps();
$JS_SCRIPT[] = '<link href="./index.css" rel="stylesheet" type="text/css">';
$JS_SCRIPT[] = '<script>window.FINALE = ' . json_encode(['action' => $FINALE_URL . 'action.php', 'token' => Finale_token(), 'hash' => Finale_state_hash()]) . ';</script>';
$PAGE_TITLE = 'Finale — contrôles';
include('Common/Templates/head.php');
?>
<div id="fi">
    <?= Finale_page_header('controles') ?>
    <div id="fi-msg"></div>

    <section class="fi-card">
        <h3>Configuration et planning à vérifier</h3>
        <?php if (!$checks && !$conflicts): ?>
            <p><span class="b ok">Rien à signaler</span></p>
        <?php else: ?>
            <ul>
                <?php foreach ($conflicts as $c): ?>
                    <li><span class="b orange">Conflit</span> <?= Finale_h($c) ?> <span class="fi-muted">(saisi dans IANSEO ; rouge aussi dans N° de cible)</span></li>
                <?php endforeach; ?>
                <?php foreach ($checks as $c): ?>
                    <li><span class="b orange">À voir</span> <?= Finale_h($c['text']) ?> <a href="<?= Finale_h($c['link']) ?>">Ouvrir l'écran d'IANSEO</a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($orphans): ?>
            <div class="fi-actions">
                <button class="ghost" id="fi-orphans"<?= $block === '' ? '' : ' disabled' ?>>Supprimer les échauffements orphelins (<?= count($orphans) ?>)</button>
                <span class="fi-muted">Échauffements dont le match n'existe plus. Annulable par « Annuler cette application ».</span>
            </div>
        <?php endif; ?>
    </section>

    <section class="fi-card" id="echauffements">
        <h3>Échauffements et réglages</h3>
        <p class="fi-muted">Réglage du module : <?= $warmMin > 0 ? '<b>' . $warmMin . ' min</b> avant le premier match de chaque épreuve' : 'pas d\'échauffement' ?>
            (<a href="./reglages.php">Réglages</a>). Les échauffements se règlent aussi dans IANSEO :
            <a href="<?= Finale_h($CFG->ROOT_DIR) ?>Final/ManTraining.php">Finales › Échauffement</a>
            (heure, durée, cibles, commentaire). Les deux côtés écrivent les mêmes données.</p>
        <?php if (!$gaps): ?>
            <p><span class="b ok">Rien à signaler</span> <?= $warmMin > 0 ? 'les échauffements des premiers matchs suivent le réglage.' : '' ?></p>
        <?php else: ?>
            <p>Ces échauffements (saisis dans IANSEO ou avant un changement de réglage) diffèrent du réglage :</p>
            <div class="fi-scroll"><table class="fi-table" id="fi-gaps">
                <tr><th><input type="checkbox" id="fi-gaps-all" checked title="Tout cocher"></th><th>Épreuve</th><th>Jour</th><th>1er match</th><th>Cibles</th><th>Échauffement saisi</th><th>Après recalage</th><th>Commentaire</th></tr>
                <?php foreach ($gaps as $g): ?>
                    <tr>
                        <td><input type="checkbox" class="fi-gap" value="<?= Finale_h($g['id']) ?>" checked></td>
                        <td><?= Finale_h($g['code']) ?><?= $g['team'] ? ' <span class="fi-muted">(équipes)</span>' : '' ?></td>
                        <td><?= Finale_h(Finale_date_fr($g['day'])) ?></td>
                        <td><?= Finale_h($g['match']) ?></td>
                        <td><?= Finale_h($g['targets']) ?></td>
                        <td><?= Finale_h($g['time']) ?> → <?= Finale_h($g['match']) ?> (<?= Finale_minutes($g['match']) - Finale_minutes($g['time']) ?> min<?= $g['dur'] ? '' : ', durée non saisie' ?><?= $g['dur'] && $g['dur'] !== Finale_minutes($g['match']) - Finale_minutes($g['time']) ? ', durée saisie ' . $g['dur'] . ' min' : '' ?>)</td>
                        <td><b><?= Finale_h($g['new']) ?></b> → <?= Finale_h($g['match']) ?> (<?= $g['min'] ?> min)</td>
                        <td class="fi-muted"><?= Finale_h($g['options']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table></div>
            <div class="fi-actions">
                <button id="fi-warmfix"<?= $block === '' ? '' : ' disabled' ?>>Recaler les échauffements cochés sur le réglage</button>
                <span class="fi-muted">Seuls l'heure de début et la durée changent ; cibles, commentaire et matchs restent tels quels.
                    Le début du jour (Réglages) suit. Annulable par « Annuler cette application ».
                    <b>Avant : <a href="<?= Finale_h($CFG->ROOT_DIR) ?>Tournament/TournamentExport.php" target="_blank">sauvegardez la compétition</a>.</b></span>
            </div>
        <?php endif; ?>
    </section>

    <section class="fi-card">
        <h3>Dernière application</h3>
        <?php if (!$undo): ?>
            <p class="fi-muted">Aucune application à annuler.</p>
        <?php else: ?>
            <p><?= Finale_h($undo['label']) ?>, le <?= Finale_h($undo['at']) ?> (<?= Finale_h($undo['user']) ?>).
                <?= $undo['current'] ? '' : '<br><span class="b orange">Le planning a été modifié depuis</span> : annulation impossible sans effacer ces changements.' ?></p>
            <div class="fi-actions">
                <button class="ghost" id="fi-undo"<?= $undo['current'] && $block === '' ? '' : ' disabled' ?>>Annuler cette application</button>
            </div>
        <?php endif; ?>
    </section>

    <section class="fi-card">
        <h3>Journal</h3>
        <?php if (!$log): ?>
            <p class="fi-muted">Vide.</p>
        <?php else: ?>
            <div class="fi-scroll"><table class="fi-table">
                <tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Détail</th></tr>
                <?php foreach ($log as [$at, $user, $action, $detail]): ?>
                    <tr><td><?= Finale_h($at) ?></td><td><?= Finale_h($user) ?></td><td><?= Finale_h($action) ?></td><td><?= Finale_h($detail) ?></td></tr>
                <?php endforeach; ?>
            </table></div>
        <?php endif; ?>
    </section>

    <section class="fi-card" id="garde-fou">
        <h3>Garde-fou <span class="b <?= $GUARD['level'] === 'green' ? 'ok' : 'orange' ?>"><?= $GUARD['level'] === 'green' ? 'vert' : ($GUARD['level'] === 'orange' ? 'orange' : 'rouge') ?></span></h3>
        <p class="fi-muted">Vérifié à l'ouverture de chaque page : le module ne s'appuie que sur du code d'IANSEO identique à celui
            pour lequel il a été écrit. En rouge, il passe en lecture seule.</p>
        <div class="fi-scroll"><table class="fi-table">
            <tr><th>Contrôle</th><th>État</th><th>Détail</th></tr>
            <?php foreach ($GUARD['checks'] as $c): ?>
                <tr><td><?= Finale_h($c['label']) ?></td><td><span class="b <?= $c['level'] === 'green' ? 'ok' : 'orange' ?>"><?= $c['level'] === 'green' ? 'OK' : ($c['level'] === 'orange' ? 'à voir' : 'écart') ?></span></td><td><?= Finale_h($c['detail']) ?></td></tr>
            <?php endforeach; ?>
        </table></div>
    </section>

    <?= Finale_page_footer() ?>
</div>
<script>
(function () {
    const o = document.getElementById('fi-orphans');
    if (o) o.addEventListener('click', function () {
        if (!confirm('Supprimer de IANSEO les échauffements dont le match n\'existe plus ?')) return;
        fetch(window.FINALE.action, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ act: 'orphans', token: window.FINALE.token }) })
            .then(function (r) { return r.json(); })
            .then(function (r) {
                if (!r.error) { location.reload(); return; }
                document.getElementById('fi-msg').innerHTML = '<div class="fi-banner fi-red">' + String(r.msg).replace(/</g, '&lt;') + '</div>';
            });
    });
    const all = document.getElementById('fi-gaps-all');
    if (all) all.addEventListener('change', function () {
        document.querySelectorAll('.fi-gap').forEach(function (c) { c.checked = all.checked; });
    });
    const w = document.getElementById('fi-warmfix');
    if (w) w.addEventListener('click', function () {
        const ids = Array.prototype.map.call(document.querySelectorAll('.fi-gap:checked'), function (c) { return c.value; });
        if (!ids.length) return;
        if (!confirm('Recaler ' + ids.length + ' échauffement(s) sur le réglage du module, dans IANSEO ?')) return;
        fetch(window.FINALE.action, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ act: 'warmfix', token: window.FINALE.token, hash: window.FINALE.hash, ids: ids }) })
            .then(function (r) { return r.json(); })
            .then(function (r) {
                if (!r.error) { location.reload(); return; }
                document.getElementById('fi-msg').innerHTML = '<div class="fi-banner fi-red">' + String(r.msg).replace(/</g, '&lt;') + '</div>';
            });
    });
    const b = document.getElementById('fi-undo');
    if (!b) return;
    b.addEventListener('click', function () {
        if (!confirm('Remettre le planning et les échauffements comme avant la dernière application ?')) return;
        fetch(window.FINALE.action, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ act: 'undo', token: window.FINALE.token }) })
            .then(function (r) { return r.json(); })
            .then(function (r) {
                if (!r.error) { location.reload(); return; }
                document.getElementById('fi-msg').innerHTML = '<div class="fi-banner fi-red">' + String(r.msg).replace(/</g, '&lt;') + '</div>';
            });
    });
})();
</script>
<?php
include('Common/Templates/tail.php');
