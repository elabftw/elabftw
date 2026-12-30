---
sidebar_position: 6
title: Sauvegardes
---

# Comment sauvegarder

## Introduction

Cette page documente comment sauvegarder une installation eLabFTW existante. Il est important que vous preniez le temps de vous assurer que vos sauvegardes fonctionnent correctement.

![Tu as sauvegardé ?](/img/didyoubackup.webp)

Il y a essentiellement trois choses à sauvegarder:

- La base de données MySQL (par défaut dans `/var/elabftw/mysql`) => gérée par `elabctl` à `mysqldump`
- Les fichiers téléchargés (par défaut dans `/var/elabftw/web`) => traités par `elabctl` à `borgbackup`
- Votre fichier de configuration (par défaut `/etc/elabftw.yml`) => **NON** géré exprès par `elabctl`, lire ci-dessous

Remarque importante : le fichier de configuration est sauvegardé **NON** avec les données. Ceci est fait pour éviter les secrets de regroupement (tels que le `SECRET_KEY` livré avec les données). Vous êtes responsable de la sauvegarde de vos valeurs de configuration (telles que mot de passe de base de données/IP/dossiers montés sur le lien/VAR ENV). Ceci est gardé séparé exprès. Nous recommandons fortement d'utiliser des outils de gestion de configuration tels que `ansible` pour gérer cet aspect.

Notez que si vous perdez vos valeurs de configuration, cela n'aura aucun impact sur vos données. Seul le mot de passe SMTP et le mot de passe TSA optionnel devront être rechiffrés avec un nouveau `SECRET_KEY`. Et lors du redéploiement, vous utiliserez un autre `DB_PASSWORD`, mais cela n'a aucun impact sur les données réelles. En tant que tel, les valeurs de configuration ne sont pas essentielles à l'intégrité de vos sauvegardes.

## Comment sauvegarder une installation Docker

### Note importante

Les instructions ci-dessous ne sont qu'une suggestion sur la façon de procéder. Si vous connaissez différents outils ou procédures pour sauvegarder des données, utilisez-les. En fin de compte, les données d’eLabFTW sont une base de données MySQL très classique et des fichiers encore plus classiques. Les points importants sont :

- Un autre point est que vous **jamais** avez trop de sauvegardes. Donc utilisez une sauvegarde complète de la machine virtuelle + mysqldump + copier des fichiers ici et là + faire un instantané du système de fichiers. Utilisez tous les outils à votre disposition. Lisez ce * postmortem* sur un [Gitlab.com panne et comment ils ont découvert comment cassé leurs procédures de sauvegarde ont été](https://about.gitlab.com/blog/2017/02/10/postmortem-of-database-outage-of-january-31).

### Avec elabctl

Utiliser la fonction de sauvegarde de `elabctl` est l'approche recommandée. La base de données MySQL sera mise en décharge grâce à `mysqldump` présent dans le conteneur `mysql`. Les fichiers téléchargés seront copiés avec [borgbackup](https://www.borgbackup.org/) et vous devez d'abord l'installer puis le configurer.

#### Configuration

Commencez par déterminer où vous voulez que le dépôt borg habite. Il peut être local ou distant (la télécommande est meilleure mais nécessite une configuration correcte de ssh pour y accéder). Il peut également être local mais sur un chemin monté sur réseau, ce qui le rend distant.

Après avoir installé borg, initialisez un nouveau dépôt avec :

~~~bash
# for a local path
borg init -e repokey-blake2 /path/to/elabftw-borg-repo
# for a remote (ssh) path
borg init -e repokey-blake2 someserver:/path/to/elabftw-borg-repo
~~~

Il est nécessaire d'utiliser [le fichier de configuration elabctl.conf](https://raw.githubusercontent.com/elabftw/elabftw/refs/heads/master/containers/elabctl/elabctl.conf). Placez ce fichier dans `/root/.config/elabctl.conf` et assurez-vous de spécifier les paramètres correctement.


#### Essai

Essayez la sauvegarde avec :

~~~bash
elabctl backup
~~~

Vous pouvez également utiliser `mysql-backup` pour sauvegarder uniquement la base de données MySQL :

~~~bash
elabctl mysql-backup
~~~

La commande `borg-backup` archive les fichiers téléversés et le répertoire de sauvegarde, qui peut contenir des sauvegardes MySQL. Elle ne crée pas de nouvelle sauvegarde MySQL.

~~~bash
elabctl borg-backup
~~~

::::warning
Important : vérifiez que tous les fichiers sont correctement créés et que vous pourrez les restaurer depuis une sauvegarde !
::::

### Sans elabctl

Tu es toute seule. Utilisez vos outils préférés pour sauvegarder la base de données MySQL et télécharger des fichiers.

## Rendre automatique en utilisant cron

Une bonne sauvegarde est automatique. Utilisez une tâche cronjob ou une tâche avec minuterie système pour déclencher la tâche de sauvegarde régulièrement (idéalement quotidiennement).

### Avec une cronjob

Si vous avez le service cron traditionnel en cours d'exécution, essayez:

~~~bash
crontab -e
~~~

Cela ouvrira le fichier cronjob en mode édition.

Ajoutez cette ligne en bas :

~~~cron
00 04 * * * /path/to/elabctl backup
~~~

Cela fera tourner le script tous les jours à 4h. Assurez-vous d'écrire le chemin complet vers `elabctl` car il pourrait ne pas être dans le `$PATH` pour cron.

### Avec un minuteur

Certains systèmes n'utilisent pas le service cron traditionnel, donc au lieu de l'installer, vous devriez utiliser un minuteur système (à condition que systemd soit votre système init, ce qui est très probable).

Vous devrez créer deux fichiers, un.service et un.timer.

Contenu de `/etc/systemd/system/elabftw-backup.service` :

~~~ini title="/etc/systemd/system/elabftw-backup.service"
[Unit]
Description=Backup eLabFTW data

[Service]
Type=oneshot
ExecStart=/path/to/elabctl backup
# Make sure to use a user with enough rights
User=root

[Install]
WantedBy=multi-user.target
~~~

Contenu de `/etc/systemd/system/elabftw-backup.timer` :

~~~ini title="/etc/systemd/system/elabftw-backup.timer"
[Unit]
Description=Backup eLabFTW data

[Timer]
OnCalendar=*-*-* 4:00:00
Persistent=true

[Install]
WantedBy=timers.target
~~~

Maintenant activez-le :

~~~bash
systemctl daemon-reload
systemctl enable --now elabftw-backup.timer
~~~

## Comment restaurer une sauvegarde {/* #how-to-restore-a-backup */}

Vous devriez avoir trois fichiers/dossiers pour commencer :

- MySQL dump
- Fichiers téléchargés
- Fichier de configuration

Pour extraire vos fichiers téléchargés depuis une sauvegarde borg :

~~~bash
export BORG_REPO=/path/to/borg/repo
export BORG_PASSPHRASE="your passphrase"
borg list
borg extract "::example-2022-07-14_13-37"
~~~

Voir la documentation sur la gestion de votre dépôt borg : [Borg extrait documentation](https://borgbackup.readthedocs.io/en/stable/usage/extract.html).

Restaurez les fichiers téléversés et la configuration. Adaptez les chemins et remplacez `elabftw-worker` par le compte utilisé par votre service `web` si nécessaire.

~~~bash
mv /path/to/uploaded-files-backup/* /var/elabftw/web
mv /path/to/configuration-backup-elabftw.yml /etc/elabftw.yml
# Utilisez l’UID et le GID définis par user dans le service web.
chown -R "$(id -u elabftw-worker):$(id -g elabftw-worker)" /var/elabftw/web
chmod 600 /etc/elabftw.yml
~~~

Maintenant nous importons la base de données SQL (le conteneur mysql doit être en cours d'exécution) :

~~~bash
gunzip mysql_dump-YYYY-MM-DD.sql.gz # uncompress the file
docker cp mysql_dump-YYYY-MM-DD.sql mysql:/ # copy it inside the mysql container
docker exec -it mysql bash # spawn a shell in the mysql container
mysql -uroot -p$MYSQL_ROOT_PASSWORD # login to mysql prompt
~~~

~~~sql
Mysql> drop database elabftw; # delete the brand new database
Mysql> create database elabftw character set utf8mb4 collate utf8mb4_0900_ai_ci; # create a new one
Mysql> use elabftw; # select it
Mysql> set names utf8mb4; # make sure you import in utf8 (don't do this if you are in latin1)
Mysql> source mysql_dump-YYYY-MM-DD.sql; # import the backup
Mysql> exit;
~~~

Vous devriez maintenant avoir votre ancienne installation :)
