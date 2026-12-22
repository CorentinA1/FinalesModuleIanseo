# Finale — planning des phases finales pour IANSEO

**Version 0.2.2** (en test)

Module IANSEO qui place les **matchs des phases finales**, individuels et par équipes, sur les cibles et dans le temps,
sur une grille par jour : un créneau par ligne, une cible par colonne. On glisse chaque tour (une phase d'une épreuve)
à sa place, ou on lance le placement automatique ; le module vérifie les cibles, l'ordre des phases, les distances et
les échauffements, puis enregistre **le planning d'IANSEO** (le même que les écrans « N° de cible » et
« Programmation »).

Il tient compte de la configuration des épreuves faite dans IANSEO : archers par cible (A/B), **double match**
(A/B + C/D sur une même cible), byes (avec option de regroupement), distance des finales. Il crée l'échauffement
avant le premier match de chaque épreuve.

> **Module indépendant, sans garantie ni SAV.** Il n'est pas développé par l'équipe IANSEO (ianseo.net) ni par la
> FFTA, et peut contenir des bugs. **Sauvegardez la compétition** avant chaque application
> (Compétition › Exports › Export de la compétition). Voir [À lire avant d'utiliser le module](docs/AVERTISSEMENT.md).

## Installation rapide

1. Télécharger `FINALE-vX.Y.Z.zip` dans les **Releases** du dépôt.
2. Le décompresser dans `Modules/Custom/` d'IANSEO : le dossier doit s'appeler `FINALE`.
3. Ouvrir une compétition : **Modules › Finale**.

Ensuite, les mises à jour se font depuis IANSEO : **Modules › Finale › Mise à jour du module** (administrateur).

## Documentation

- **[Guide utilisateur (PDF)](docs/GUIDE-UTILISATEUR.pdf)** : le mode d'emploi illustré, à lire ou à imprimer ; aussi dans le module, lien « Mode d'emploi »
- [Installation, mise à jour et désinstallation](docs/INSTALLATION.md)
- [Utilisation](docs/UTILISATION.md)
- [Ce que le module lit et écrit](docs/DONNEES.md)
- [Nouveautés](docs/NOUVEAUTES.md)

## Licence

Licence non commerciale : voir [LICENSE](LICENSE). IANSEO a sa propre licence, que son utilisation avec ce module doit
respecter.
