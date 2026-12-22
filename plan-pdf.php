<?php
/**
 * plan-pdf.php — plan des phases finales d'un jour, au format des éditions d'IANSEO (ResultPDF), en A4 paysage.
 *
 * Paramètres : day (AAAA-MM-JJ, dans les dates de la compétition), type (all | 0 individuels | 1 équipes).
 * Montre le planning ENREGISTRÉ dans IANSEO (FinSchedule, FinWarmup) : créneaux × cibles, tours aux couleurs de
 * leur famille d'épreuves, cibles de bye hachurées, échauffements, épreuves liées.
 *
 * Le plan du terrain natif (Final/FopSetup.php) choisit son orientation seul : portrait si l'écart entre la plus
 * petite et la plus grande cible du jour est de 32 ou moins (Common/Lib/Fun_Scheduler.php, FOP()).
 */
require_once __DIR__ . '/config.php';
require_once 'Common/pdf/ResultPDF.inc.php';

$data = Finale_load();
$S = $data['settings'];
$day = (string) ($_GET['day'] ?? '');
if (!in_array($day, $data['days'], true)) $day = $data['days'][0];
$type = in_array($_GET['type'] ?? 'all', ['0', '1'], true) ? $_GET['type'] : 'all';

$events = [];
foreach ($data['events'] as $e) $events[$e['key']] = $e;
$roots = array_values(array_filter(array_keys($events), function ($k) use ($events) { return $events[$k]['parent'] === ''; }));

// Tours placés ce jour-là (cible de départ connue), pour le type demandé.
$tours = [];
foreach ($data['tours'] as $t) {
    $p = $t['place'];
    if (!$p || $p['day'] !== $day || !$p['start'] || $p['time'] === '') continue;
    if ($type !== 'all' && (string) $events[$t['ev']]['team'] !== $type) continue;
    $lay = $t['layout'][$p['wave']] ?? $t['layout']['AB'];
    if (!$lay['width']) continue;
    $t['lay'] = $lay;
    $tours[] = $t;
}

// Échauffements d'IANSEO rattachés à un match de ce jour (les orphelins ne sont pas imprimés).
$warm = [];
foreach ($data['warmups'] as $w) {
    if ($w['day'] !== $day || !isset($events[$w['ev']])) continue;
    if ($type !== 'all' && (string) $events[$w['ev']]['team'] !== $type) continue;
    foreach ($tours as $t) {
        if ($t['ev'] === $w['ev'] && $t['place']['time'] === $w['match']) { $warm[] = $w + ['tour' => $t]; break; }
    }
}

// Cibles imprimées : de la plus petite à la plus grande utilisée ce jour-là.
$tMin = PHP_INT_MAX;
$tMax = 0;
foreach ($tours as $t) {
    $tMin = min($tMin, $t['place']['start']);
    $tMax = max($tMax, $t['place']['start'] + $t['lay']['width'] - 1);
}
$times = array_values(array_unique(array_map(function ($t) { return $t['place']['time']; }, $tours)));
sort($times);

/** Couleur d'une famille d'épreuves : teinte répartie sur le cercle, fond pastel et bord foncé (RGB). */
function Finale_pdf_rgb($h, $s, $l)
{
    $c = (1 - abs(2 * $l - 1)) * $s;
    $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
    $m = $l - $c / 2;
    [$r, $g, $b] = $h < 60 ? [$c, $x, 0] : ($h < 120 ? [$x, $c, 0] : ($h < 180 ? [0, $c, $x] : ($h < 240 ? [0, $x, $c] : ($h < 300 ? [$x, 0, $c] : [$c, 0, $x]))));
    return [intval(($r + $m) * 255), intval(($g + $m) * 255), intval(($b + $m) * 255)];
}
// Couleurs : même choix que la page (paramètre color) et même ordre des teintes que planning.js (hueOf()).
$hues = [210, 25, 140, 285, 48, 340, 180, 95, 0, 255, 120, 60];
$colorBy = in_array($_GET['color'] ?? 'event', ['event', 'family', 'dist', 'phase'], true) ? $_GET['color'] : 'event';
$ordered = [];
$addEv = function ($k) use (&$addEv, &$ordered, $events) {
    $ordered[] = $k;
    foreach ($events as $kk => $e) if ($e['parent'] === $k) $addEv($kk);
};
foreach ($roots as $r) $addEv($r);
$dists = array_values(array_unique(array_map(function ($e) { return $e['dist']; }, $data['events'])));
$labels = array_values(array_unique(array_map(function ($t) { return $t['label']; }, $data['tours'])));
$colorOf = function ($evKey, $label = '') use ($events, $roots, $hues, $colorBy, $ordered, $dists, $labels) {
    if ($colorBy === 'family') $i = array_search($events[$evKey]['family'], $roots, true);
    elseif ($colorBy === 'dist') $i = array_search($events[$evKey]['dist'], $dists, true);
    elseif ($colorBy === 'phase') $i = array_search($label, $labels, true);
    else $i = array_search($evKey, $ordered, true);
    $i = max(0, (int) $i);
    $h = $i < count($hues) ? $hues[$i] : fmod(round($i * 137.508), 360);
    return ['fill' => Finale_pdf_rgb($h, .70, .88), 'line' => Finale_pdf_rgb($h, .55, .38)];
};

$title = 'Plan des phases finales — ' . Finale_date_fr($day) . ($type === '1' ? ' (équipes)' : ($type === '0' ? ' (individuels)' : ''));
$pdf = new ResultPDF($title, false);
$pdf->SetAutoPageBreak(false);
/**
 * Phase(s) jouée(s) dans un créneau : « 1/8 », « 1/4 · 1/2 »… La finale et la petite finale sont nommées quand elles
 * sont à des horaires différents ; dans le même créneau : « Finales ». Même règle que slotPhases() (planning.js).
 */
function Finale_slot_phases(array $here)
{
    usort($here, function ($a, $b) { return ($b['level'] <=> $a['level']) ?: ($a['phase'] <=> $b['phase']); });
    $seen = [];
    foreach ($here as $t) $seen[(int) $t['phase'] === 0 ? 'Finale' : ((int) $t['phase'] === 1 ? 'Petite finale' : $t['label'])] = true;
    if (isset($seen['Finale'], $seen['Petite finale'])) {
        unset($seen['Finale'], $seen['Petite finale']);
        $seen['Finales'] = true;
    }
    return implode(' · ', array_keys($seen));
}

$left = $pdf->getMargins()['left'];
$W = $pdf->getPageWidth() - $left - $pdf->getMargins()['right'];
$bottom = $pdf->getPageHeight() - 14;
$labW = 17;       // colonne « Horaire » : heure du créneau et phase jouée ; heure de début des échauffements
$slotH = 14;      // un créneau : deux moitiés de 7 mm (A/B en haut, C/D en bas)
$warmH = 4.5;
$hdrH = 8;

$pdf->SetFont($pdf->FontStd, 'B', 12);
$pdf->Cell($W, 7, $title, 0, 1, 'L');
$pdf->SetFont($pdf->FontStd, '', 8);
$pdf->Cell($W, 4, 'Un match = ' . $S['match_len'] . ' min · planning enregistré dans IANSEO · hachures : bye (qualifié d\'office, ne tire pas) · '
    . 'bord gauche épais : épreuve liée (sans échauffement)', 0, 1, 'L');
$pdf->ln(1);

if (!$tours) {
    $pdf->SetFont($pdf->FontStd, '', 11);
    $pdf->Cell($W, 8, 'Aucun tour placé ce jour-là.', 0, 1);
    $pdf->Output();
    exit;
}

$n = $tMax - $tMin + 1;
$cw = ($W - $labW) / $n;
$x0 = $left + $labW;
$tx = function ($tg) use ($x0, $cw, $tMin) { return $x0 + ($tg - $tMin) * $cw; };

// Distance réglée sur chaque cible ce jour-là (une seule : affichée ; plusieurs : nombre).
$dist = [];
foreach ($tours as $t) {
    foreach ($t['lay']['rows'] as $r) {
        if ($r['off'] === null) continue;
        $dist[$t['place']['start'] + $r['off']][$events[$t['ev']]['dist'] ?: '?'] = true;
    }
}

$header = function () use ($pdf, $left, $labW, $tMin, $tMax, $tx, $cw, $hdrH, $dist) {
    $y = $pdf->GetY();
    $pdf->SetFillColor(230, 236, 244);
    $pdf->SetDrawColor(160);
    $pdf->Rect($left, $y, $labW + ($tMax - $tMin + 1) * $cw, $hdrH, 'DF');
    $pdf->SetFont($pdf->FontStd, 'B', 7);
    $pdf->SetXY($left, $y);
    $pdf->Cell($labW, $hdrH, 'Horaire', 0, 0, 'C');
    for ($tg = $tMin; $tg <= $tMax; $tg++) {
        $pdf->SetFont($pdf->FontStd, 'B', $cw < 6 ? 6 : 8);
        $pdf->SetXY($tx($tg), $y + 0.5);
        $pdf->Cell($cw, 4, (string) $tg, 0, 0, 'C');
        $ds = array_keys($dist[$tg] ?? []);
        $pdf->SetFont($pdf->FontStd, '', 5);
        $pdf->SetXY($tx($tg), $y + 4.3);
        $pdf->Cell($cw, 3, count($ds) > 1 ? count($ds) . ' dist.' : ($ds ? $ds[0] . ' m' : ''), 0, 0, 'C');
    }
    $pdf->SetY($y + $hdrH);
};
$header();

$prev = '';
foreach ($times as $time) {
    $wu = array_values(array_filter($warm, function ($w) use ($time, $prev) { return $w['match'] <= $time && $w['match'] > $prev; }));
    $need = $slotH + ($wu ? $warmH : 0);
    if ($pdf->GetY() + $need > $bottom) { $pdf->AddPage('L'); $header(); }
    $y = $pdf->GetY();

    // Échauffements qui se terminent au début de ce créneau.
    if ($wu) {
        // Heure de début de l'échauffement (la plus tôt s'il y en a plusieurs), puis « échauff. ».
        $starts = array_values(array_unique(array_map(function ($w) { return $w['time']; }, $wu)));
        sort($starts);
        $pdf->SetTextColor(40);
        $pdf->SetFont($pdf->FontStd, 'B', 6.5);
        $pdf->SetXY($left + 0.8, $y);
        $pdf->Cell(7.6, $warmH, $starts[0] . (count($starts) > 1 ? '…' : ''), 0, 0, 'L');
        $pdf->SetTextColor(110);
        $pdf->SetFont($pdf->FontStd, 'I', 5);
        $pdf->Cell($labW - 8.4, $warmH, 'échauff.', 0, 0, 'L');
        foreach ($wu as $w) {
            $col = $colorOf($w['ev']);
            $tgs = [];
            foreach (preg_split('/[,; ]+/', $w['targets']) as $part) {
                if (preg_match('/^(\d+)(?:-(\d+))?$/', $part, $m)) for ($k = intval($m[1]); $k <= intval($m[2] ?? $m[1]); $k++) $tgs[] = $k;
            }
            if (!$tgs) foreach ($w['tour']['lay']['rows'] as $r) if ($r['off'] !== null) $tgs[] = $w['tour']['place']['start'] + $r['off'];
            $tgs = array_values(array_unique(array_filter($tgs, function ($k) use ($tMin, $tMax) { return $k >= $tMin && $k <= $tMax; })));
            if (!$tgs) continue;
            sort($tgs);
            $a = $tgs[0];
            $b = end($tgs);
            $pdf->SetFillColor(...$col['fill']);
            $pdf->SetDrawColor(...$col['line']);
            $pdf->Rect($tx($a) + 0.4, $y + 0.6, ($b - $a + 1) * $cw - 0.8, $warmH - 1.2, 'DF');
            $pdf->SetXY($tx($a) + 0.6, $y + 0.6);
            $pdf->Cell(($b - $a + 1) * $cw - 1.2, $warmH - 1.2, $events[$w['ev']]['code'] . ' ' . $w['time'], 0, 0, 'L');
        }
        $pdf->SetTextColor(0);
        $y += $warmH;
    }

    // Ligne du créneau.
    $pdf->SetDrawColor(190);
    $pdf->Line($left, $y, $left + $labW + $n * $cw, $y);
    for ($tg = $tMin; $tg <= $tMax + 1; $tg++) $pdf->Line($tx($tg), $y, $tx($tg), $y + $slotH);
    // Heure, puis la phase jouée dans une petite étiquette (comme la grille du module).
    $here = array_values(array_filter($tours, function ($t) use ($time) { return $t['place']['time'] === $time; }));
    $ph = Finale_slot_phases($here);
    $pdf->SetFont($pdf->FontStd, 'B', 9);
    $pdf->SetXY($left, $y + 1.5);
    $pdf->Cell($labW, 5, $time, 0, 0, 'C');
    if ($ph !== '') {
        $pdf->SetFont($pdf->FontStd, 'B', 5.5);
        $pw = min($labW - 1.6, $pdf->GetStringWidth($ph) + 2.4);
        $pdf->SetDrawColor(120, 140, 180);
        $pdf->SetTextColor(30, 60, 130);
        $pdf->RoundedRect($left + ($labW - $pw) / 2, $y + 7.3, $pw, 3.4, 1.5, '1111', 'D');
        $pdf->SetXY($left + ($labW - $pw) / 2, $y + 7.3);
        $pdf->Cell($pw, 3.4, $ph, 0, 0, 'C', false, '', 1);
        $pdf->SetTextColor(0);
        $pdf->SetDrawColor(190);
    }

    foreach ($tours as $t) {
        if ($t['place']['time'] !== $time) continue;
        $e = $events[$t['ev']];
        $col = $colorOf($t['ev'], $t['label']);
        $p = $t['place'];
        $lay = $t['lay'];
        $half = $t['mm'] && $p['wave'] !== 'ABCD' ? $p['wave'] : '';
        $bx = $tx($p['start']) + 0.4;
        $by = $y + ($half === 'CD' ? $slotH / 2 : 0) + 0.5;
        $bw = $lay['width'] * $cw - 0.8;
        $bh = ($half ? $slotH / 2 : $slotH) - 1;
        $pdf->SetFillColor(...$col['fill']);
        $pdf->SetDrawColor(...$col['line']);
        $pdf->SetLineWidth(0.35);
        $pdf->Rect($bx, $by, $bw, $bh, 'DF');
        if ($e['parent'] !== '') {   // épreuve liée : bord gauche épais
            $pdf->SetFillColor(...$col['line']);
            $pdf->Rect($bx, $by, 1.2, $bh, 'F');
        }
        $pdf->SetLineWidth(0.1);

        // Cibles qui ne portent que des byes : hachures et « BYE ».
        $onlyBye = [];
        foreach ($lay['rows'] as $r) {
            if ($r['off'] === null) continue;
            $onlyBye[$r['off']] = ($onlyBye[$r['off']] ?? true) && !empty($r['bye']);
        }
        foreach ($onlyBye as $off => $bye) {
            if (!$bye) continue;
            $cx = $tx($p['start'] + $off);
            $pdf->StartTransform();
            $pdf->Rect($cx, $by, $cw, $bh, 'CNZ');
            $pdf->SetDrawColor(140);
            for ($d = -$bh; $d < $cw; $d += 1.6) $pdf->Line($cx + $d, $by + $bh, $cx + $d + $bh, $by);
            $pdf->StopTransform();
            $pdf->SetFont($pdf->FontStd, 'B', 5);
            $pdf->SetXY($cx, $by + $bh - 2.6);
            $pdf->Cell($cw, 2.4, 'BYE', 0, 0, 'C');
        }

        // Texte : épreuve et phase ; dessous, distance et byes (si la place le permet).
        $narrow = $bw < 16;
        $pdf->SetTextColor(0);
        $pdf->SetFont($pdf->FontStd, 'B', $narrow ? 6.5 : 8);
        $pdf->SetXY($bx + ($e['parent'] !== '' ? 1.4 : 0.6), $by + 0.6);
        $label = $narrow ? $t['short'] : ($e['parent'] !== '' ? '» ' : '') . $e['code'] . ' ' . $t['label'] . ($half ? ' ' . ($half === 'AB' ? 'A/B' : 'C/D') : '');
        $pdf->Cell($bw - 1.2, 3.2, $label, 0, 0, 'L', false, '', 1);
        if ($bh > 6) {
            $pdf->SetFont($pdf->FontStd, '', 5.5);
            $pdf->SetXY($bx + ($e['parent'] !== '' ? 1.4 : 0.6), $by + 3.9);
            $sub = $narrow ? $e['code'] : trim(($e['dist'] !== '' ? $e['dist'] . ' m' : '') . ($t['byes'] ? ' · ' . $t['byes'] . ' bye' . ($t['byes'] > 1 ? 's' : '') : ''), ' ·');
            $pdf->Cell($bw - 1.2, 2.6, $sub, 0, 0, 'L', false, '', 1);
        }
    }
    $pdf->SetY($y + $slotH);
    $prev = $time;
}
$pdf->SetDrawColor(190);
$pdf->Line($left, $pdf->GetY(), $left + $labW + $n * $cw, $pdf->GetY());
$pdf->Output();
