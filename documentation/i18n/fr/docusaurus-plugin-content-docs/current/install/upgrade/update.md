---
sidebar_position: 1
title: Mettre à jour votre instance
---

# Comment mettre à jour


:::warning
Assurez-vous de lire le [notes de publication](https://github.com/elabftw/elabftw/releases/latest), ils peuvent contenir des informations importantes. Et un [sauvegarde](../../install/backups.md).
:::

:::note
Si vous manquez d’espace disque, examinez les images avec `sudo docker system df -v`. Supprimez uniquement les anciennes versions dont vous n’avez plus besoin avec `sudo docker image rm elabftw/elabimg:VERSION`, en remplaçant `VERSION` par le tag à supprimer.
:::

## Étape 0: Avant la mise à jour

Assurez-vous de déterminer quelle version vous utilisez et **lire les notes de publication** pour la nouvelle version.

La version courante est visible en bas à droite de chaque page.

:::warning
Assurez-vous de lire le [notes de publication](https://github.com/elabftw/elabftw/releases/latest), ils peuvent contenir des informations importantes. Et un [sauvegarde](../../install/backups.md).
:::

## Étape 1 : Spécifiez la version que vous voulez

Commencez par éditer votre fichier de configuration (`/etc/elabftw.yml` par défaut) et modifiez la version de l'image (ligne `image: elabftw/elabimg:X.Y.Z`)

La dernière version est disponible sur [cette page](https://github.com/elabftw/elabftw/releases/latest).

:::note
Vous pouvez également utiliser les balises `latest` ou `stable` qui pointeront toujours vers la dernière version stable.
:::


## Étape 2 : Lancer un nouveau conteneur

### Avec elabctl

~~~
elabctl update
~~~

### Sans elabctl

Dans le répertoire où vous avez le fichier `docker-compose.yml` :

~~~bash
docker compose pull
docker compose down
docker compose up -d
~~~

## Étape 3 : Exécuter la migration de la base de données

~~~
# change the name of the container if it is different in your configuration
docker exec -it elabftw bin/console db:update
# Note: for version 3.3 to 3.4 use this instead
docker exec -it elabftw bin/console db:updateTo34
# Note: for version 2.x to 3.x use this instead
docker exec -it elabftw bin/console db:updateto3
~~~

Félicitations, vous utilisez maintenant la dernière version ! Assurez-vous de garder votre installation régulièrement mise à jour!

Si vous rencontrez un problème pendant la migration de la base de données, ouvrez un problème GitHub !

Notez que vous pouvez utiliser `db:revert XYZ` pour annuler les modifications apportées par le schéma `XYZ`, ou utiliser `--force` pour ignorer les erreurs (ne faites cela que si vous savez ce que vous faites!).

## Mise à jour depuis des versions incroyablement anciennes

Si vous utilisez la version eLabFTW `<3.4.0` (à partir de mars 2020), vous voudrez exécuter `db:updateto34` après la mise à niveau vers la version 3.4.0 (encore une fois, lisez toujours les notes de version de la version que vous ciblez).

Si vous utilisez eLabFTW version `<3.0.0` (à partir d'avril 2019), vous voudrez exécuter `db:updateto3` après la mise à niveau vers 3.0.0.

Si vous utilisez eLabFTW version `<2.0.7` (à partir de décembre 2018), vous voudrez mettre à jour plus souvent afin de ne pas être coincé avec une application logicielle incroyablement obsolète.
