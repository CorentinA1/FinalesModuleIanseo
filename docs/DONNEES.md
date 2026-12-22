# Ce que le module lit et écrit

Le module **ne crée aucune table** et ne modifie aucun fichier d'IANSEO.

## Écrit dans IANSEO

| Table | Colonnes | Quand |
|---|---|---|
| `FinSchedule` | `FSTarget`, `FSLetter`, `FSScheduledDate`, `FSScheduledTime`, `FSScheduledLen` des matchs des tours modifiés | « Appliquer » |
| `FinWarmup` | création de l'échauffement avant le 1er match d'une épreuve s'il n'y en a pas ; `FwDay`, `FwTime`, `FwMatchTime` d'un échauffement dont le match change d'heure | « Appliquer » |
| `FinWarmup` | suppression de l'échauffement d'un tour retiré (plus aucun match de l'épreuve à son créneau) | « Enregistrer » |
| `FinWarmup` | suppression des échauffements orphelins de toute la compétition | bouton de la page Contrôles |
| `FinWarmup` | `FwTime`, `FwDuration` des échauffements cochés (début = 1er match − durée réglée) | « Recaler les échauffements » (page Contrôles) |
| `FinSchedule`, `FinWarmup` | remis comme avant la dernière application | « Annuler cette application » |

Les lignes sont écrites comme le fait l'écran natif « N° de cible » (`SetTargetDbAssign()`, `Final/LibFinals.php`) :
numéro de cible sur 4 chiffres, lettre selon le réglage de la phase (A/B pour 2 archers par cible, A/B ou C/D en
double match, aucune pour 1 archer par cible). `FSGroup`, `FsShift` et les autres colonnes ne sont pas touchées.
Un tour retiré du planning perd sa cible et son horaire (cible vide, date `0000-00-00`), comme dans l'écran natif.

Avant d'écrire, le module vérifie le planning complet avec la règle des cibles en conflit d'IANSEO
(`getRedTargets()`), et refuse d'écrire si le planning a été modifié ailleurs depuis l'ouverture de la page.
L'écriture se fait en une transaction.

## Lu dans IANSEO (jamais écrit)

`Tournament` (dates, discipline, règlement), `Events` (1re phase, qualifiés, archers par cible, double match,
épreuve parente `EvCodeParent` et branche `EvCodeParentWinnerBranch`,
distance, blason), `Phases`, `Grids` (matchs et places du tableau), `Finals` et `TeamFinals` (byes réels),
`Session` (nombre de cibles), nombre d'inscrits par épreuve (`getStatEntriesByEvent()`).

## Réglages du module

`ModulesParameters`, module `Finale`, par compétition : `Settings` (réglages), `Log` (journal, 60 lignes),
`Undo` (planning et échauffements avant la dernière application). Ils partent avec l'export de la compétition.
