# À lire avant d'utiliser le module

## Un module indépendant

Le module Finale est un **module complémentaire indépendant**. Il **n'est pas développé par l'équipe IANSEO**
([ianseo.net](https://www.ianseo.net)), ni par la FFTA. Ni l'une ni l'autre ne l'ont validé ni ne l'assurent.
Les noms IANSEO et FFTA servent seulement à dire avec quel logiciel il fonctionne et quel règlement il suit.

Pour une question sur IANSEO lui-même, adressez-vous à l'équipe IANSEO. Pour une question sur ce module, pas à elle :
elle n'en est pas responsable.

## Pas de garantie, pas de support

Le module est fourni **tel quel, sans garantie** (voir [LICENSE](../LICENSE)) et **sans service après-vente** :
personne n'est tenu de répondre aux questions, de corriger un défaut ou d'assurer un suivi.

Il lit la base de données d'IANSEO et n'y écrit que **le planning des phases finales** : cible et horaire de chaque
match, et les échauffements (voir [Données](DONNEES.md)). Ce sont les mêmes données que les écrans « N° de cible »,
« Programmation » et « Échauffement » d'IANSEO. Il a été conçu pour ne rien casser (garde-fou, aperçu avant toute
écriture, contrôle des cibles avec la règle d'IANSEO, annulation), mais il peut contenir des **bugs**. Une mise à jour
d'IANSEO peut aussi changer ce sur quoi il s'appuie : le garde-fou le détecte et passe alors le module en lecture seule.

## Sauvegardez vos compétitions

C'est indispensable : **avant de commencer, avant chaque application du planning, le jour J et avant toute mise à
jour** d'IANSEO ou du module. Le même rappel s'affiche juste avant « Appliquer ».

- **Export de la compétition** (IANSEO : **Compétition › Exports › Export de la compétition**) : un fichier qui
  contient la compétition, son planning et les réglages des modules. On le recharge avec **Compétition › Import
  d'une compétition**.
