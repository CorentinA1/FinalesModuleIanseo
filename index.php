<?php
/**
 * index.php — planning des finales : une grille par jour, créneaux × cibles, glisser-déposer.
 *
 *  - à gauche, les tours à placer : un tour = une phase d'une épreuve (ex. CLS1H 1/8) ;
 *  - à droite, la grille du jour : un créneau par ligne, une cible par colonne ; une cible en double match
 *    a deux moitiés (A/B en haut, C/D en bas) ;
 *  - placement automatique, contrôles en direct, puis « Enregistrer » (barre du bas, avec rappel de sauvegarde).
 *
 * Données : action.php?act=load ; écriture : action.php (apply). Tout est construit par planning.js.
 */
require_once __DIR__ . '/config.php';

$block = Finale_write_block();
$JS_SCRIPT[] = '<link href="./index.css" rel="stylesheet" type="text/css">';
$JS_SCRIPT[] = '<script>window.FINALE = ' . json_encode([
    'action' => $FINALE_URL . 'action.php',
    'token' => Finale_token(),
    'block' => $block,
    'links' => [
        'export' => $CFG->ROOT_DIR . 'Tournament/TournamentExport.php',
        'fop' => $CFG->ROOT_DIR . 'Final/FopSetup.php',
        'eventsInd' => $CFG->ROOT_DIR . 'Final/Individual/ListEvents.php',
        'eventsTeam' => $CFG->ROOT_DIR . 'Final/Team/ListEvents.php',
        'athButt' => $CFG->ROOT_DIR . 'Final/PhaseDetails.php',
    ],
]) . ';</script>';
$JS_SCRIPT[] = '<script src="./planning.js"></script>';
$PAGE_TITLE = 'Finale — planning';
include('Common/Templates/head.php');
?>
<div id="fi">
    <?= Finale_page_header('index') ?>
    <?php if ($block !== '' && $GUARD['level'] !== 'red' && Finale_scope()['ok'] && !Finale_locked()): ?>
        <div class="fi-banner fi-orange"><?= Finale_h($block) ?> Le planning est affiché en lecture seule.</div>
    <?php endif; ?>
    <div id="fi-msg"></div>

    <div class="fi-card fi-toolbar">
        <div class="fi-tools">
            <label>Jour <select id="fi-day"></select></label>
            <label>Afficher
                <select id="fi-type">
                    <option value="all">Individuels et équipes</option>
                    <option value="0">Individuels</option>
                    <option value="1">Équipes</option>
                </select>
            </label>
            <label>Couleurs par
                <select id="fi-color">
                    <option value="event">Épreuve</option>
                    <option value="family">Famille d'épreuves (épreuves liées)</option>
                    <option value="dist">Distance</option>
                    <option value="phase">Phase</option>
                </select>
            </label>
            <span class="fi-muted" id="fi-info"></span>
        </div>
        <div class="fi-tools">
            <button class="ghost" id="fi-auto-open">Placement automatique…</button>
            <button class="ghost" id="fi-clear">Retirer ce jour</button>
            <button class="ghost" id="fi-reset" disabled>Annuler les modifications</button>
            <button id="fi-apply" disabled>Enregistrer</button>
        </div>
    </div>

    <details class="fi-card fi-config" id="fi-config">
        <summary><b>Configuration des épreuves</b> <span class="fi-muted">(écrans d'IANSEO, à faire avant le planning : le module lit ces réglages)</span></summary>
        <div class="fi-danger"><b>⚠ Attention :</b> changer la <b>1re phase</b> d'une épreuve <b>efface son tableau et son
            planning dans IANSEO</b>. Fixez-la avant de faire le planning.</div>
<?php $r = Finale_h($CFG->ROOT_DIR); ?>
        <div class="fi-scroll">
        <table class="fi-steps-t">
            <thead><tr><th colspan="2">Étape</th><th>Individuels</th><th>Équipes</th></tr></thead>
            <tbody>
                <tr><td class="n"><span>1</span></td>
                    <td><b>Épreuves</b><small>1re phase, distance, blason. Pour choisir la 1re phase : « Effectifs par épreuve » ci-dessous.</small></td>
                    <td><a href="<?= $r ?>Final/Individual/ListEvents.php">Gestion des épreuves</a></td>
                    <td><a href="<?= $r ?>Final/Team/ListEvents.php">Gestion des épreuves</a></td></tr>
                <tr><td class="n"><span>2</span></td>
                    <td><b>Archers par cible</b><small>1 ou 2 archers par cible, double match, phase par phase.</small></td>
                    <td><a href="<?= $r ?>Final/PhaseDetails.php">Archers par cible</a></td>
                    <td><a href="<?= $r ?>Final/PhaseDetails.php?team=1">Archers par cible</a></td></tr>
                <tr><td class="n"><span>3</span></td>
                    <td><b>Planning</b><small>Dans cette grille. Les écrans d'IANSEO modifient les mêmes données : on peut corriger d'un côté ou de l'autre.</small></td>
                    <td><a href="<?= $r ?>Final/Individual/ManTarget.php">N° de cible</a> · <a href="<?= $r ?>Final/Individual/ManSchedule.php">Programmation</a></td>
                    <td><a href="<?= $r ?>Final/Team/ManTarget.php">N° de cible</a> · <a href="<?= $r ?>Final/Team/ManSchedule.php">Programmation</a></td></tr>
                <tr><td class="n"><span>4</span></td>
                    <td><b>Échauffements</b><small>Créés par le module avant le 1er match de chaque épreuve ; à corriger au besoin.</small></td>
                    <td colspan="2" class="both"><a href="<?= $r ?>Final/ManTraining.php">Échauffement</a> <span class="fi-muted">(individuels et équipes)</span></td></tr>
            </tbody>
        </table>
        </div>
    </details>

    <details class="fi-card fi-config" id="fi-counts">
        <summary><b>Effectifs par épreuve</b> <span class="fi-muted">(pour choisir la 1re phase de chaque épreuve)</span> <span id="fi-counts-n"></span></summary>
        <div class="fi-scroll" id="fi-counts-table"></div>
        <p class="fi-muted">Inscrits : archers (ou équipes) inscrits en phases finales dans IANSEO ; épreuve liée : places de son
            premier tour (perdants ou gagnants de l'épreuve mère, byes déduits). La 1re phase se change dans
            Finales › Gestion des épreuves, avant de faire le planning.</p>
    </details>

    <div class="fi-card" id="fi-auto" hidden>
        <h3>Placement automatique</h3>
        <p class="fi-muted">Place les tours non placés sur le jour affiché, dans les premiers créneaux libres, phase après phase.
            Rien n'est écrit : vous vérifiez, ajustez à la main, puis enregistrez.</p>
        <div class="fi-form">
            <label for="fi-o-medal">Matchs pour les médailles</label>
            <select id="fi-o-medal">
                <option value="earliest">Au plus tôt</option>
                <option value="together">Or et bronze dans le même créneau</option>
                <option value="bronze-first">Bronze, puis or au créneau suivant</option>
            </select>
            <label for="fi-o-style">Enchaînement</label>
            <select id="fi-o-style">
                <option value="compact">Compact (le moins de créneaux possible)</option>
                <option value="alternate">Alterner les épreuves (un créneau de repos entre deux tours)</option>
            </select>
            <span></span><label class="fi-check"><input type="checkbox" id="fi-o-split" checked> Individuels à gauche, équipes à droite</label>
            <span></span><label class="fi-check"><input type="checkbox" id="fi-o-dist"> Une seule distance par cible (on ne déplace pas les buttes)</label>
            <span></span><label class="fi-check"><input type="checkbox" id="fi-o-mm" checked> Partager les cibles (A/B + C/D) quand l'épreuve autorise le double match</label>
        </div>
        <div class="fi-actions">
            <button id="fi-auto-run">Lancer le placement</button>
            <button class="ghost" id="fi-auto-close">Fermer</button>
        </div>
    </div>

    <div class="fi-kpis">
        <div class="fi-kpi"><b id="k-placed">0</b>tours placés</div>
        <div class="fi-kpi"><b id="k-left">0</b>tours à placer</div>
        <div class="fi-kpi"><b id="k-changed">0</b>modifications non enregistrées</div>
        <div class="fi-kpi"><b id="k-alerts">0</b>points à vérifier</div>
    </div>

    <div id="fi-alerts"></div>
    <div id="fi-sel"></div>

    <div class="fi-layout">
        <aside class="fi-card fi-pool" id="fi-pool">
            <h3>Tours à placer</h3>
            <p class="fi-muted">Glissez un tour sur la grille, ou cliquez-le puis cliquez la première cible. Glissez-le ici pour le retirer.</p>
            <div id="fi-pool-list"><p class="fi-muted">Chargement…</p></div>
        </aside>
        <section class="fi-card fi-main">
            <div class="fi-row">
                <h3>Créneaux et cibles</h3>
                <span class="fi-muted"><span class="fi-legend-bye"></span> bye (qualifié d'office, ne tire pas) · Ctrl + glisser : toute l'épreuve · bord en pointillés : pas encore enregistré · cible partagée : A/B en haut, C/D en bas · cliquez une heure pour la changer.</span>
            </div>
            <div id="fi-hint"></div>
            <div class="fi-scroll"><div id="fi-grid"></div></div>
            <div class="fi-actions">
                <button class="ghost small" id="fi-add-slot">+ Ajouter un créneau</button>
                <button class="ghost small" id="fi-print">Plan du jour (PDF paysage)</button>
                <a class="fi-btn ghost small" href="<?= Finale_h($CFG->ROOT_DIR) ?>Final/FopSetup.php" target="_blank">Plan du terrain (IANSEO)</a>
            </div>
        </section>
    </div>

    <?= Finale_page_footer() ?>

    <!-- Barre d'enregistrement : visible dès qu'un tour a bougé, rappel de sauvegarde juste avant l'écriture. -->
    <div class="fi-savebar" id="fi-save" hidden>
        <span><b id="fi-save-n"></b> pas encore enregistrée(s) dans IANSEO.
            <span class="fi-muted">Avant : <a href="<?= Finale_h($CFG->ROOT_DIR) ?>Tournament/TournamentExport.php" target="_blank">sauvegardez la compétition</a>.</span></span>
        <span class="fi-actions" style="margin:0">
            <button class="ghost" id="fi-apply-cancel">Annuler les modifications</button>
            <button id="fi-apply-go">Enregistrer dans IANSEO</button>
        </span>
    </div>
</div>
<?php
include('Common/Templates/tail.php');
