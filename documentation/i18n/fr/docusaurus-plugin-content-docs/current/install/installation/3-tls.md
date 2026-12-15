---
sidebar_position: 3
---

# Note sur les certificats TLS

Le conteneur eLabFTW peut exécuter un serveur HTTP ou HTTPS. Les deux seront exécutés en interne sur le port 8080. Cette page décrit plusieurs options que vous pouvez choisir concernant la configuration TLS.

## Option A : mode HTTP avec un proxy inverse (Apache, nginx, HAProxy, traefik, ...)

Vous pouvez exécuter le conteneur en mode HTTP uniquement si un proxy inverse placé en amont assure la terminaison TLS et transmet l'en-tête `X-Forwarded-Proto`.

- Set `DISABLE_HTTPS=true`

Des exemples de configuration de proxy inverse peuvent être trouvés ici : https://github.com/elabftw/elabftw/tree/master/documentation/config_examples/.

## Option B : mode HTTPS avec certificats Let's Encrypt {/* #option-b-https-mode-with-lets-encrypt-certificates */}

Pour demander des certificats Let's Encrypt, vous devez installer `certbot` et rendre votre serveur accessible au public. Consultez la documentation officielle Let's Encrypt pour votre système : https://letsencrypt.org/getting-started/.

Lorsque vous demandez un nouveau certificat, assurez-vous que le port 80 est ouvert (et aussi le port 443 pour eLabFTW si c'est celui que vous voulez utiliser). Une fois certbot installé, la commande à utiliser pourrait ressembler à ceci :

`certbot certonly --standalone -d elab.example.org`

- Set `DISABLE_HTTPS=false`
- Set `TLS_CERT_PATH=/etc/letsencrypt/live/<YOUR-DOMAIN>/fullchain.pem`
- Set `TLS_KEY_PATH=/etc/letsencrypt/live/<YOUR-DOMAIN>/privkey.pem`

Montez les répertoires `live` et `archive` car les certificats sont des liens symboliques.

Dans la section `volumes:` :
- `/etc/letsencrypt/live/<YOUR-DOMAIN>:/etc/letsencrypt/live/<YOUR-DOMAIN>:ro`
- `/etc/letsencrypt/archive/<YOUR-DOMAIN>:/etc/letsencrypt/archive/<YOUR-DOMAIN>:ro`

L'utilisateur exécutant le conteneur (elabftw-worker) doit avoir un accès en lecture aux fichiers.

## Option C : mode HTTPS avec certificats personnalisés

Le serveur web dans le conteneur attend des certificats TLS un ordre et un format particuliers. Assurez-vous que votre fichier de certificat contient des certificats dans cet ordre : `<certificate> <intermediate ca> <root ca>`, avec encodage PEM.

- Set `DISABLE_HTTPS=false`
- Set `TLS_CERT_PATH=/etc/elabftw/certs/name-of-your-cert.pem`
- Set `TLS_KEY_PATH=/etc/elabftw/certs/name-of-your-key.pem`
- Fixation `/path/to/your/certs` à `/etc/elabftw/certs`. Donc dans la section `volumes:` ça devrait ressembler à : `- /etc/my-certs-for-tls/elabftw:/etc/elabftw/certs:ro`

L'utilisateur exécutant le conteneur (elabftw-worker) doit avoir un accès en lecture aux fichiers.

## Option D : mode HTTPS avec certificat autosigné

:::warning
Utilisez-le uniquement à des fins de test!
:::

Le conteneur peut générer son propre certificat auto-signé. Ce certificat ne sera pas approuvé et les utilisateurs verront un avertissement qu'ils devront ignorer. N'utilisez pas cette option.

- Définir `DISABLE_HTTPS=false`.
- Définir `GENERATE_TLS_CERT=true`.

## Configurer le renouvellement du certificat TLS

Si vous avez utilisé l'option A, B ou C (ce qui signifie que vous avez déjà configuré un certificat TLS) et que vous ne connaissez pas la procédure de renouvellement du certificat TLS, suivez les instructions ci-dessous.

**Vous devez configurer une tâche récurrente pour renouveler le certificat**, pour ne pas expirer et bloquer les utilisateurs.

Cette section ne décrit que la façon de renouveler les certificats générés via Let's Encrypt, car ce sera le cas le plus probable. Les certificats Let's Encrypt ne sont valables que pour une courte période et le renouvellement doit être automatisé ([En savoir plus ici](https://letsencrypt.org/2015/11/09/why-90-days)).

Vous trouverez la documentation pour le renouvellement avec `certbot` ici : [certificats renouvellement certbot](https://eff-certbot.readthedocs.io/en/stable/using.html#renewing-certificates).

Exemple si vous utilisez le conteneur en mode HTTPS (avec des certificats montés dans le conteneur, Options B ou C).

~~~bash title="/usr/local/bin/elabftw-renew-cert.sh"
certbot renew --post-hook "docker exec elabftw reload nginx"
~~~

Dans l'exemple ci-dessus, nous rechargeons le service nginx dans le conteneur afin que le nouveau certificat soit récupéré par le serveur Web.

Si vous avez utilisé l'option A, vous devrez peut-être recharger votre proxy inverse et il n'est pas nécessaire de recharger le serveur Web d’eLabFTW. Exemple avec Apache :

~~~bash title="/usr/local/bin/elabftw-renew-cert.sh"
certbot renew --post-hook "systemctl restart apache2"
~~~

Vous devez ensuite exécuter cela quotidiennement avec une tâche cron ou une minuterie.

Exemple de cronjob à exécuter à 03:12 tous les jours:

~~~cron
12 3 * * * /usr/local/bin/elabftw-renew-cert.sh
~~~

Si vous rencontrez des problèmes ou si quelque chose n'est pas clair, n'hésitez pas à rejoindre le salon de discussion eLabFTW pour trouver de l'aide: [gitter chat (salle des matrices)](https://gitter.im/elabftw/elabftw).
