/**
 * planning.js — planning des finales (page index.php).
 *
 * Données : action.php?act=load. Un « tour » = une phase d'une épreuve ; sa disposition (cible relative et lettre de
 * chaque ligne) est calculée par le serveur (lib.php, Finale_layout()) pour chaque vague possible : « AB », et pour
 * les phases en double match « CD » et « ABCD ». Ici on ne choisit que le jour, l'heure, la cible de départ et la vague.
 *
 * Contrôles au placement : cibles des finales, cible déjà prise (une moitié A/B ou C/D en double match), ordre des
 * phases (bloquants) ; changement de distance sur une cible, échauffement sur des cibles encore occupées (alertes).
 * Le serveur refait les contrôles bloquants avec la règle native avant d'écrire.
 */
(function () {
    'use strict';

    const CFG = window.FINALE || {};
    const HUES = [210, 25, 140, 285, 48, 340, 180, 95, 0, 255, 120, 60];
    let D = null;                 // données chargées
    let S = null;                 // réglages
    let tours = [], byKey = {}, evByKey = {};
    let orig = {}, cur = {};      // clé du tour → { day, time, start, wave, force } ou null
    let slots = {};               // jour → [heures]
    let day = '';
    let selected = null, drag = null, filter = 'all', colorBy = 'event';
    let saving = false;

    function $(id) { return document.getElementById(id); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
    function clone(o) { return JSON.parse(JSON.stringify(o)); }
    function addMin(hhmm, m) {
        const p = hhmm.split(':');
        const t = (+p[0]) * 60 + (+p[1]) + m;
        return String(Math.floor(((t % 1440) + 1440) % 1440 / 60)).padStart(2, '0') + ':' + String(((t % 60) + 60) % 60).padStart(2, '0');
    }
    function mins(hhmm) { const p = hhmm.split(':'); return (+p[0]) * 60 + (+p[1]); }
    function dateFr(d) { const p = (d || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : d; }
    function dayName(d) {
        try { return new Date(d + 'T12:00:00').toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' }); } catch (e) { return dateFr(d); }
    }
    function ev(t) { return evByKey[t.ev]; }
    function label(t) { return ev(t).code + ' ' + t.label; }
    function writable() { return D && D.canWrite; }
    function lay(t, wave) { return t.layout[wave] || t.layout.AB; }
    function playable(t) { return lay(t, 'AB').width > 0; }
    function visible(t) { return filter === 'all' || String(ev(t).team) === filter; }
    function placeKey(p) { return p.day + ' ' + p.time; }

    /**
     * Fin d'un match placé en $p (HH:MM). IANSEO est maître : sa durée dans IANSEO (Programme, « / durée ») ; sans
     * durée, l'heure du créneau suivant du jour ; en dernier recours la durée des réglages (= la plus fréquente
     * dans IANSEO). Un tour déplacé garde sa durée à l'enregistrement (Finale_apply()).
     */
    function matchEnd(t, p) {
        const len = t.place && t.place.len > 0 ? t.place.len : 0;
        if (len) return addMin(p.time, len);
        // Tour pas encore enregistré : il recevra la durée des réglages. Sans cela, sa fin suivrait le créneau suivant
        // et « Décaler » ne ferait jamais disparaître l'alerte d'échauffement.
        if (changed(t.key)) return addMin(p.time, S.match_len);
        const next = daySlots(p.day).filter(function (h) { return h > p.time; })[0];
        return next || addMin(p.time, S.match_len);
    }

    function api(act, body) {
        return fetch(CFG.action, {
            method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(Object.assign({ act: act, token: CFG.token }, body || {}))
        }).then(function (r) { return r.json(); }).catch(function () { return { error: 1, msg: 'Le serveur n\'a pas répondu.' }; });
    }

    // ── Chargement ──
    function load(keepMsg) {
        return api('load').then(function (d) {
            if (d.error) { msg(esc(d.msg || 'Chargement impossible.'), 'red'); return; }
            D = d; S = d.settings;
            tours = d.tours; byKey = {}; evByKey = {};
            d.events.forEach(function (e) { evByKey[e.key] = e; });
            tours.forEach(function (t) { byKey[t.key] = t; });
            orig = {};
            tours.forEach(function (t) {
                const p = t.place;
                orig[t.key] = (p && p.start > 0 && p.day && p.time) ? { day: p.day, time: p.time, start: p.start, wave: p.wave } : null;
            });
            cur = clone(orig);
            slots = {};
            if (!day || D.days.indexOf(day) < 0) {
                const used = D.days.filter(function (x) { return tours.some(function (t) { return orig[t.key] && orig[t.key].day === x; }); });
                day = used.length ? used[0] : D.days[D.days.length - 1];
            }
            selected = null;
            if (!keepMsg) msg('');
            render();
        });
    }

    /** Premier créneau d'un jour vide : le début des phases finales (réglage) est celui de l'échauffement de la
     *  première phase ; le premier match vient après l'échauffement. */
    function firstSlot(d) { return addMin((S.day_start || {})[d] || S.first_time, D.warmMinutes); }
    function daySlots(d) {
        const set = {};
        (slots[d] || []).forEach(function (h) { set[h] = 1; });
        tours.forEach(function (t) { const p = cur[t.key]; if (p && p.day === d) set[p.time] = 1; });
        let list = Object.keys(set).sort();
        if (!list.length) {
            for (let i = 0; i < 6; i++) list.push(addMin(firstSlot(d), i * S.match_len));
        }
        slots[d] = list;
        return list;
    }

    // ── Occupation des cibles ──
    /** Cibles d'un tour placé : [{ tgt, halves: ['AB'] | ['CD'] | ['AB','CD'] }]. */
    function footprint(t, p) {
        const by = {};
        const rows = lay(t, p.wave).rows;
        Object.keys(rows).forEach(function (m) {
            const r = rows[m];
            if (r.off === null) return;
            const tgt = p.start + r.off;
            by[tgt] = by[tgt] || {};
            (r.half ? [r.half] : ['AB', 'CD']).forEach(function (h) { by[tgt][h] = 1; });
        });
        return Object.keys(by).map(function (k) { return { tgt: +k, halves: Object.keys(by[k]) }; });
    }
    function occupancy(d, time, exclude) {
        const occ = {};
        tours.forEach(function (t) {
            const p = cur[t.key];
            if (!p || t.key === exclude || p.day !== d || p.time !== time) return;
            footprint(t, p).forEach(function (f) {
                occ[f.tgt] = occ[f.tgt] || {};
                f.halves.forEach(function (h) { occ[f.tgt][h] = t.key; });
            });
        });
        return occ;
    }
    /**
     * Tours qui doivent se tirer avant t : les phases précédentes de son épreuve, et pour une épreuve liée (places
     * 5–8…) le tour de l'épreuve mère qui l'alimente (lib.php, Finale_link_events()).
     */
    function preds(t) {
        const e = ev(t);
        return tours.filter(function (o) {
            return (o.ev === t.ev && o.level > t.level) || (e.parent && o.ev === e.parent && o.phase === e.feed);
        });
    }
    /** Tours qui doivent se tirer après t : phases suivantes, et toute épreuve fille que t alimente. */
    function succs(t) {
        return tours.filter(function (o) {
            const oe = ev(o);
            return (o.ev === t.ev && o.level < t.level) || (oe.parent === t.ev && oe.feed === t.phase);
        });
    }
    /** Tous les tours qui découlent de $t, de proche en proche : phases suivantes, épreuves liées et leurs phases. */
    function descendants(t) {
        const seen = {}, out = [], todo = [t];
        while (todo.length) {
            succs(todo.shift()).forEach(function (o) {
                if (seen[o.key]) return;
                seen[o.key] = true;
                out.push(o);
                todo.push(o);
            });
        }
        return out;
    }

    /**
     * Supprime un créneau du jour. S'il porte des matchs, ils sont retirés de la grille avec tout ce qui en découle
     * (phases suivantes, épreuves liées), et leurs échauffements avec eux, après confirmation. Rien n'est écrit dans
     * IANSEO avant « Enregistrer » ; « Annuler les modifications » remet tout.
     */
    function deleteSlot(day, time) {
        if (!writable()) return;
        const here = tours.filter(function (t) { const p = cur[t.key]; return p && p.day === day && p.time === time; });
        const locked = here.filter(function (t) { return !t.managed; });
        if (locked.length) {
            alert('Ce créneau porte ' + locked.map(label).join(', ') + ' (poules ou round robin, gérés par les écrans d\'IANSEO) : il ne peut pas être supprimé ici.');
            return;
        }
        const gone = {};
        here.forEach(function (t) { gone[t.key] = t; });
        here.forEach(function (t) {
            descendants(t).forEach(function (o) { if (cur[o.key] && o.managed) gone[o.key] = o; });
        });
        const after = Object.keys(gone).map(function (k) { return gone[k]; }).filter(function (t) { return here.indexOf(t) < 0; });
        if (here.length) {
            const when = (cur[here[0].key] || {}).time || time;
            const text = '⚠ Attention : supprimer le créneau de ' + when + ' (' + dateFr(day) + ') retire de la grille :\n\n'
                + '• les matchs de ce créneau : ' + here.map(label).join(', ') + '\n'
                + (after.length ? '• et tout ce qui en découle : ' + after.map(function (t) { const p = cur[t.key]; return label(t) + ' (' + p.time + (p.day !== day ? ', ' + dateFr(p.day) : '') + ')'; }).join(', ') + '\n' : '')
                + '\nLeurs échauffements partent avec eux. Les tours retirés reviennent dans « Tours à placer ».\n'
                + 'Rien n\'est écrit dans IANSEO avant « Enregistrer » (« Annuler les modifications » remet tout).\n\nSupprimer ce créneau ?';
            if (!confirm(text)) return;
        }
        Object.keys(gone).forEach(function (k) { cur[k] = null; });
        slots[day] = daySlots(day).filter(function (h) { return h !== time; });
        if (here.length) msg('Créneau de ' + time + ' supprimé : ' + Object.keys(gone).length + ' tour' + (Object.keys(gone).length > 1 ? 's' : '') + ' retiré' + (Object.keys(gone).length > 1 ? 's' : '') + ' de la grille. Enregistrez pour l\'appliquer dans IANSEO.', 'orange');
        render();
    }

    /**
     * Décale de $delta minutes le créneau $time du jour et tous les suivants (matchs et échauffements, qui suivent
     * leur match) : correction proposée quand un échauffement commence alors que des cibles sont encore prises.
     * Les écarts entre créneaux sont gardés. Rien n'est écrit dans IANSEO avant « Enregistrer ».
     */
    function shiftFrom(day, time, delta) {
        if (!writable() || !(delta > 0)) return;
        const list = daySlots(day);
        const later = list.filter(function (h) { return h >= time; });
        if (!later.length) return;
        if (mins(later[later.length - 1]) + delta > 23 * 60 + 59) { msg('Décalage impossible : le dernier créneau sortirait de la journée.', 'red'); return; }
        const save = clone(cur), saveSlots = list.slice();
        tours.forEach(function (t) { const p = cur[t.key]; if (p && p.day === day && p.time >= time) p.time = addMin(p.time, delta); });
        slots[day] = list.map(function (h) { return h >= time ? addMin(h, delta) : h; });
        const bad = invalid();
        if (bad) { cur = save; slots[day] = saveSlots; msg('Décalage refusé : ' + esc(bad), 'red'); render(); return; }
        msg('Créneau de ' + time + ' et suivants (' + later.length + ' créneau' + (later.length > 1 ? 'x' : '') + ') décalés de +' + delta
            + ' min ; les échauffements suivent leurs matchs. Enregistrez pour l\'appliquer dans IANSEO.', 'orange');
        render();
    }

    /** « perdants des 1/4 de DREHCL » pour une épreuve liée, sinon ''. */
    function linkText(e) {
        if (!e.parent) return '';
        return (e.winners ? 'gagnants' : 'perdants') + (e.feedLabel ? ' des ' + e.feedLabel : '') + ' de ' + evByKey[e.parent].code;
    }
    /** Épreuves dans l'ordre d'affichage : chaque épreuve mère suivie de ses épreuves liées. */
    function eventsOrdered() {
        const out = [];
        const add = function (e) {
            out.push(e);
            D.events.filter(function (k) { return k.parent === e.key; }).forEach(add);
        };
        D.events.filter(function (e) { return !e.parent; }).forEach(add);
        return out;
    }

    /** Distance réglée sur chaque cible ce jour-là : cible → { distance: [heures] } (hors tour exclu). */
    function distMap(d, exclude) {
        const map = {};
        tours.forEach(function (t) {
            const p = cur[t.key];
            if (!p || p.day !== d || t.key === exclude) return;
            const dist = ev(t).dist || '?';
            footprint(t, p).forEach(function (f) {
                map[f.tgt] = map[f.tgt] || {};
                (map[f.tgt][dist] = map[f.tgt][dist] || []).push(p.time);
            });
        });
        return map;
    }

    /** Le tour t peut-il aller là ? { ok, warn, msg } */
    function check(t, d, time, start, wave) {
        const l = lay(t, wave);
        const end = start + l.width - 1;
        if (!l.width) return { ok: false, msg: label(t) + ' : aucun match à tirer.' };
        if (start < S.tgt_first || end > S.tgt_last) {
            return { ok: false, msg: label(t) + ' occupe ' + l.width + ' cible' + (l.width > 1 ? 's' : '') + ' : il ne tient pas à partir de la cible ' + start + ' (cibles des finales ' + S.tgt_first + '–' + S.tgt_last + ').' };
        }
        const occ = occupancy(d, time, t.key);
        const fp = footprint(t, { start: start, wave: wave });
        for (const f of fp) {
            const o = occ[f.tgt];
            if (!o) continue;
            for (const h of f.halves) {
                if (o[h]) {
                    const other = byKey[o[h]];
                    const shared = t.mm && other.mm;
                    return { ok: false, msg: 'Cible ' + f.tgt + (shared ? ' (' + (h === 'AB' ? 'A/B' : 'C/D') + ')' : '') + ' déjà prise par ' + label(other) + ' à ' + time + '.'
                        + (shared && f.halves.length === 1 ? ' Essayez l\'autre moitié de la cible.' : '') };
                }
            }
        }
        const k = d + ' ' + time;
        for (const o of preds(t)) {
            const p = cur[o.key];
            if (p && placeKey(p) >= k) return { ok: false, msg: label(o) + ' se tire le ' + dateFr(p.day) + ' à ' + p.time + ' : placez ' + label(t) + ' dans un créneau suivant.' };
        }
        for (const o of succs(t)) {
            const p = cur[o.key];
            if (p && placeKey(p) <= k) return { ok: false, msg: label(o) + ' est déjà le ' + dateFr(p.day) + ' à ' + p.time + ' : ' + label(t) + ' doit se tirer avant.' };
        }
        const dm = distMap(d, t.key);
        const dist = ev(t).dist || '?';
        for (const f of fp) {
            const others = Object.keys(dm[f.tgt] || {}).filter(function (x) { return x !== dist; });
            if (others.length) return { ok: true, warn: true, msg: 'Cible ' + f.tgt + ' réglée à ' + others[0] + ' m un autre créneau : il faudra déplacer la butte pour ' + dist + ' m.' };
        }
        return { ok: true, msg: label(t) + ' : cibles ' + start + '–' + end + ' à ' + time + '.' };
    }

    function changed(k) {
        const a = orig[k], b = cur[k];
        if (b && b.force) return true;
        return JSON.stringify(a || null) !== JSON.stringify(b ? { day: b.day, time: b.time, start: b.start, wave: b.wave } : null);
    }
    /** Un tour de l'épreuve sera-t-il écrit ? (le module ne crée d'échauffement que pour ces épreuves) */
    function evChanged(evKey) {
        return tours.some(function (t) { return t.ev === evKey && t.managed && changed(t.key) && cur[t.key]; });
    }
    function changes() {
        return tours.filter(function (t) { return t.managed && changed(t.key); }).map(function (t) {
            const p = cur[t.key];
            return { tour: t.key, day: p ? p.day : '', time: p ? p.time : '', start: p ? p.start : 0, wave: p ? p.wave : 'AB' };
        });
    }

    /** Points à vérifier (non bloquants). */
    function alerts() {
        const out = [];
        D.days.forEach(function (d) {
            const dm = distMap(d, null);
            Object.keys(dm).sort(function (a, b) { return a - b; }).forEach(function (tg) {
                const ds = Object.keys(dm[tg]);
                if (ds.length > 1) out.push(dateFr(d) + ', cible ' + tg + ' : ' + ds.map(function (x) { return x + ' m'; }).join(' puis ') + ' (butte à déplacer).');
            });
        });
        tours.forEach(function (t) {
            const p = cur[t.key];
            if (p) {
                // Tour précédent immédiat (ex. les 1/2 pour l'or et le bronze).
                const before = preds(t).filter(playable).sort(function (a, b) { return a.level - b.level; })[0];
                if (before && !cur[before.key]) out.push(label(t) + ' est placé mais pas ' + label(before) + '.');
                // Ordre déjà faux dans IANSEO (la grille l'interdit, l'écran natif non).
                preds(t).forEach(function (o) {
                    const q = cur[o.key];
                    if (q && placeKey(q) >= placeKey(p)) out.push(label(t) + ' (' + dateFr(p.day) + ' ' + p.time + ') se tire avant ou en même temps que ' + label(o) + ' (' + q.time + ')'
                        + (o.ev !== t.ev ? ', qui l\'alimente' : '') + '.');
                });
            }
            // Tour sans personne (byes en amont, tableau trop grand) mais placé dans IANSEO : il garde des cibles pour rien.
            if (p && !playable(t)) { out.push(label(t) + ' : personne ne tire ce tour (byes en amont), mais IANSEO lui garde des cibles à ' + p.time + ' ; retirez-le de la grille (case grisée, croix ×) pour les libérer.'); return; }
            if (p && t.place && !t.place.regular && !changed(t.key)) out.push(label(t) + ' : cibles saisies autrement dans IANSEO (le module ne les réécrit que si vous déplacez le tour, ou « Réécrire » dans son panneau).');
            if (!p && t.place && t.place.time && !t.place.start && playable(t)) out.push(label(t) + ' : horaire ' + dateFr(t.place.day) + ' ' + t.place.time + ' dans IANSEO, mais pas de cible.');
        });
        // Échauffement d'IANSEO sans match (épreuve retirée…) : il reste dans IANSEO tant qu'on ne le supprime pas.
        D.warmups.forEach(function (w) {
            const t = tours.find(function (x) { const o = orig[x.key]; return x.ev === w.ev && o && o.day === w.day && o.time === w.match; });
            if (!t && isOrphan(w)) out.push('Échauffement ' + evByKey[w.ev].code + ' (' + dateFr(w.day) + ' ' + w.time + ') : plus aucun match de l\'épreuve à '
                + w.match + '. Il est supprimé au prochain enregistrement de cette épreuve, ou tout de suite par « Supprimer les échauffements orphelins » (page Contrôles).');
        });
        // Échauffement saisi dans IANSEO pour une épreuve liée : il ne devrait pas exister.
        D.warmups.forEach(function (w) {
            const e = evByKey[w.ev];
            if (e && e.parent) out.push('Échauffement ' + e.code + ' (' + dateFr(w.day) + ' ' + w.time + ') : épreuve liée (' + linkText(e)
                + '), ses archers sortent d\'un match ; à supprimer dans Finales › Échauffement d\'IANSEO si inutile.');
        });
        // Échauffement avant le premier match de chaque épreuve, sur les cibles de ce match.
        const wm = D.warmMinutes;
        if (wm > 0) {
            D.events.forEach(function (e) {
                let first = null, ft = null;
                tours.forEach(function (t) {
                    const p = cur[t.key];
                    if (t.ev === e.key && p && (!first || placeKey(p) < placeKey(first))) { first = p; ft = t; }
                });
                if (!first) return;
                const mine = footprint(ft, first).map(function (f) { return f.tgt; });
                // Échauffement déjà saisi dans IANSEO pour ce match : son heure de début ; sinon celui que le module créera.
                const native = D.warmups.find(function (w) { return w.ev === e.key && w.day === first.day && w.match === first.time; });
                // Pas d'échauffement d'IANSEO : le module n'en crée que pour une épreuve modifiée, jamais pour une épreuve liée.
                if (!native && !e.parent && !evChanged(e.key)) {
                    out.push('Échauffement manquant : ' + e.code + ' n\'a pas d\'échauffement avant son premier match (' + label(ft) + ', '
                        + dateFr(first.day) + ' ' + first.time + '). À créer dans IANSEO : Compétition › Horaire des entraînements.');
                    return;
                }
                if (!native && e.parent) return;
                if (e.parent) return;   // échauffement d'une épreuve liée : déjà signalé comme à supprimer
                const ws = native ? mins(native.time) : mins(first.time) - wm, we = mins(first.time);
                if (ws >= we) return;
                // Matchs d'autres épreuves encore en cours sur ces cibles quand l'échauffement commence. Correction proposée :
                // décaler le créneau du match (et tous les suivants du jour) pour que l'échauffement commence à la fin
                // du dernier de ces matchs ; l'échauffement suit son match.
                const parts = [];
                let free = 0;
                tours.forEach(function (o) {
                    const p = cur[o.key];
                    if (!p || o.ev === e.key || p.day !== first.day) return;
                    const end = matchEnd(o, p);   // durée du match dans IANSEO, sinon créneau suivant
                    const os = mins(p.time), oe = mins(end);
                    if (os >= we || oe <= ws) return;
                    const busy = footprint(o, p).map(function (f) { return f.tgt; }).filter(function (x) { return mine.indexOf(x) >= 0; });
                    if (!busy.length) return;
                    parts.push('cible' + (busy.length > 1 ? 's ' : ' ') + busy.join(', ') + ' encore prise' + (busy.length > 1 ? 's' : '') + ' par ' + label(o) + ' jusqu\'à ' + end);
                    if (os < ws) free = Math.max(free, oe);   // un match qui commence pendant l'échauffement ne se règle pas en décalant
                });
                if (parts.length) {
                    const delta = free > ws ? free - ws : 0;
                    out.push({ text: 'Échauffement ' + e.code + ' (' + addMin(first.time, ws - we) + '–' + first.time + ') : ' + parts.join(' ; ') + '.',
                        fix: delta ? { day: first.day, time: first.time, delta: delta } : null });
                }
            });
        }
        return out;
    }

    // ── Échauffements ──
    /** Cibles d'un échauffement d'IANSEO (« 3-10 », « 5 », « 1-2, 7-8 »). */
    function parseTargets(s) {
        const out = [];
        String(s || '').split(/[,; ]+/).forEach(function (part) {
            const m = part.match(/^(\d+)(?:-(\d+))?$/);
            if (!m) return;
            for (let t = +m[1]; t <= +(m[2] || m[1]) && out.length < 999; t++) out.push(t);
        });
        return out;
    }

    /**
     * Échauffements à afficher, d'après le planning en cours (pas encore enregistré compris) :
     *  - ceux d'IANSEO, qui suivent leur match quand le tour change d'heure (comme à l'enregistrement) ;
     *  - celui que le module créera avant le premier match d'une épreuve qui n'en a pas.
     * @return [{ ev, day, start, end, targets, native }]
     */
    /** Échauffement d'IANSEO sans match de son épreuve à son créneau (épreuve retirée, match supprimé…) ? */
    function isOrphan(w) {
        return !tours.some(function (x) { const p = cur[x.key]; return x.ev === w.ev && p && p.day === w.day && p.time === w.match; });
    }
    function warmups() {
        const out = [];
        const covered = {};
        D.warmups.forEach(function (w) {
            const t = tours.find(function (x) { const o = orig[x.key]; return x.ev === w.ev && o && o.day === w.day && o.time === w.match; });
            const p = t ? cur[t.key] : null;
            if (t && !p) return;   // tour retiré de la grille : son échauffement sera supprimé à l'enregistrement
            if (!t && isOrphan(w)) return;   // déjà sans match dans IANSEO : signalé dans « À vérifier »
            const day = p ? p.day : w.day, end = p ? p.time : w.match;
            const len = mins(w.match) - mins(w.time);
            // Il suit aussi son tour sur les cibles : même décalage (comme à l'enregistrement, Finale_warmups_follow()).
            const dt = p ? p.start - orig[t.key].start : 0;
            let tg = parseTargets(w.targets).map(function (x) { return x + dt; }).filter(function (x) { return x > 0; });
            if (!tg.length && t) tg = footprint(t, p).map(function (f) { return f.tgt; });
            if (t) covered[t.key] = true;
            out.push({ ev: w.ev, day: day, start: addMin(end, -len), end: end, targets: tg, native: true });
        });
        if (D.warmMinutes > 0) {
            // Pas d'échauffement pour une épreuve liée : ses archers sortent d'un match de l'épreuve mère.
            D.events.filter(function (e) { return !e.parent && evChanged(e.key); }).forEach(function (e) {
                let ft = null;
                tours.forEach(function (t) {
                    const p = cur[t.key];
                    if (t.ev === e.key && p && (!ft || placeKey(p) < placeKey(cur[ft.key]))) ft = t;
                });
                if (!ft || covered[ft.key]) return;
                const p = cur[ft.key];
                if (out.some(function (w) { return w.ev === e.key && w.day === p.day && w.end === p.time; })) return;
                out.push({ ev: e.key, day: p.day, start: addMin(p.time, -D.warmMinutes), end: p.time,
                    targets: footprint(ft, p).map(function (f) { return f.tgt; }), native: false });
            });
        }
        return out;
    }

    /**
     * Phase(s) jouée(s) dans un créneau, pour la colonne des horaires : « 1/8 », « 1/4 · 1/2 »… La finale et la petite
     * finale sont nommées quand elles sont à des horaires différents ; dans le même créneau : « Finales ».
     */
    function slotPhases(here) {
        const seen = {};
        here.slice().sort(function (a, b) { return b.level - a.level || a.phase - b.phase; }).forEach(function (t) {
            seen[t.phase === 0 ? 'Finale' : t.phase === 1 ? 'Petite finale' : t.label] = true;
        });
        if (seen['Finale'] && seen['Petite finale']) {
            delete seen['Finale'];
            delete seen['Petite finale'];
            seen['Finales'] = true;
        }
        return Object.keys(seen).join(' · ');
    }

    /** Ligne des échauffements qui se terminent au début du créneau $time (barres par groupe de cibles consécutives). */
    function warmRow(list, tpl) {
        if (!list.length) return '';
        // Heure de début de l'échauffement dans la colonne des horaires (la plus tôt, s'il y en a plusieurs ;
        // le détail de chacun reste au survol des barres).
        const starts = list.map(function (w) { return w.start; }).filter(function (v, i, a) { return a.indexOf(v) === i; }).sort();
        let html = '<div class="fi-warm" style="' + tpl + '"><div class="fi-lab fi-muted" title="' + esc('Échauffement : ' + starts.join(', ')) + '">'
            + '<b>' + esc(starts[0]) + (starts.length > 1 ? '…' : '') + '</b><i>échauff.</i></div>';
        list.forEach(function (w) {
            const e = evByKey[w.ev];
            const tg = w.targets.filter(function (x) { return x >= S.tgt_first && x <= S.tgt_last; }).sort(function (a, b) { return a - b; });
            const runs = [];
            tg.forEach(function (x) { const r = runs[runs.length - 1]; if (r && x === r[1] + 1) r[1] = x; else runs.push([x, x]); });
            const title = 'Échauffement ' + e.code + ' ' + w.start + '–' + w.end + ' (' + (mins(w.end) - mins(w.start)) + ' min)'
                + (w.native ? ', enregistré dans IANSEO' : ', créé à l\'enregistrement du planning');
            runs.forEach(function (r) {
                html += '<div class="fi-wb' + (w.native ? '' : ' plan') + '" style="--h:' + hueOf({ ev: w.ev, label: '' }) + ';grid-column:' + (r[0] - S.tgt_first + 2) + ' / span ' + (r[1] - r[0] + 1) + '" title="' + esc(title) + '">'
                    + esc(e.code) + ' ' + esc(w.start) + '</div>';
            });
        });
        return html + '</div>';
    }

    // ── Affichage ──
    /** Teinte n° i : la palette, puis l'angle d'or pour rester distinct quand il y a beaucoup d'épreuves. */
    function hue(i) { return i < HUES.length ? HUES[i] : Math.round(i * 137.508) % 360; }
    function hueOf(t) {
        let keys, key;
        if (colorBy === 'dist') { keys = D.events.map(function (e) { return e.dist; }).filter(function (v, i, a) { return a.indexOf(v) === i; }); key = ev(t).dist; }
        else if (colorBy === 'phase') { keys = tours.map(function (x) { return x.label; }).filter(function (v, i, a) { return a.indexOf(v) === i; }); key = t.label; }
        // Famille : une épreuve liée prend la couleur de sa mère.
        else if (colorBy === 'family') { keys = D.events.filter(function (e) { return !e.parent; }).map(function (e) { return e.key; }); key = ev(t).family; }
        // Épreuve : une couleur par catégorie.
        else { keys = eventsOrdered().map(function (e) { return e.key; }); key = t.ev; }
        return hue(Math.max(0, keys.indexOf(key)));
    }
    function sub(t) {
        const e = ev(t);
        return t.matches + ' match' + (t.matches > 1 ? 's' : '') + (t.byes ? ' dont ' + t.byes + ' bye' + (t.byes > 1 ? 's' : '') : '')
            + ' · ' + lay(t, 'AB').width + ' cible' + (lay(t, 'AB').width > 1 ? 's' : '') + (e.dist ? ' · ' + e.dist + ' m' : '');
    }
    function card(t, inGrid) {
        const p = cur[t.key];
        const e = ev(t);
        const cls = ['fi-b'];
        if (selected === t.key) cls.push('sel');
        if (!visible(t)) cls.push('dim');
        if (changed(t.key)) cls.push('chg');
        if (!t.managed) cls.push('locked');
        if (t.place && !t.place.regular && !changed(t.key) && p) cls.push('irr');
        if (e.parent) cls.push('kid');
        let style = '--h:' + hueOf(t);
        let body;
        if (inGrid) {
            const l = lay(t, p.wave);
            const half = t.mm && p.wave !== 'ABCD' ? p.wave : '';
            if (half) cls.push('half');
            if (l.width <= 2) cls.push('one');
            if (!l.width) cls.push('ghost');   // personne ne tire ce tour : une case grisée, pour pouvoir le retirer
            style += ';grid-column:' + (p.start - S.tgt_first + 2) + ' / span ' + Math.max(1, l.width) + ';grid-row:' + (half === 'CD' ? '2' : half === 'AB' ? '1' : '1 / span 2');
            // Case étroite : la phase en gros, l'épreuve en dessous.
            body = l.width <= 2
                ? '<span class="t">' + esc(t.short) + '</span><span class="s">' + esc(e.code) + '</span>'
                : half
                    // Demi-case (double match) : une seule ligne, le détail est au survol.
                    ? '<span class="t">' + esc(label(t)) + ' <small>' + (half === 'AB' ? 'A/B' : 'C/D') + '</small></span>'
                    : '<span class="t">' + esc(label(t)) + '</span><span class="s">' + esc((e.dist ? e.dist + ' m' : '') + (t.byes ? ' · ' + t.byes + ' bye' + (t.byes > 1 ? 's' : '') : '')) + '</span>';
        } else {
            body = '<span class="t">' + (e.parent ? '→ ' : '') + esc(label(t)) + '</span><span class="s">' + esc(sub(t)) + '</span>'
                + (t.place && t.place.time && !t.place.start ? '<span class="s">IANSEO : ' + esc(dateFr(t.place.day) + ' ' + t.place.time) + ', sans cible</span>' : '');
        }
        const title = e.name + ' — ' + t.label + ' · ' + sub(t) + (e.parent ? ' · épreuve liée : ' + linkText(e) + ', sans échauffement' : '') + (p ? ' · ' + dateFr(p.day) + ' ' + p.time + ', cibles ' + p.start + '–' + (p.start + lay(t, p.wave).width - 1) : '');
        return '<div class="' + cls.join(' ') + '" draggable="' + (writable() && t.managed ? 'true' : 'false') + '" data-id="' + esc(t.key) + '" style="' + style + '" title="' + esc(title) + '">'
            + (inGrid ? byeMarks(t, p) : '')
            + body + (inGrid && writable() && t.managed ? '<button class="x" data-remove="' + esc(t.key) + '" title="Retirer de la grille">×</button>' : '') + '</div>';
    }
    /** Hachures sur les cibles d'un tour qui ne portent que des byes (personne n'y tire ce tour). */
    /** Décalages (depuis la 1re cible du tour) des cibles qui ne portent que des byes. */
    function byeOffsets(t, wave) {
        const l = lay(t, wave);
        if (!t.byes || !l.width) return [];
        const onlyBye = {};
        Object.keys(l.rows).forEach(function (m) {
            const r = l.rows[m];
            if (r.off === null) return;
            onlyBye[r.off] = (onlyBye[r.off] !== false) && !!r.bye;
        });
        return Object.keys(onlyBye).filter(function (o) { return onlyBye[o]; }).map(Number).sort(function (a, b) { return a - b; });
    }
    function byeMarks(t, p) {
        const l = lay(t, p.wave);
        return byeOffsets(t, p.wave).map(function (o) {
            return '<span class="fi-bye" style="left:' + (o / l.width * 100) + '%;width:' + (100 / l.width) + '%" title="Cible ' + (p.start + +o) + ' : bye (qualifié d\'office, ne tire pas ce tour)">'
                // Sur la 1re cible, la mention chevaucherait le nom du tour : hachures seules.
                + (o > 0 || l.width === 1 ? '<b>bye</b>' : '') + '</span>';
        }).join('');
    }

    function render() {
        if (!D) return;
        // Jours.
        $('fi-day').innerHTML = D.days.map(function (d) {
            const n = tours.filter(function (t) { return cur[t.key] && cur[t.key].day === d; }).length;
            return '<option value="' + d + '"' + (d === day ? ' selected' : '') + '>' + esc(dayName(d)) + (n ? ' (' + n + ')' : '') + '</option>';
        }).join('');
        $('fi-info').innerHTML = 'Un match = <b>' + S.match_len + ' min</b>' + (S.len_source === 'ianseo' ? ' (IANSEO)' : ' (aucune durée dans IANSEO)') + ' · cibles ' + S.tgt_first + '–' + S.tgt_last
            + ' · échauffement ' + (D.warmMinutes ? S.warm_ends + ' volée' + (S.warm_ends > 1 ? 's' : '') + ' (' + D.warmMinutes + ' min)' : 'non') + ' <a href="./reglages.php">(modifier)</a>';

        // Tours à placer, par épreuve ; une épreuve liée vient juste sous sa mère, en retrait.
        let pool = '';
        eventsOrdered().forEach(function (e) {
            const list = tours.filter(function (t) { return t.ev === e.key && t.managed && !cur[t.key] && playable(t) && visible(t); });
            if (!list.length) return;
            pool += '<div class="fi-ev' + (e.parent ? ' kid' : '') + '" style="--depth:' + (e.depth || 0) + '"><div class="fi-ev-t">' + (e.parent ? '→ ' : '') + esc(e.code)
                + ' <span class="fi-muted">' + esc(e.name) + (e.team ? ' · équipes' : '') + '</span>'
                + (e.parent ? '<br><span class="fi-link">liée : ' + esc(linkText(e)) + ', pas d\'échauffement</span>' : '') + '</div>'
                + list.map(function (t) { return card(t, false); }).join('') + '</div>';
        });
        $('fi-pool').classList.toggle('empty', !pool);   // tout placé : le bandeau tient sur une ligne
        $('fi-pool-list').innerHTML = pool || '<p class="fi-muted">' + (tours.length ? 'Tout est placé.' : 'Aucune épreuve n\'a de phases finales.') + '</p>';

        // Grille du jour.
        const list = daySlots(day);
        const cols = S.tgt_last - S.tgt_first + 1;
        const tpl = '--cols:' + cols + ';grid-template-columns:80px repeat(' + cols + ', minmax(30px, 1fr))';
        const dm = distMap(day, null);
        let html = '<div class="fi-slot fi-hdr" style="' + tpl + '"><div class="fi-lab">Horaire</div>';
        for (let tg = S.tgt_first; tg <= S.tgt_last; tg++) {
            const ds = Object.keys(dm[tg] || {});
            // Une distance : affichée ; plusieurs dans la journée : signalées (détail au survol).
            html += '<div class="fi-th' + (ds.length > 1 ? ' bad' : '') + '" style="grid-column:' + (tg - S.tgt_first + 2) + '"'
                + (ds.length > 1 ? ' title="' + esc(ds.join(' m, ') + ' m dans la journée') + '"' : '') + '>' + tg
                + '<small>' + (ds.length > 1 ? ds.length + ' dist.' : ds.length ? esc(ds[0]) + ' m' : '&nbsp;') + '</small></div>';
        }
        html += '</div>';
        // Échauffements du jour, rangés avant le premier créneau qui commence à leur fin (ou après).
        const wu = warmups().filter(function (w) { return w.day === day && visible({ ev: w.ev }); });
        list.forEach(function (time, i) {
            const prev = i ? list[i - 1] : '';
            html += warmRow(wu.filter(function (w) { return w.end <= time && w.end > prev; }), tpl);
            const here = tours.filter(function (t) { const p = cur[t.key]; return p && p.day === day && p.time === time; });
            const ph = slotPhases(here);
            html += '<div class="fi-slot" data-time="' + time + '" style="' + tpl + '"><div class="fi-lab"><div class="fi-when"><button class="fi-time" data-edit="' + time + '" title="Changer l\'heure de ce créneau">' + time + '</button>'
                + (ph ? '<small class="fi-ph" title="' + esc(ph) + '">' + esc(ph) + '</small>' : '') + '</div>'
                + (writable() && list.length > 1 ? '<button class="x" data-delslot="' + time + '" title="' + (here.length
                    ? 'Supprimer ce créneau : ses matchs et tout ce qui en découle sont retirés de la grille'
                    : 'Supprimer ce créneau vide') + '">×</button>' : '') + '</div>';
            for (let tg = S.tgt_first; tg <= S.tgt_last; tg++) html += '<div class="fi-cell" style="grid-column:' + (tg - S.tgt_first + 2) + '"></div>';
            here.forEach(function (t) { html += card(t, true); });
            html += '</div>';
        });
        $('fi-grid').innerHTML = html;
        $('fi-grid').style.minWidth = (80 + cols * 30) + 'px';

        // Compteurs, alertes, panneau du tour sélectionné.
        const managed = tours.filter(function (t) { return t.managed && playable(t); });
        const placed = managed.filter(function (t) { return cur[t.key]; }).length;
        const ch = changes();
        const al = alerts();
        $('k-placed').textContent = placed;
        $('k-left').textContent = managed.length - placed;
        $('k-changed').textContent = ch.length;
        $('k-alerts').textContent = al.length;
        $('fi-alerts').innerHTML = al.length
            ? '<details class="fi-banner fi-orange"' + (al.length <= 6 ? ' open' : '') + '><summary><b>À vérifier</b> (' + al.length + ') — rien n\'est bloqué, l\'organisateur et l\'arbitre décident</summary><ul>'
                + al.map(function (a) {
                    if (typeof a === 'string') return '<li>' + esc(a) + '</li>';
                    const f = a.fix;
                    return '<li>' + esc(a.text) + (f && writable()
                        ? ' <button class="ghost small" data-shiftday="' + f.day + '" data-shifttime="' + f.time + '" data-shiftdelta="' + f.delta + '">Décaler '
                            + f.time + ' et la suite de +' + f.delta + ' min</button>'
                        : '') + '</li>';
                }).join('') + '</ul></details>'
            : '';
        $('fi-apply').disabled = !ch.length || !writable();
        $('fi-reset').disabled = !ch.length;
        $('fi-clear').disabled = !writable();
        $('fi-auto-open').disabled = !writable();
        $('fi-save').hidden = !ch.length || !writable();
        $('fi-save-n').textContent = ch.length + ' modification' + (ch.length > 1 ? 's' : '');
        renderCounts();
        renderSelection();
        renderUndo();
    }

    /** Tableau « Effectifs par épreuve » : inscrits, 1re phase, contenu du premier tour, 1re phase conseillée. */
    function renderCounts() {
        let warn = 0;
        const rows = eventsOrdered().filter(function (e) { return filter === 'all' || String(e.team) === filter; }).map(function (e) {
            const s = e.summary;
            let advice = '—', cls = '';
            if (s.fit !== null) {
                const fitPlaces = s.fit * 2;
                if (fitPlaces < s.places) { advice = s.fitLabel + ' suffit'; cls = 'orange'; warn++; }
                else if (fitPlaces > s.places) { advice = s.fitLabel + ' pour prendre tout le monde (' + (s.participants - s.places) + ' éliminé(s) à l\'issue des qualifications)'; }
                else { advice = '✓'; cls = 'ok'; }
            }
            const link = e.team ? CFG.links.eventsTeam : CFG.links.eventsInd;
            return '<tr' + (e.parent ? ' class="kid"' : '') + '><td>' + (e.parent ? '→ ' : '') + '<b>' + esc(e.code) + '</b> <span class="fi-muted">' + esc(e.name) + '</span>'
                + (e.parent ? '<br><span class="fi-link">' + esc(linkText(e)) + '</span>' : '') + '</td>'
                + '<td>' + (e.team ? 'équipes' : 'individuel') + '</td>'
                + '<td class="num"><b>' + s.participants + '</b></td>'
                + '<td>' + esc(s.firstLabel) + ' <span class="fi-muted">(' + s.places + ' places)</span></td>'
                + '<td>' + s.matches + ' match' + (s.matches > 1 ? 's' : '') + (s.byes ? ' · ' + s.byes + ' bye' + (s.byes > 1 ? 's' : '') : '')
                + (s.void ? ' · <span class="b orange">' + s.void + ' sans personne</span>' : '') + '</td>'
                + '<td>' + (cls ? '<span class="b ' + cls + '">' + esc(advice) + '</span>' : '<span class="fi-muted">' + esc(advice) + '</span>')
                + (cls === 'orange' ? ' <a href="' + esc(link) + '">changer</a>' : '') + '</td></tr>';
        });
        $('fi-counts-table').innerHTML = rows.length
            ? '<table class="fi-table"><tr><th>Épreuve</th><th>Type</th><th class="num">Inscrits</th><th>1re phase</th><th>Premier tour</th><th>1re phase conseillée</th></tr>' + rows.join('') + '</table>'
            : '<p class="fi-muted">Aucune épreuve n\'a de phases finales.</p>';
        $('fi-counts-n').innerHTML = warn ? '<span class="b orange">' + warn + ' à revoir</span>' : '';
    }

    function renderSelection() {
        const el = $('fi-sel');
        const t = selected && byKey[selected];
        if (!t) { el.innerHTML = ''; return; }
        const e = ev(t), p = cur[t.key];
        const how = (t.ath ? '2 archers par cible (A/B)' : (e.team ? '1 équipe par cible' : '1 archer par cible')) + (t.mm ? ', double match autorisé' : '');
        let html = '<div class="fi-card fi-selcard"><div class="fi-row"><b>' + esc(e.name) + ' — ' + esc(t.label) + '</b><button class="ghost small" data-unselect="1">Fermer</button></div>'
            + '<p class="fi-muted">' + esc(sub(t)) + ' · ' + esc(how) + (e.size ? ' · blason ' + e.size + ' cm' : '') + '</p>'
            + (e.parent ? '<p class="fi-link">Épreuve liée : ' + esc(linkText(e)) + ' (Règles de l\'épreuve dans IANSEO). Elle se tire après ce tour, sans échauffement.</p>' : '')
            + (D.events.some(function (k) { return k.parent === e.key; })
                ? '<p class="fi-link">Épreuves liées : ' + esc(D.events.filter(function (k) { return k.parent === e.key; }).map(function (k) { return k.code + ' (' + linkText(k) + ')'; }).join(', ')) + '. Ctrl déplace toute la famille.</p>' : '')
            + '<p>' + (p ? 'Placé le <b>' + esc(dayName(p.day)) + '</b> à <b>' + esc(p.time) + '</b>, cibles <b>' + p.start + '–' + (p.start + lay(t, p.wave).width - 1) + '</b>.' : 'Pas encore placé : cliquez la première cible dans la grille.') + '</p>'
            + (p && t.byes ? '<p>Cibles de bye (qualifiés d\'office, personne n\'y tire ce tour) : <b>' + (byeOffsets(t, p.wave).map(function (o) { return p.start + o; }).join(', ') || 'partagées avec un vrai match') + '</b>'
                + (S.group_byes ? '' : ' — <a href="./reglages.php">les regrouper</a> libère des cibles') + '.</p>' : '');
        if (writable() && t.managed) {
            html += '<div class="fi-actions">';
            if (t.mm && p) {
                [['AB', 'A/B (haut de la cible)'], ['CD', 'C/D (bas de la cible)'], ['ABCD', '2 matchs par cible']].forEach(function (w) {
                    html += '<button class="small' + (p.wave === w[0] ? '' : ' ghost') + '" data-wave="' + w[0] + '">' + w[1] + '</button>';
                });
            }
            if (p) html += '<button class="ghost small" data-remove="' + esc(t.key) + '">Retirer de la grille</button>';
            if (p && t.place && !t.place.regular && !changed(t.key)) html += '<button class="ghost small" data-force="1">Réécrire comme le module</button>';
            html += '</div>';
        } else if (!t.managed) {
            html += '<p class="fi-muted">Épreuve en poules ou round robin : planning géré par les écrans d\'IANSEO.</p>';
        }
        el.innerHTML = html + '</div>';
    }

    function renderUndo() {
        const old = $('fi-undo');
        if (old) old.remove();
        if (D.undo && D.undo.current && writable()) {
            const div = document.createElement('div');
            div.id = 'fi-undo';
            div.className = 'fi-banner fi-info fi-row';
            div.innerHTML = '<span><b>Dernière application</b> : ' + esc(D.undo.label) + ', le ' + esc(D.undo.at) + ' (' + esc(D.undo.user) + ').</span>'
                + '<button class="ghost small" data-undo="1">Annuler cette application</button>';
            $('fi-msg').parentNode.insertBefore(div, $('fi-msg').nextSibling);
        }
    }

    function msg(text, kind) {
        $('fi-msg').innerHTML = text ? '<div class="fi-banner fi-' + (kind || 'info') + '">' + text + '</div>' : '';
    }
    function hint(text, kind) {
        const h = $('fi-hint');
        h.textContent = text || '';
        h.className = kind || '';
    }

    // ── Position sous la souris : créneau, cible, moitié ──
    function locate(e) {
        const row = e.target.closest && e.target.closest('.fi-slot[data-time]');
        if (!row) return null;
        const cells = row.querySelectorAll('.fi-cell');
        for (let i = 0; i < cells.length; i++) {
            const r = cells[i].getBoundingClientRect();
            if (e.clientX >= r.left && e.clientX < r.right) {
                return { row: row, time: row.dataset.time, tgt: S.tgt_first + i, half: e.clientY < r.top + r.height / 2 ? 'AB' : 'CD' };
            }
        }
        return null;
    }
    function waveFor(t, loc) {
        if (!t.mm) return 'AB';
        const p = cur[t.key];
        if (p && p.wave === 'ABCD') return 'ABCD';
        return loc.half;
    }
    function clearPreview() { document.querySelectorAll('#fi .fi-prev').forEach(function (x) { x.remove(); }); }
    /** Cadre d'aperçu d'un tour dans la ligne de son créneau (si la ligne est affichée). */
    function drawPreview(row, t, start, wave, kind) {
        if (!row) return;
        const w = lay(t, wave).width;
        const s = Math.max(S.tgt_first, start), en = Math.min(S.tgt_last, start + w - 1);
        const half = t.mm && wave !== 'ABCD' ? wave : '';
        const d = document.createElement('div');
        d.className = 'fi-prev ' + kind;
        d.style.gridColumn = (s - S.tgt_first + 2) + ' / span ' + Math.max(1, en - s + 1);
        d.style.gridRow = half === 'CD' ? '2' : half === 'AB' ? '1' : '1 / span 2';
        row.appendChild(d);
    }
    /** Aperçu sous la souris ; avec $all (touche Ctrl), celui de toute l'épreuve. */
    function preview(loc, key, grab, all) {
        clearPreview();
        if (!loc) { hint(''); return; }
        const t = byKey[key];
        const wave = waveFor(t, loc);
        const start = loc.tgt - grab;
        if (all && cur[key]) {
            const plan = groupPlan(key, loc.time, start, wave);
            const res = groupCheck(plan);
            const kind = !res.ok ? 'bad' : res.warn ? 'warn' : 'ok';
            if (plan.moves) Object.keys(plan.moves).forEach(function (k) {
                const p = plan.moves[k];
                drawPreview(document.querySelector('#fi-grid .fi-slot[data-time="' + p.time + '"]'), byKey[k], p.start, p.wave, kind);
            });
            hint(res.msg, kind);
            return;
        }
        const res = check(t, day, loc.time, start, wave);
        drawPreview(loc.row, t, start, wave, !res.ok ? 'bad' : res.warn ? 'warn' : 'ok');
        hint(res.msg + (cur[key] && groupOf(key).length > 1 ? ' — Ctrl : toute l\'épreuve.' : ''), !res.ok ? 'bad' : res.warn ? 'warn' : 'ok');
    }
    function place(key, time, start, wave, all) {
        if (all && cur[key]) {
            const plan = groupPlan(key, time, start, wave);
            const res = groupCheck(plan);
            if (!res.ok) { msg(esc(res.msg), 'red'); return false; }
            Object.keys(plan.moves).forEach(function (k) { cur[k] = plan.moves[k]; });
            slots[day] = plan.slots;
            msg(esc(res.msg), res.warn ? 'orange' : 'info');
            return true;
        }
        const res = check(byKey[key], day, time, start, wave);
        if (!res.ok) { msg(esc(res.msg), 'red'); return false; }
        cur[key] = { day: day, time: time, start: start, wave: wave };
        msg(res.warn ? esc(res.msg) : '', res.warn ? 'orange' : 'info');
        return true;
    }

    // ── Toute l'épreuve d'un coup (touche Ctrl) ──
    /** Tours placés de la même famille que $key (l'épreuve et ses épreuves liées), le même jour. */
    function groupOf(key) {
        const p = cur[key];
        if (!p) return [key];
        const fam = ev(byKey[key]).family;
        return tours.filter(function (t) { const q = cur[t.key]; return ev(t).family === fam && t.managed && q && q.day === p.day; })
            .map(function (t) { return t.key; });
    }
    /**
     * Nouvelle place de chaque tour de l'épreuve : même décalage de cibles et de créneaux que le tour tenu.
     * Ajoute des créneaux en fin de journée si besoin. Ne modifie rien.
     * @return { moves: { clé: position }, slots: [heures] } ou { error }
     */
    function groupPlan(key, time, start, wave) {
        const base = cur[key];
        const list = daySlots(day).slice();
        const di = list.indexOf(time) - list.indexOf(base.time);
        const dt = start - base.start;
        const moves = {};
        for (const k of groupOf(key)) {
            const p = cur[k];
            const idx = list.indexOf(p.time) + di;
            if (idx < 0) return { error: label(byKey[k]) + ' passerait avant le premier créneau du jour.' };
            while (list.length <= idx) list.push(addMin(list[list.length - 1], S.match_len));
            moves[k] = { day: day, time: list[idx], start: p.start + dt, wave: k === key ? wave : p.wave };
        }
        return { moves: moves, slots: list };
    }
    /** Contrôle d'un déplacement d'épreuve : positions posées à l'essai, contrôlées, puis remises. { ok, warn, msg } */
    function groupCheck(plan) {
        if (plan.error) return { ok: false, msg: plan.error };
        const keys = Object.keys(plan.moves);
        const save = clone(cur);
        keys.forEach(function (k) { cur[k] = plan.moves[k]; });
        let res = null;
        for (const k of keys) {
            const p = plan.moves[k];
            const r = check(byKey[k], p.day, p.time, p.start, p.wave);
            if (!r.ok) { res = r; break; }
            if (r.warn && !res) res = r;
        }
        cur = save;
        const evs = keys.map(function (k) { return byKey[k].ev; }).filter(function (v, i, a) { return a.indexOf(v) === i; });
        const what = (evs.length > 1 ? 'L\'épreuve ' + evByKey[ev(byKey[keys[0]]).family].code + ' et ses épreuves liées' : 'Toute l\'épreuve ' + ev(byKey[keys[0]]).code)
            + ' (' + keys.length + ' tour' + (keys.length > 1 ? 's' : '') + ')';
        if (!res) return { ok: true, msg: what + ' déplacée.' };
        return { ok: res.ok, warn: res.warn, msg: what + ' : ' + res.msg };
    }

    /** Tous les tours placés restent-ils valables ? (après un changement d'heure) */
    function invalid() {
        for (const t of tours) {
            const p = cur[t.key];
            if (!p || !t.managed) continue;
            const r = check(t, p.day, p.time, p.start, p.wave);
            if (!r.ok) return r.msg;
        }
        return '';
    }

    // ── Placement automatique ──
    function autoPlace() {
        const medal = $('fi-o-medal').value, style = $('fi-o-style').value;
        const split = $('fi-o-split').checked, oneDist = $('fi-o-dist').checked, useMM = $('fi-o-mm').checked;
        let n = 0;
        const list = daySlots(day);
        function slotAt(i) {
            while (list.length <= i) list.push(list.length ? addMin(list[list.length - 1], S.match_len) : firstSlot(day));
            return list[i];
        }
        function minSlot(t) {
            let m = 0;
            preds(t).forEach(function (o) {
                const p = cur[o.key];
                if (!p) return;
                if (p.day < day) return;
                if (p.day > day) { m = 999; return; }
                const idx = list.indexOf(p.time);
                if (idx >= 0) m = Math.max(m, idx + (style === 'alternate' ? 2 : 1));
            });
            return m;
        }
        function find(t, from) {
            const waves = t.mm && useMM ? ['AB', 'CD'] : (t.mm ? ['ABCD', 'AB'] : ['AB']);
            for (let i = from; i < 40; i++) {
                const time = slotAt(i);
                for (const w of waves) {
                    const width = lay(t, w).width;
                    const starts = [];
                    for (let s = S.tgt_first; s + width - 1 <= S.tgt_last; s++) starts.push(s);
                    if (split && ev(t).team) starts.reverse();
                    for (const s of starts) {
                        const r = check(t, day, time, s, w);
                        if (r.ok && !(oneDist && r.warn)) return { day: day, time: time, start: s, wave: w, i: i };
                    }
                }
            }
            return null;
        }
        function put(t, from) {
            const p = find(t, from);
            if (p) { cur[t.key] = { day: p.day, time: p.time, start: p.start, wave: p.wave }; n++; }
            return p;
        }
        const todo = tours.filter(function (t) { return t.managed && !cur[t.key] && playable(t) && visible(t); });
        const levels = todo.map(function (t) { return t.level; }).filter(function (v, i, a) { return a.indexOf(v) === i; }).sort(function (a, b) { return b - a; });
        levels.forEach(function (level) {
            let group = todo.filter(function (t) { return t.level === level && !cur[t.key]; });
            if (style === 'compact') group.sort(function (a, b) { return lay(b, 'AB').width - lay(a, 'AB').width; });
            if (level > 0 || medal === 'earliest') {
                group.forEach(function (t) { put(t, minSlot(t)); });
                return;
            }
            D.events.forEach(function (e) {
                const br = group.find(function (t) { return t.ev === e.key && t.phase === 1; });
                const gd = group.find(function (t) { return t.ev === e.key && t.phase === 0; });
                if (!br || !gd) { [br, gd].forEach(function (t) { if (t) put(t, minSlot(t)); }); return; }
                if (medal === 'bronze-first') {
                    const p = put(br, minSlot(br));
                    if (p) put(gd, Math.max(minSlot(gd), p.i + 1));
                    return;
                }
                for (let i = minSlot(br); i < 40; i++) {
                    const p1 = find(br, i);
                    if (!p1) break;
                    cur[br.key] = { day: p1.day, time: p1.time, start: p1.start, wave: p1.wave };
                    const p2 = find(gd, p1.i);
                    if (p2 && p2.i === p1.i) { cur[gd.key] = { day: p2.day, time: p2.time, start: p2.start, wave: p2.wave }; n += 2; break; }
                    cur[br.key] = null;
                    i = p1.i;
                }
            });
        });
        // Créneaux vides en fin de journée : retirés.
        const used = {};
        tours.forEach(function (t) { const p = cur[t.key]; if (p && p.day === day) used[p.time] = 1; });
        while (list.length > 1 && !used[list[list.length - 1]]) list.pop();
        slots[day] = list;
        return { n: n, left: todo.filter(function (t) { return !cur[t.key]; }) };
    }

    // ── Événements ──
    document.addEventListener('DOMContentLoaded', function () {
        if (!$('fi-grid')) return;
        load();
        const root = $('fi');

        root.addEventListener('dragstart', function (e) {
            const el = e.target.closest && e.target.closest('.fi-b');
            if (!el || el.getAttribute('draggable') !== 'true') return;
            const key = el.dataset.id, t = byKey[key];
            let grab = 0;
            if (cur[key] && el.closest('.fi-slot')) {
                const r = el.getBoundingClientRect();
                grab = Math.floor((e.clientX - r.left) / (r.width / lay(t, cur[key].wave).width));
            }
            drag = { key: key, grab: grab };
            e.dataTransfer.setData('text/plain', key);
            // « copyMove » : avec Ctrl enfoncé, le navigateur propose une copie ; on la reçoit comme un déplacement.
            e.dataTransfer.effectAllowed = 'copyMove';
            setTimeout(function () { el.classList.add('drag'); }, 0);
        });
        root.addEventListener('dragend', function () { drag = null; clearPreview(); hint(''); render(); });
        root.addEventListener('dragover', function (e) {
            if (!drag) return;
            if (e.target.closest('#fi-pool')) {
                e.preventDefault();
                clearPreview();
                const n = e.ctrlKey ? groupOf(drag.key).length : 1;
                hint(cur[drag.key] ? 'Relâchez pour retirer ' + (n > 1 ? 'toute l\'épreuve ' + ev(byKey[drag.key]).code + ' (' + n + ' tours)' : label(byKey[drag.key])) + ' de la grille.' : '');
                return;
            }
            const loc = locate(e);
            if (loc) { e.preventDefault(); e.dataTransfer.dropEffect = 'move'; preview(loc, drag.key, drag.grab, e.ctrlKey); }
        });
        root.addEventListener('drop', function (e) {
            if (!drag) return;
            e.preventDefault();
            if (e.target.closest('#fi-pool')) {
                (e.ctrlKey ? groupOf(drag.key) : [drag.key]).forEach(function (k) { cur[k] = null; });
                msg('');
            } else {
                const loc = locate(e);
                if (loc) place(drag.key, loc.time, loc.tgt - drag.grab, waveFor(byKey[drag.key], loc), e.ctrlKey);
            }
            drag = null;
            clearPreview(); hint(''); render();
        });

        // Sélection au clic, puis clic sur la première cible (utilisable sur tablette).
        root.addEventListener('mousemove', function (e) {
            if (selected && !drag && writable() && byKey[selected].managed && e.target.closest('#fi-grid')) preview(locate(e), selected, 0, e.ctrlKey);
        });
        root.addEventListener('click', function (e) {
            const b = e.target.closest('button, .fi-b, .fi-cell');
            if (!b) return;
            const ds = b.dataset;
            if (ds.remove) { cur[ds.remove] = null; msg(''); render(); return; }
            if (ds.shiftday) { shiftFrom(ds.shiftday, ds.shifttime, +ds.shiftdelta); return; }
            if (ds.reload) { cur = clone(orig); load(true).then(function () { msg('Planning rechargé depuis IANSEO.', 'info'); }); return; }
            if (ds.unselect) { selected = null; clearPreview(); hint(''); render(); return; }
            if (ds.wave && selected) {
                const p = cur[selected];
                const r = check(byKey[selected], p.day, p.time, p.start, ds.wave);
                if (!r.ok) msg(esc(r.msg), 'red');
                else { cur[selected] = Object.assign({}, p, { wave: ds.wave }); msg(r.warn ? esc(r.msg) : '', 'orange'); }
                render(); return;
            }
            if (ds.force && selected) { cur[selected] = Object.assign({}, cur[selected], { force: true }); render(); return; }
            if (ds.undo) {
                if (!confirm('Remettre le planning et les échauffements comme avant la dernière application ?')) return;
                api('undo').then(function (r) {
                    const u = $('fi-undo'); if (u) u.remove();
                    load(true).then(function () { msg(esc(r.msg), r.error ? 'red' : 'green'); });
                });
                return;
            }
            if (ds.delslot) { deleteSlot(day, ds.delslot); return; }
            if (ds.edit) {
                if (!writable()) return;
                const old = ds.edit;
                const v = prompt('Heure du créneau (HH:MM)', old);
                if (!v || !/^([01]?\d|2[0-3]):[0-5]\d$/.test(v.trim())) return;
                const nv = v.trim().padStart(5, '0');
                if (nv === old) return;
                if (daySlots(day).indexOf(nv) >= 0) { msg('Il y a déjà un créneau à ' + nv + '.', 'red'); return; }
                const save = clone(cur);
                tours.forEach(function (t) { const p = cur[t.key]; if (p && p.day === day && p.time === old) p.time = nv; });
                slots[day] = daySlots(day).map(function (h) { return h === old ? nv : h; });
                const bad = invalid();
                if (bad) { cur = save; slots[day] = slots[day].map(function (h) { return h === nv ? old : h; }); msg('Heure refusée : ' + esc(bad), 'red'); }
                render(); return;
            }
            if (b.classList.contains('fi-b')) {
                selected = selected === b.dataset.id ? null : b.dataset.id;
                clearPreview();
                hint(selected && writable() && byKey[selected].managed ? 'Cliquez la première cible où placer ' + label(byKey[selected])
                    + (cur[selected] && groupOf(selected).length > 1 ? ' (Ctrl + clic : toute l\'épreuve)' : '') + ' — Échap pour annuler.' : '');
                render(); return;
            }
            if (b.classList.contains('fi-cell') && selected && writable() && byKey[selected].managed) {
                const loc = locate(e);
                if (loc && place(selected, loc.time, loc.tgt, waveFor(byKey[selected], loc), e.ctrlKey)) { clearPreview(); hint(''); }
                render();
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && selected) { selected = null; clearPreview(); hint(''); render(); }
        });

        $('fi-day').addEventListener('change', function () { day = this.value; selected = null; render(); });
        $('fi-type').addEventListener('change', function () { filter = this.value; render(); });
        $('fi-color').addEventListener('change', function () { colorBy = this.value; render(); });
        // Plan du jour en PDF, au format des éditions d'IANSEO (A4 paysage) : le planning enregistré (plan-pdf.php).
        $('fi-print').addEventListener('click', function () {
            const pending = changes().length;
            if (pending && !confirm('Le PDF montre le planning enregistré dans IANSEO, sans vos ' + pending + ' modification(s) pas encore enregistrée(s). Continuer ?')) return;
            window.open('./plan-pdf.php?day=' + encodeURIComponent(day) + '&type=' + encodeURIComponent(filter) + '&color=' + encodeURIComponent(colorBy), '_blank');
        });
        $('fi-add-slot').addEventListener('click', function () {
            const list = daySlots(day);
            list.push(addMin(list[list.length - 1], S.match_len));
            render();
        });
        $('fi-clear').addEventListener('click', function () {
            if (!confirm('Retirer de la grille tous les tours du ' + dateFr(day) + ' ? Rien n\'est écrit tant que vous n\'enregistrez pas.')) return;
            tours.forEach(function (t) { const p = cur[t.key]; if (p && p.day === day && t.managed && visible(t)) cur[t.key] = null; });
            render();
        });
        $('fi-reset').addEventListener('click', function () {
            cur = clone(orig); slots = {}; selected = null; msg('Modifications annulées : retour au planning enregistré dans IANSEO.', 'info'); render();
        });
        $('fi-auto-open').addEventListener('click', function () {
            $('fi-o-dist').checked = !!S.one_dist;
            $('fi-auto').hidden = !$('fi-auto').hidden;
        });
        $('fi-auto-close').addEventListener('click', function () { $('fi-auto').hidden = true; });
        $('fi-auto-run').addEventListener('click', function () {
            const r = autoPlace();
            $('fi-auto').hidden = true;
            let text = r.n ? r.n + ' tour(s) placé(s) le ' + esc(dateFr(day)) + '. Vérifiez, ajustez à la main si besoin, puis enregistrez.' : 'Aucun tour placé.';
            if (r.left.length) {
                text += '<br><b>Non placés</b> : ' + esc(r.left.map(label).join(', '))
                    + ($('fi-o-dist').checked ? ' — aucune cible libre à leur distance : décochez « Une seule distance par cible » ou placez-les à la main.' : ' — pas assez de cibles libres.');
            }
            msg(text, r.left.length ? 'orange' : r.n ? 'green' : 'info');
            render();
        });
        // Enregistrer : un clic (bouton de la barre d'outils ou barre du bas, qui porte le rappel de sauvegarde).
        function save() {
            const ch = changes();
            if (!ch.length || saving) return;
            saving = true;
            $('fi-apply').disabled = $('fi-apply-go').disabled = true;
            api('apply', { changes: ch, hash: D.hash }).then(function (r) {
                saving = false;
                $('fi-apply-go').disabled = false;
                if (r.error) { msg(esc(r.msg), 'red'); render(); return; }
                load(true).then(function () { msg(esc(r.msg) + ' Visible aussi dans les écrans d\'IANSEO (N° de cible, Programmation, plan du terrain).', 'green'); });
            });
        }
        $('fi-apply').addEventListener('click', save);
        $('fi-apply-go').addEventListener('click', save);
        $('fi-apply-cancel').addEventListener('click', function () { $('fi-reset').click(); });

        // Quitter la page avec des modifications non enregistrées : le navigateur demande confirmation.
        window.addEventListener('beforeunload', function (e) {
            if (D && changes().length && !saving) { e.preventDefault(); e.returnValue = ''; }
        });

        // Le planning se modifie aussi dans les écrans d'IANSEO : la page le relit quand il change ailleurs.
        function sync() {
            if (!D || saving || document.hidden) return;
            api('hash').then(function (r) {
                if (r.error || !r.hash || r.hash === D.hash) return;
                if (!changes().length) {
                    load(true).then(function () { msg('Planning mis à jour : il a été modifié dans IANSEO (ou sur un autre poste).', 'info'); });
                } else {
                    msg('Le planning a été modifié dans IANSEO (ou sur un autre poste) pendant vos changements. '
                        + '<button class="ghost small" data-reload="1">Recharger</button> (vos changements non enregistrés seront perdus).', 'orange');
                }
            });
        }
        setInterval(sync, 20000);
        window.addEventListener('focus', sync);
    });
})();
