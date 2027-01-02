---
sidebar_position: 4
---

# Démarrer les services

Avec `elabctl` :

~~~bash
sudo elabctl start
~~~

Sans `elabctl`, depuis le répertoire contenant votre fichier de configuration :

~~~bash
sudo docker compose -f docker-compose.yml config -q && sudo docker compose -f docker-compose.yml up -d
~~~

## Installer la structure de base de données

Après le premier démarrage, initialisez la base de données une seule fois avec `elabctl` :

~~~bash
sudo elabctl initialize
~~~

Ou, sans `elabctl` :

~~~bash
sudo docker compose -f docker-compose.yml exec web bin/init db:install
~~~
