---
sidebar_position: 2
title: Installer un environnement de développement
---

# Installation de l'environnement de développement

L'environnement de développement pour eLab est un hybride entre Docker et une installation locale. Les fichiers seront servis par le serveur Web dans Docker mais le code source (dossier `elabftw`) sera sur votre ordinateur. Cela vous permet d'exécuter l'application comme elle le ferait en production, mais vous pouvez toujours voir vos modifications dans le code immédiatement car la source est sur votre ordinateur.

## Prérequis

- `mkcert` : nous allons utiliser mkcert pour générer des certificats locaux auxquels le navigateur fera confiance (nous exécutons l'instance locale en https)

⇒ **[Installer mkcert](https://github.com/filosottile/mkcert#linux)**.

- `docker` et son plugin `compose`.

⇒ **[Installer Docker](https://www.docker.com)**

⇒ **[Installer Docker Compose](https://docs.docker.com/compose/)**

Assurez-vous que votre utilisateur est dans le groupe `docker` afin que vous puissiez exécuter des commandes docker sans sudo (voir [documentation](https://docs.docker.com/engine/install/linux-postinstall/)).

:::note
Certains problèmes peuvent survenir lors de l'utilisation de Docker Desktop pour gérer vos conteneurs. Il est fortement recommandé d'utiliser le démon Docker natif du système.
:::

## Créer un fork du dépôt

* Aller sur [le dépôt sur GitHub](https://github.com/elabftw/elabftw)
* Cliquez sur le bouton Star (il aide à la visibilité du projet)
* Cliquez sur le bouton **Fork** en haut à droite de l'écran
* Depuis votre page de fork, clonez-la avec SSH sur votre machine :

~~~bash
git clone git@github.com:<YOUR USERNAME>/elabftw.git
cd elabftw
~~~

## Init

À partir de la racine du projet :

~~~bash
./containers/elabdev/init.sh
~~~

Cela créera des répertoires montés sur les liens et générera le certificat et la clé pour TLS. Il installera les dépendances JS et PHP et remplira la base de données avec de fausses données.

Vous n'avez besoin d'exécuter le script `init.sh` qu'une seule fois.

Ensuite, utilisez `./containers/elabdev/start.sh` si vous avez juste besoin de les démarrer.

Utilisez `./containers/elabdev/stop.sh` pour les arrêter. Il y a aussi `clean.sh` là-dedans, pour commencer frais.

:::note
Il peut être une bonne idée de définir un alias tel que "alias elabc=docker exec -it elabftw". Vous pouvez donc utiliser "elabc" pour exécuter des commandes directement dans le conteneur.
:::

## Terminer

* Maintenant dirigez-vous vers https://elab.localhost:3148
* Vous devriez maintenant avoir un eLabFTW local en cours d'exécution et les modifications apportées au code seront immédiatement visibles.
