---
sidebar_position: 4
---

# Démarrer les services

Vous devriez maintenant avoir un fichier de configuration fonctionnel (`/etc/elabftw.yml`) et pouvez démarrer les services avec :

~~~bash
sudo elabctl start
# same as: docker compose -f /etc/elabftw.yml up -d
~~~

## Installer la structure de base de données

Après le premier démarrage, vous devez installer la base de données avec :

~~~bash
sudo elabctl initialize
# same as: docker exec -it elabftw bin/init db:install
~~~
