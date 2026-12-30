---
sidebar_position: 1
---

# Installer elabctl

Nous vous conseillons d’installer `elabctl`. Ce script Bash facultatif simplifie la gestion de votre installation eLabFTW.


~~~bash
# get the program and make it executable
curl -sL --fail --show-error https://get.elabftw.net -o elabctl && chmod +x elabctl
# add it to a directory in your $PATH
sudo mv elabctl /usr/local/bin/
~~~

## Installation sans elabctl

Pour une nouvelle installation, placez-vous dans un répertoire privé et conservez ce répertoire pour les étapes suivantes. Le fichier contient les mots de passe et la clé secrète. La commande suivante limite sa lecture et son écriture à votre compte et refuse d’écraser un fichier existant.

~~~bash
(umask 077 && set -C && curl -fsSL 'https://get.elabftw.net/?config' > docker-compose.yml)
~~~

Si le téléchargement échoue, ne poursuivez pas avec un fichier incomplet. Si vous avez déjà une configuration, conservez-la et vérifiez ses permissions avec `chmod 600 docker-compose.yml`.
