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

:::note
Si vous ne souhaitez pas installer `elabctl`, vous pouvez obtenir un fichier de configuration Docker Compose avec :

~~~bash
curl -so docker-compose.yml "https://get.elabftw.net/?config"
~~~
:::
