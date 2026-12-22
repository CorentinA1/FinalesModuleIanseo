# Installation, mise à jour et désinstallation

Il faut une installation IANSEO qui fonctionne (PHP 8.0 ou plus, MySQL ou MariaDB). Version d'IANSEO validée :
**2026-10-26**. Lisez d'abord [À lire avant d'utiliser le module](AVERTISSEMENT.md) : module indépendant d'IANSEO, sans
garantie, sauvegardes.

Le module se place dans `Modules/Custom/` d'IANSEO, seul dossier que les mises à jour d'IANSEO ne réécrivent pas, sous le
nom **`FINALE`**. Il ne crée **aucune table** et ne modifie **aucun fichier d'IANSEO** : l'installer, c'est seulement
copier son dossier.

## Windows

1. **Sauvegardez vos compétitions** (Compétition › Exports › Export de la compétition).
2. Télécharger `FINALE-vX.Y.Z.zip` dans les [Releases](https://github.com/CorentinA1/FinalesModuleIanseo/releases).
3. Le décompresser dans `C:\ianseo\htdocs\Modules\Custom\` : on obtient
   `C:\ianseo\htdocs\Modules\Custom\FINALE\menu.php`.

Avec **Code → Download ZIP** sur GitHub, renommer en `FINALE` le dossier obtenu (`FinalesModuleIanseo-main`).

## Linux (ligne de commande)

Adapter le chemin à votre installation (par exemple `/var/www/html/ianseo`) :

```bash
cd /var/www/html/ianseo/Modules/Custom
sudo curl -L -o finale.tar.gz https://github.com/CorentinA1/FinalesModuleIanseo/archive/refs/heads/main.tar.gz
sudo tar -xzf finale.tar.gz && sudo mv FinalesModuleIanseo-main FINALE && sudo rm finale.tar.gz
sudo chown -R www-data: FINALE    # pour la mise à jour depuis IANSEO
```

## Premier lancement

1. Rechargez IANSEO et ouvrez une compétition : le menu **Modules › Finale** apparaît (droit « Programmation » des
   finales nécessaire).
2. Ouvrez **Modules › Finale › Contrôles et historique** : le garde-fou doit être vert (ou orange avec une version
   d'IANSEO non encore validée).

## Mise à jour

**Depuis IANSEO** (administrateur) : **Modules › Finale › Mise à jour du module**. La page affiche les nouveautés de la
version disponible et l'installe en un clic. Une pastille orange dans le menu signale une version plus récente.

- **Sauvegardez vos compétitions avant.**
- Tous les fichiers sont téléchargés avant d'en remplacer un seul : en cas d'échec, rien n'est modifié.
- Le serveur web doit pouvoir **écrire dans le dossier du module**, et PHP joindre GitHub en https (certificats SSL
  configurés : `curl.cainfo` / `openssl.cafile` dans `php.ini`).
- Une copie Git (dossier `.git`) se met à jour avec `git pull`, pas depuis cette page.

Sans accès à GitHub depuis le serveur, ou **depuis la version 0.2.0** (qui ne connaît pas encore l'adresse du dépôt) :
remplacer les fichiers du dossier par ceux du ZIP de la nouvelle version.

## Désinstallation

Supprimer le dossier `Modules/Custom/FINALE`. Le planning appliqué reste dans les compétitions (c'est celui d'IANSEO).

---

[← Retour au README](../README.md)
