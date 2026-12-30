---
sidebar_position: 5
title: Passer de la version 5 à la version 6
---

# Comment mettre à niveau de la version 5.x vers la version 6.0

La version 6 d’eLabFTW introduit quelques changements révolutionnaires qui ont un impact sur le déploiement des conteneurs. Cette page vous guidera à travers les changements.

## Aperçu général

Voici les principaux changements :

- changement de port conteneur
- Changement des volumes des conteneurs
- changement de configuration utilisateur du conteneur
- chemins des certificats conteneurs
- Options d’authentification de MySQL 8.4, si la mise à niveau de l'image de la base de données aussi

Remarque : ce guide suppose l'utilisation de `docker compose`, avec des conseils liés à `podman/quadlets` (podman est un autre moteur de conteneur et les quadlets sont des fichiers unitaires de conteneur gérés par système). Pour les autres déploiements, vous devrez adapter les modifications à votre contexte.

## Problème avec les notifications

:::warning
Cette mise à jour résout un bug qui empêcherait l'envoi de certaines notifications. Cela signifie qu'il est possible que vos utilisateurs reçoivent un déluge de notifications lors de la mise à niveau. Pour éviter ce problème, nous vous recommandons d'exécuter cette commande avant la mise à niveau : `docker exec -it elabftw bin/console notifications:clear -v`.
:::

## Faire des sauvegardes

Faites une sauvegarde de votre fichier de configuration :

~~~bash
# docker
cp /etc/elabftw.yml /etc/elabftw.yml.v5.bak
~~~

Bien sûr, assurez-vous que vos sauvegardes de données sont également fonctionnelles et récentes avant de tenter une mise à niveau. Mais cela est valable pour toute mise à niveau.

## Options d’authentification de MySQL 8.4

Si vous mettez également à niveau MySQL de 8.0 à 8.4, supprimez l'option obsolète `--default-authentication-plugin=mysql_native_password` de l'entrée `command:` du service MySQL. MySQL 8.4 n'accepte plus cette option et désactive le plugin `mysql_native_password` obsolète par défaut.

Pour les comptes de base de données existants qui utilisent toujours ce plugin, suivez [Correction des problèmes d'authentification après la mise à niveau de MySQL 8.0 vers 8.4](../../usage/sysadmin-guide.md#fix-authentication-issues-after-upgrading-from-mysql-80-to-84). Le guide explique comment activer temporairement le plugin avec `--mysql-native-password=ON`, migrer les comptes affectés vers `caching_sha2_password`, et supprimer l'option de compatibilité par la suite. Conservez toutes les options de serveur non liées déjà présentes dans `command:`.

## Créer un utilisateur dédié

Créez un utilisateur dédié qui exécutera les services :

~~~bash
useradd --system --no-create-home --shell /usr/sbin/nologin elabftw-worker
id elabftw-worker
~~~

Notez l'identifiant utilisateur et l'identifiant de groupe de cet utilisateur nouvellement créé affichés par la deuxième commande.

## Modifications apportées au fichier de configuration

Dans votre fichier de configuration (par défaut `/etc/elabftw.yml`, commencez par définir la version de l'image :

### Docker

~~~yaml
image: elabftw/elabimg:6.0.0
~~~

Ensuite, ajoutez ces lignes sous `image:` :

~~~yaml
# this could look like: user: 995:981
user: <REPLACE WITH ELABFTW-WORKER UID>:<REPLACE WITH ELABFTW-WORKER GID>
read_only: true
tmpfs:
  - /run:mode=755,uid=<REPLACE WITH ELABFTW-WORKER UID>,gid=<REPLACE WITH ELABFTW-WORKER GID>,exec,nosuid,nodev,size=64m
~~~

Cela fera démarrer et exécuter le conteneur avec un utilisateur `elabftw-worker` et un système de fichiers en lecture seule.

### Quadlets

Ignorez cette section si vous utilisez `docker compose`.

Seules les lignes modifiées/ajoutées sont affichées :

~~~conf
[Container]
Image=docker.io/elabftw/elabimg:6.0.0
ReadOnly=true
UserNS=keep-id
Mount=type=tmpfs,destination=/run,U=true,tmpfs-mode=0755,notmpcopyup,tmpfs-size=64m
~~~

Déplacez le fichier dans `${XDG_CONFIG_HOME:-$HOME/.config}/containers/systemd/` pour votre utilisateur.

Voir aussi les sections ci-dessous pour ajuster les volumes.

### Volumes

La section `volumes:` doit être ajustée.

#### Dossier cache

Nous allons ajouter un dossier spécifique pour les fichiers mis en cache que l'application devra créer. Tout d'abord, nous le créons sur l'hôte et permettons à notre utilisateur `elabftw-worker` d'écrire :

~~~bash
mkdir -p /var/cache/elabftw
chown elabftw-worker:elabftw-worker /var/cache/elabftw
~~~

Puis dans le fichier de configuration, sous la section `volumes:` :

~~~yaml
volumes:
  - /var/cache/elabftw:/var/cache/elabftw
~~~

#### Dossier des téléchargements

Modifier cette ligne :

~~~yaml
- /var/elabftw/web:/elabftw/uploads
~~~

À cette ligne :

~~~yaml
- /var/elabftw/web:/var/lib/elabftw/uploads
~~~

Note: la première partie peut différer sur votre configuration évidemment. Le point principal est que les fichiers téléchargés sont maintenant attendus dans `/var/lib/elabftw/uploads`.

Ajuster la propriété avec notre nouvel utilisateur:

~~~bash
chown -R elabftw-worker:elabftw-worker /var/elabftw/web
~~~

#### Dossier Exportations

Le dossier `exports` contiendra les fichiers générés par la fonction Exporter d’eLabFTW. Il doit également être fixé sur l'hôte. Il est possible que vous n'ayez pas fixé ce dossier auparavant, car ce n'était pas une exigence stricte. Si vous ne voyez pas la ligne, ajoutez-la.

~~~yaml
- /var/elabftw/exports:/var/lib/elabftw/exports
~~~

Si la ligne était présente, changez `/elabftw/exports` en `/var/lib/elabftw/exports`.

Ajuster la propriété avec notre nouvel utilisateur:

~~~bash
mkdir -p /var/elabftw/exports
chown -R elabftw-worker:elabftw-worker /var/elabftw/exports
~~~

#### Résumé pour les volumes

La section `volumes` devrait alors ressembler à :

~~~yaml
volumes:
  - /var/cache/elabftw:/var/cache/elabftw
  - /var/elabftw/web:/var/lib/elabftw/uploads
  - /var/elabftw/exports:/var/lib/elabftw/exports
~~~

Assurez-vous que l'utilisateur `elabftw-worker` peut écrire dans ces dossiers.

##### Même chose pour les Quadlets

Ceci est un exemple Quadlets, ignorer cette section si vous utilisez Docker Compose.

~~~conf
[Container]
Volume=/var/cache/elabftw:/var/cache/elabftw:Z
Volume=/var/elabftw/web:/var/lib/elabftw/uploads:Z
Volume=/var/elabftw/exports:/var/lib/elabftw/exports:Z
~~~

### Certificats TLS

Si vous exécutez le conteneur en mode HTTPS (ce qui signifie `DISABLE_HTTPS` est `false`, la valeur par défaut), alors vous devez modifier env et les volumes. La cert et la clé sont maintenant indiquées par `TLS_CERT_PATH` et `TLS_KEY_PATH` env vars.

Lisez la documentation sur la configuration TLS à partir de cette page : [Configuration TLS](../installation/3-tls.md#option-b-https-mode-with-lets-encrypt-certificates).

### Ports

Dans la section `ports:`, nous allons devoir changer le port interne `443` en `8080`.

Modifier cette ligne :

~~~yaml
ports:
  - '443:443'
~~~

À cette ligne :

~~~yaml
ports:
  - '443:8080'
~~~

C'est le côté droit qui doit être modifié : le port d'écoute dans le conteneur.

Pour les Quadlets, ajustez PublishPort si vous utilisez cette option ou ajustez votre proxy inverse pour utiliser le port 8080.

### Environnement

Certaines variables d'environnement ne sont plus pertinentes et doivent être supprimées de votre configuration. Supprimez ces variables d'environnement :

~~~
ENABLE_IPV6
ELABFTW_USER
ELABFTW_GROUP
ELABFTW_USERID
ELABFTW_GROUPID
INDIGO_URL
ENABLE_LETSENCRYPT
SERVER_NAME
SILENT_INIT
USE_INDIGO
USE_FINGERPRINTER
FINGERPRINTER_URL
FINGERPRINTER_USE_PROXY
~~~

### Pas d'IPV6 dans le conteneur

Nous avons supprimé le support pour IPv6 dans le conteneur. Vous pouvez toujours utiliser IPv6 pour exposer le service au monde extérieur, mais le processus `nginx` à l'intérieur du conteneur n'a pas besoin d'écouter sur la pile réseau IPv6.

### Chem-plugin

L'addon `chem-plugin` peut maintenant être complètement supprimé ! Il n'est plus utile :

- Indigo/Ketcher est maintenant en cours d'exécution dans le navigateur via le travailleur WASM
- Le code openbabel pour les empreintes digitales composées est maintenant exécuté dans le conteneur principal

Il est alors sûr de supprimer tout le bloc `chem-plugin` dans votre fichier docker.

### OpenCloning dans Quadlets

Si vous utilisez OpenCloning en tant qu'utilisateur avec Quadlets, assurez-vous d'ajouter :

`Environment=GUNICORN_CMD_ARGS=--worker-tmp-dir=/dev/shm --no-control-socket`

Ou le travailleur mourra quand une demande arrivera.

### MySQL Mode de connexion persistante

La variable d'environnement `USE_PERSISTENT_MYSQL_CONN` est maintenant par défaut `false`. Il était `true` par défaut mais cela a causé plus de problèmes qu'il ne l'a résolu, donc maintenant il est réglé à `false`. Cela aura un impact si vous ne définissez pas cette valeur mais que vous vous attendez à ce que ce soit `true` pour une raison quelconque. Si c'est le cas, ajoutez-le explicitement.

### Les journaux d'accès NGINX utilisent désormais des JSON structurés

Le format de journal d'accès par défaut de NGINX a été remplacé par un format JSON structuré fournissant beaucoup plus d'informations diagnostiques, y compris des ID de requête, des temporisations de requête et de réponse en amont, des tailles de réponse, des informations de connexion et des taux de compression. Les administrateurs qui analysent les journaux d'accès NGINX doivent mettre à jour leur configuration de traitement des journaux en conséquence.

### MySQL 8.4 devient la version minimum supportée

Le MySQL 8.0 a atteint sa fin de vie officielle le 30 avril 2026. eLabFTW version 6 fonctionne toujours avec MySQL 8.0, mais la version MySQL officiellement prise en charge est 8.4.
