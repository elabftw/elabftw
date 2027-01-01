---
sidebar_position: 2
---

# Configurer les services

## Avec elabctl

Démarrez l'assistant de configuration avec :

~~~bash
sudo elabctl install
~~~

Cela vous aidera à configurer les services et à créer un fichier de configuration (`/etc/elabftw.yml` par défaut).

## Sans elabctl

Pour une nouvelle installation avec les chemins par défaut, créez un compte système dédié s’il n’existe pas encore :

~~~bash
sudo useradd --system --user-group --no-create-home --shell /usr/sbin/nologin elabftw-worker
~~~

Préparez les répertoires sur l’hôte et relevez l’UID et le GID du compte :

~~~bash
sudo install -d -m 750 -o elabftw-worker -g elabftw-worker /var/elabftw/web /var/elabftw/exports /var/cache/elabftw
sudo install -d -m 750 -o 999 -g 999 /var/elabftw/mysql
id elabftw-worker
~~~

Dans `docker-compose.yml`, remplacez les valeurs d’UID et de GID dans `user` et `tmpfs` du service `web`. Vérifiez que `DB_PASSWORD` et `MYSQL_PASSWORD` sont identiques, que `MYSQL_ROOT_PASSWORD` est distinct et que `SECRET_KEY` est renseignée. Définissez `SITE_URL` avec l’URL complète de votre instance.

## Dans les deux cas

Adaptez les volumes, les certificats TLS, les ports et les paramètres de proxy dans votre fichier de configuration. Sans `elabctl`, utilisez `docker-compose.yml` partout où le guide indique `/etc/elabftw.yml`.

Les commentaires du fichier vous guident dans cette configuration.
