# Utiliser le module Finale

> Le **[guide utilisateur illustré (PDF)](GUIDE-UTILISATEUR.pdf)** explique la même chose pas à pas, avec des captures d'écran.

Le module place les **matchs des phases finales** (individuels et équipes) sur les cibles et dans le temps, sur une
grille : un créneau par ligne, une cible par colonne. Il remplace la saisie, épreuve par épreuve, des écrans
« N° de cible » et « Programmation » d'IANSEO. Ce qu'il enregistre est **le planning d'IANSEO** : on le retrouve
dans ces écrans, dans le plan du terrain, les feuilles de marque et les tablettes.

Menu : **Modules › Finale**.

## 1. Avant : configurer les épreuves dans IANSEO

Le module lit cette configuration, il ne la modifie pas. Les liens sont en haut de la page Planning, dans le bloc
« Configuration des épreuves ».

1. **Finales individuelles › Gestion des épreuves** (et **Finales par équipes › Gestion des épreuves**) : la 1re
   phase de chaque épreuve (1/8, 1/4…), la **distance** et le blason des finales.
2. **Finales individuelles › Archers par cible** : pour chaque phase, 1 ou 2 archers par cible (A/B), et le
   **double match** (deux matchs sur une même cible, A/B et C/D) si les cibles manquent.

Attention : changer la 1re phase d'une épreuve dans IANSEO efface son tableau et son planning. Faites-le avant.

## 1 bis. Effectifs par épreuve

En haut de la page Planning, le bloc **Effectifs par épreuve** donne pour chaque épreuve le nombre d'inscrits, sa
1re phase (et le nombre de places), le contenu de son premier tour (vrais matchs, byes, matchs sans personne) et la
**1re phase conseillée** : le plus petit tableau qui contient tout le monde. « suffit » en orange : le tableau est
trop grand, le lien « changer » ouvre la Gestion des épreuves d'IANSEO. Une épreuve liée compte les perdants (ou
gagnants) de sa mère, byes déduits.

## 2. Réglages du module

**Début des phases finales**, **jour par jour** (un jour déjà planifié affiche son vrai début) : l'heure où commence
l'échauffement de la première phase ; le premier match suit
l'échauffement (ex. 13:30 et 8 min d'échauffement : premier match à 13:38). Pour un jour déjà planifié, l'enregistrement
propose de **décaler tout ce jour** du même écart (matchs et échauffements, cibles inchangées) ; seuls les jours dont
l'heure a changé sont proposés. Le décalage s'annule par « Annuler cette application ».

**Modules › Finale › Réglages** : durée d'un match (= un créneau), cibles utilisées pour les finales, échauffement
(nombre de volées et minutes par volée), et deux options.

**Durée d'un match : IANSEO est maître.** C'est la durée saisie dans IANSEO (Compétition › Configuration des épreuves
individuelles ou par équipe › Programme, champ « / durée » de chaque match) ; la page Réglages affiche la plus
fréquente et les exceptions (« 30 min : U11 »). La changer dans Réglages l'écrit dans IANSEO, pour tous les matchs
programmés ou seulement ceux qui n'en ont pas (annulable). Un tour déplacé dans la grille garde sa durée. La fin d'un
match (alertes d'échauffement sur cibles occupées) se calcule avec sa durée IANSEO, sinon avec l'heure du créneau
suivant. Options :

- **une seule distance par cible** pour le placement automatique : utile avec beaucoup de cibles, aucune butte ne
  bouge. Sans elle, les cibles libérées au fil des tours servent à d'autres distances ;
- **byes** (archer ou équipe qualifié d'office, qui ne tire pas ce tour) : comme IANSEO (chaque match avec un bye
  garde ses cibles), **regroupés sans dépasser ce qu'IANSEO accepte** (2 par cible en A/B, sinon 1 : aucune cible
  rouge dans N° de cible), ou **regroupés au maximum** (4 par cible, A à D : ces cibles apparaissent en rouge dans
  N° de cible). Les byes sont prévus avant les qualifications d'après le nombre d'inscrits, et pour une épreuve liée
  d'après les byes de son épreuve mère (un bye n'a pas de perdant).

## 3. Le planning

**Modules › Finale › Planning des finales**.

- **Couleurs par** : épreuve (une couleur par catégorie), famille d'épreuves (une épreuve liée prend la couleur de sa
  mère), distance ou phase. Le PDF du plan reprend le même choix.
- Choisissez le **jour** en haut. Chaque ligne est un créneau ; cliquez une heure pour la changer (tous les matchs du
  créneau suivent), « + Ajouter un créneau » en bas. La colonne **Horaire** donne aussi la phase jouée (« 1/8 », « Finales »…).
- **Supprimer un créneau** : la croix à côté de son heure. S'il porte des matchs, le module demande confirmation : ils reviennent
  dans les « Tours à placer », avec les tours suivants et les épreuves liées qui en découlent.
- Au-dessus de la grille, les **tours à placer** : un tour = une phase d'une épreuve (ex. « U15M 1/8 », 8 matchs dont 3 byes).
- **Glissez** un tour sur la grille, ou **cliquez-le** puis cliquez la première cible. Glissez-le dans « Tours à placer », ou la croix
  ×, pour le retirer.
- **Toute une épreuve d'un coup** : maintenez **Ctrl** en glissant un tour (ou en cliquant sa nouvelle place) : tous
  les tours de l'épreuve ce jour-là bougent du même nombre de cibles et de créneaux. Ctrl en relâchant sur
  « Tours à placer » retire toute l'épreuve.
- **Épreuves liées** (ex. DRE Homme classique « 5 – 8 » et « 9 – 12 », reliées à DRE Homme classique dans
  Finales › Règles de l'épreuve d'IANSEO) : elles ont la couleur de leur épreuve mère et un bord gauche épais, et
  sont rangées sous elle (« → perdants des 1/4 de DREHCL »). Elles se tirent obligatoirement **après** le tour de
  la mère qui les alimente, et **sans échauffement** (leurs archers sortent d'un match). Ctrl déplace la famille entière.
- Épreuve en **double match** : une cible a deux moitiés, **A/B en haut, C/D en bas**. Déposez le tour en haut ou en
  bas ; dans son panneau, « 2 matchs par cible » met deux matchs de l'épreuve sur chaque cible.
- **Byes** : dans la case d'un tour, les cibles qui ne portent que des byes sont hachurées et marquées « BYE » ;
  le panneau du tour (clic sur la case) en donne la liste. Un tour où personne ne
  tire (tous byes en amont) apparaît grisé s'il garde des cibles dans IANSEO : la croix × les libère.
- **Échauffements** : une ligne fine « échauff. » au-dessus du créneau montre l'échauffement de chaque épreuve sur
  ses cibles (trait plein : déjà dans IANSEO ; pointillés : créé à l'enregistrement). Il suit son match quand le
  tour change d'heure.
- **Placement automatique** : place les tours restants du jour, phase après phase (options : médailles, enchaînement,
  individuels à gauche et équipes à droite, une distance par cible, partage des cibles).

Le module refuse ce qui est impossible : cible déjà prise, pas assez de cibles, tour avant le tour précédent de son
épreuve. Il signale le reste dans **À vérifier** (rien n'est bloqué) : une cible qui change de distance (butte à
déplacer), un échauffement manquant, un échauffement sur des cibles encore occupées (un bouton propose de **décaler** le créneau
et les suivants du temps qu'il faut), un tour dont les cibles avaient été saisies autrement
dans IANSEO.

## 3 bis. Plan du jour en PDF

Sous la grille, « **Plan du jour (PDF paysage)** » ouvre le plan du jour affiché au format des éditions d'IANSEO
(en-tête de la compétition, logos, pied de page), en A4 paysage : créneaux, cibles, tours aux couleurs de leur
famille d'épreuves, byes hachurés, échauffements, épreuves liées (bord gauche épais). Il montre le planning
**enregistré** : enregistrez d'abord vos modifications.

Le plan du terrain d'IANSEO (Plan du terrain des finales), lui, choisit son orientation tout seul, jour par jour :
portrait si l'écart entre la plus petite et la plus grande cible utilisées ce jour-là (qualifications comprises) est
de 32 ou moins, paysage au-delà ; avec des emplacements définis, chacun a sa page et sa propre orientation.

## 4. Enregistrer

Un déplacement n'est pas enregistré tout de suite : le tour a un bord en pointillés et une **barre orange** reste
en bas de l'écran (« N modifications pas encore enregistrées »), avec le rappel de sauvegarder la compétition.
« **Enregistrer dans IANSEO** » (ou « Enregistrer » en haut) écrit tous les tours modifiés d'un seul coup ; quitter
la page avant demande confirmation.

**Des deux côtés** : ce que le module enregistre apparaît dans les écrans d'IANSEO (N° de cible, Programmation,
Échauffement, plan du terrain), et ce qui est modifié dans IANSEO apparaît dans le module. La page du module se
met à jour d'elle-même quand le planning change ailleurs ; si vous avez des modifications en cours, elle vous
propose de recharger. Le module crée aussi l'**échauffement** avant le premier match de chaque épreuve, s'il n'y en a pas
déjà un ; un échauffement existant suit son match quand celui-ci change d'heure, et il est supprimé quand son tour est
retiré de la grille.

« **Annuler cette application** » (bandeau du planning, ou page Contrôles) remet le planning et les échauffements
comme avant, tant que personne ne les a modifiés depuis.

## 5. Contrôles et historique

Un échauffement resté dans IANSEO sans match (épreuve retirée avant cette correction, match supprimé ailleurs…)
est signalé ; « **Supprimer les échauffements orphelins** » les retire tous (annulable).

**Échauffements et réglages** : les échauffements des premiers matchs dont l'heure ou la durée diffère du réglage
(souvent saisis dans IANSEO, ex. 16:30 pour un match à 17:00 alors que le réglage est de 8 min) sont listés, avec
leur commentaire. « **Recaler les échauffements cochés sur le réglage** » met leur début à « 1er match − durée
réglée » et leur durée au réglage ; cibles, commentaire et matchs ne changent pas (annulable). Pour garder un
échauffement saisi à la main, décochez-le. Ils se règlent aussi dans IANSEO (lien vers **Finales › Échauffement**
sur cette page et dans les Réglages) ; la page Réglages signale ces écarts.

Configuration à vérifier (distance manquante, échauffement rattaché à un match disparu…), cibles en conflit déjà
saisies dans IANSEO, journal des applications, et **garde-fou** : en rouge, le module passe en lecture seule.

## Ce que le module ne fait pas (encore)

Campagne et 3D (duels rares), épreuves en poules ou en round robin, championnats D1/DNAP (affectation propre au
règlement FR) : utilisez les écrans d'IANSEO.
