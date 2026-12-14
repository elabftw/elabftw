---
sidebar_position: 4
title: Guide de l’administrateur système
---

# Guide de l’administrateur système

## Aperçu général

Le Sysadmin :

* Est le premier utilisateur enregistré
* A accès au panneau Sysconfig avec des paramètres généraux ayant un impact sur chaque équipe hébergée sur le serveur
* Peut créer/éditer/supprimer des équipes
* Peut envoyer un e-mail de masse à tous les utilisateurs
* Peut définir la langue par défaut
* Peut configurer les services d'horodatage
* Peut modifier les paramètres de sécurité (nombre de tentatives de connexion, validation manuelle des nouveaux utilisateurs, authentification multifacteur, complexité du mot de passe, etc.)
* Il est possible d'avoir plusieurs comptes 'Sysadmin'

Généralement, un compte Sysadmin sera attribué à un technicien. La même personne qui a accès à la console du serveur.

## Configuration du courriel (requis)

S'il n'y a qu'une seule chose à faire après une installation, c'est de configurer le courrier électronique. Sinon les utilisateurs ne pourront pas réinitialiser leur mot de passe ni recevoir de notifications !

Pour configurer eLabFTW pour envoyer des e-mails, vous aurez besoin des informations d'identification pour un service SMTP. Si vous utilisez un service SMTP sans authentification, cela fonctionne aussi.

Allez dans le panneau Sysadmin. Vous verrez cet avertissement :

<figure>
  <img src="/img/sysconfig-email-warning.png" alt="sysconfig-email-warning" />
  <figcaption>Alerte email.</figcaption>
</figure>

Cliquez sur l'onglet "Email" et ajoutez les informations demandées pour vous connecter à votre serveur SMTP.

Si vous ne savez pas quoi faire, je vous recommande fortement d'utiliser [SMTP2GO](https://get.smtp2go.com/xj1zy4rvle6v) (utilisez ce lien de parrainage), ils fournissent un plan gratuit qui sera probablement suffisant pour votre cas d'utilisation.

![smtp2go](/img/smtp2go.jpg)

Créer un compte en utilisant ce lien: [SMTP2GO](https://get.smtp2go.com/xj1zy4rvle6v). Une fois connecté, ajoutez un utilisateur SMTP : il vous fournira un identifiant et un mot de passe pour vous connecter au serveur SMTP "mail.smtp2go.com". Entrez ces informations d'identification dans le panneau Sysadmin et testez l'envoi d'un e-mail.

## Configurer la sauvegarde

Voir le [page de sauvegarde](../install/backups.md) dédié.


## Configurer les équipes `(optional)` {/* #configure-teams-optional */}
Si votre instance héberge différents groupes/équipes de recherche, vous pouvez les créer à partir du panneau Sysadmin (`sysconfig.php`).

Vous pouvez également modifier le nom de l'équipe par défaut. Dans la capture d'écran ci-dessous, il y a quatre équipes. L'ID d'organisation est un attribut que vous pouvez définir si vous souhaitez utiliser les informations envoyées par un service d'authentification externe (tel que SAML ou LDAP) pour affecter une équipe à un nouvel utilisateur. Il vous permet essentiellement de faire correspondre une équipe sur eLabFTW avec une équipe dans votre répertoire.

L'attribut "Visible" vous permet de cacher une équipe de la page "Enregistrer". Utilisez-le pour l'équipe administrative. Seule une équipe complètement vide peut être supprimée.

<figure>
  <img src="/img/sysconfig-teams.png" alt="sysconfig-teams" />
  <figcaption>Les équipes.</figcaption>
</figure>

## Configurer l'authentification `(optional)`

eLabFTW prend actuellement en charge quatre mécanismes d'authentification :

* Authentification locale : email + mot de passe stocké localement (dans la base de données eLabFTW), c'est le
* Authentification SAML : utilisez un ou plusieurs fournisseurs d'identité (IDP) pour authentifier les utilisateurs. Voir dédié [Page de documentation SAML](../install/post-install/authentication/3-saml.md).
* Authentification LDAP : vérifiez la connexion avec un service LDAP. Voir dédié [Page de documentation LDAP](../install/post-install/authentication/4-ldap.md).
* Authentification externe : utilisez les en-têtes de requête ajoutés par votre propre middleware pour authentifier l'utilisateur (_e.g._ Apache's auth_mellon)

Il est possible d’avoir plusieurs mécanismes en même temps mais recommandé de ne laisser qu’un seul visible aux utilisateurs. Donc si vous configurez LDAP ou SAML, désactivez la connexion locale pour que les utilisateurs ne soient pas confus.

### Exemple de configuration 1 : seuls les administrateurs peuvent créer des comptes

Si vous souhaitez empêcher les utilisateurs d'enregistrer des comptes depuis la page Enregistrer mais que vous souhaitez tout de même autoriser les administrateurs à créer des comptes d'utilisateurs locaux dans leur équipe, utilisez ces paramètres :

- activez "Admins can create local accounts" depuis l'onglet Server du panneau Sysconfig (activé par défaut).
- dans l'onglet Auth local, désactiver "Activer la création de compte local"

### Exemple de configuration 2 : les comptes ne peuvent être créés qu'à partir de SAML

Si vous voulez que les comptes d'utilisateurs n'existent que par une réponse SAML valide, utilisez ces paramètres :

- désactiver "Admins peuvent créer des comptes locaux" depuis l'onglet Serveur du panneau Sysconfig (activé par défaut)
- dans l'onglet Auth local, désactivez "Activer la création de compte local" et "Afficher le formulaire de connexion local"
- dans l'onglet SAML, définissez "Si l'utilisateur n'existe pas encore, que faire?" pour "Créer l'utilisateur à la volée"

### Exemple de configuration 3 : utiliser LDAP principalement, mais permettre aux administrateurs de créer des comptes utilisateurs locaux pour des collaborateurs externes

Configurez les paramètres LDAP depuis l'onglet LDAP. Ensuite, vous avez le choix : vous pouvez masquer le formulaire de connexion local avec "Afficher le formulaire de connexion local" désactivé depuis l'onglet Auth local, ou le garder activé et les utilisateurs peuvent sélectionner "Local" ou "LDAP" depuis la page de connexion (LDAP sera sélectionné par défaut), ce qui peut être déroutant pour certains utilisateurs (car ils ne savent pas à quoi Local ou LDAP correspond). C'est à vous. Si vous masquez la connexion locale, les collaborateurs externes devront ajouter "?letmein" à l'URL de la page de connexion afin de pouvoir sélectionner Connexion locale.

Assurez-vous que « Les administrateurs peuvent créer des comptes locaux » depuis le premier onglet est activé et que si vous avez un filtre sur les domaines de messagerie, les emails des collaborateurs externes peuvent s'adapter.

### Je n’arrive plus à me connecter !

Si vous avez désactivé l'authentification locale et ne pouvez pas vous connecter en raison de l'échec de votre autre méthode, vous devrez exécuter cette requête SQL (`elabctl mysql` vous donnera une invite MySQL si vous utilisez le service Dockerized MySQL) :

~~~sql
update config set conf_value = '1' where conf_name = 'local_auth_enabled';
~~~


### Configurer l'horodatage `(optional)`

eLabFTW fournit un moyen facile de faire [Trusted Timestamping](https://en.wikipedia.org/wiki/Trusted_timestamping) pour vos expériences, afin que vous puissiez avoir une forte valeur juridique pour votre cahier de laboratoire.

Par défaut, il est configuré pour utiliser [pki.dfn.de](https://www.pki.dfn.de/zeitstempeldienst/) comme <abbr title='Time Stamping Authority'>TSA</abbr>. Il est gratuit pour les chercheurs. Le seul problème est qu'ils n'ont pas la certification ETSI pour ce service (bien que leur infrastructure PKI soit certifiée ETSI TS 102 042).

Donc si vous avez besoin d'une certification plus forte, vous devriez opter pour une solution commerciale fournissant une manière :rfc:`3161` d'horodatage des documents. Nous recommandons [Universign.com](https://www.universign.com), car ils sont parmi les plus sérieux et reconnus <abbr title='Time Stamping Authority'>TSA</abbr> là-bas, mais n'hésitez pas à utiliser celui que vous préférez.

Sélectionnez une autorité d’horodatage (TSA) dans la liste ou indiquez l’URL, l’identifiant et le mot de passe de celle de votre choix.

La preuve SciMatic peut également être sélectionnée dans cette liste. Il ne s'agit pas d'un service RFC 3161 et nécessite uniquement une clé API, entrée dans le champ mot de passe. Voir [Reçus SciMatic Proof](traceability-and-auditability.md#scimatic-proof-receipts).

Rappelez-vous : aucune donnée n'est envoyée au `TSA (TimeStampingAuthority)`, seul le hachage des données est envoyé, donc aucune information ne peut fuir !

#### Configurer l'horodatage automatique

Vous pouvez vouloir automatiser l'horodatage des expériences et ne pas compter sur les utilisateurs déclenchant l'action manuellement. Pour cela, vous devez configurer une tâche récurrente (cronjob ou minuterie système) qui appellera une commande console.

La commande est : `bin/console experiments:timestamp --help`. Il nécessite un argument qui est l'id de l'utilisateur faisant le timestamp. Dans la plupart des cas, l'utilisation de `1` fonctionnera. Vous pouvez également créer un utilisateur spécifique à cette fin.

Par défaut, toutes les expériences modifiées au cours de la semaine écoulée seront horodatées. Vous devez donc ajuster votre périodicité des tâches récurrentes pour l'aligner avec le paramètre `--modified-since / -m`. Utilisez des termes anglais comme « 1 mois » ou « 2 semaines » pour cette option.

Exemple :

~~~cron
# timestamp all the modified experiments from past week
# run on every Saturday at 3AM
0 3 * * 6 docker exec elabftw bin/console experiments:timestamp 1

# timestamp all the modified experiments of past month
# run the first day of the month at 3AM, in verbose mode
0 3 1 * *  docker exec elabftw bin/console experiments:timestamp 1 -m "1 month" -v
~~~


## Configurer le stockage `(optional)`

Par défaut, les fichiers téléchargés sont stockés dans le dossier `uploads/` monté en dehors du conteneur pour la persistance. Vous pouvez choisir d'utiliser un service compatible S3 (boîtes) pour stocker ces fichiers. L'onglet "Uploads" vous permet de configurer ce stockage.

Pour utiliser le stockage S3, définissez `ELAB_AWS_ACCESS_KEY` et `ELAB_AWS_SECRET_KEY` dans votre fichier de configuration. Vous pouvez utiliser `bin/console uploads:migrate` pour migrer des fichiers localement téléchargés existants vers le stockage S3.

Exemple de réglage avec Scaleway S3 :

* Nom du godet : elabftw-example
* Région S3 : fr-par
* Point final S3 : https://s3.fr-par.scw.cloud
* Préfixe du chemin S3 : uploads
* Vérifier le certificat TLS : activé

## Mettre à jour régulièrement

Il est important de garder votre installation à jour avec les dernières corrections de bugs et les nouvelles fonctionnalités.

Inscrivez-vous à [la newsletter](http://eepurl.com/bTjcMj) pour être averti lorsqu'une nouvelle version est sortie ou sélectionnez « Releases only » à partir du bouton « Watch » de GitHub sur le [page de dépôt](https://github.com/elabftw/elabftw).

Voir les instructions pour la mise à jour eLabFTW sur [Page de mise à niveau](../install/upgrade/update.md).

## Panneau Sysadmin

### Onglet Serveur

#### Paramètres
Remarque concernant le paramètre « Autoriser le paramètre d'autorisation de base « Moi seul » » : si vous souhaitez empêcher les utilisateurs d'utiliser cette autorisation de base, sélectionnez Non ici.

Pour passer en revue les entrées existantes et modifier toutes les entrées avec l'autorisation de base "Only Me" et la définir sur "Only Me + Admins", vous pouvez exécuter ces requêtes SQL :

~~~sql
-- experiments read permissions
update experiments set canread = json_set(canread, '$.base', 20) where
json_extract(canread, '$.base') = 10;

-- experiments write permissions
update experiments set canwrite = json_set(canwrite, '$.base', 20) where
json_extract(canwrite, '$.base') = 10;
~~~

#### Configuration de l’annuaire distant

Ignorez ceci si vous n'êtes pas un laboratoire du CNRS.

Cela vous permet d'interroger un point de terminaison externe pour obtenir une liste des utilisateurs pouvant être ajoutés à la base de données des utilisateurs locaux eLabFTW.

### Onglet Utilisateurs

Sysadmin peut gérer les utilisateurs de la même manière que les administrateurs gèrent les utilisateurs de leur équipe, mais Sysadmins dispose d'options supplémentaires, telles que la modification des mots de passe ou des attributs et la gestion des équipes des utilisateurs.

Pour intégrer un utilisateur à plusieurs équipes, recherchez un utilisateur et double-cliquez sur sa ligne pour ouvrir une fenêtre modale. Dans la section "Gérer des équipes pour les utilisateurs", vous pouvez ajouter ou supprimer des équipes ou archiver un utilisateur dans une équipe donnée. Un utilisateur peut être administrateur dans une équipe et non administrateur dans une autre.

<figure>
  <img src="/img/sysadmin-manage-teams.png" alt="sysadmin-manage-teams" />
  <figcaption>Gérer des équipes pour un utilisateur.</figcaption>
</figure>

L'attribut "Is Owner" vous permet de déterminer quels sont les administrateurs d'une équipe qui sont les "propriétaires" de l'équipe. Il n'a aucun impact nulle part et est purement un attribut informationnel.

Notez que vous pouvez donner à un administrateur les droits pour gérer également l'association entre les utilisateurs et les équipes.

#### Réinitialisation 2FA

Si un utilisateur perd son téléphone, il peut avoir besoin de réinitialiser deux facteurs. Cette action ne peut être effectuée que par un compte Sysadmin. Double cliquez sur la ligne utilisateur dans la table des utilisateurs et sélectionnez "Désactiver 2FA" en bas de la fenêtre modale.

<figure>
  <img src="/img/disable-2fa.png" alt="disable-2fa" />
  <figcaption>Désactiver le bouton 2FA sur le mode utilisateur.</figcaption>
</figure>

#### Usurper l'identité d'un utilisateur

L'usurpation d'identité vous permet de voir eLabFTW exactement comme un utilisateur donné : son tableau de bord, ses entrées (y compris celles qui ne sont visibles que par lui), ses équipes et ses paramètres. Il est utile pour aider un utilisateur qui signale un problème ou pour vérifier ce qu'un utilisateur peut ou ne peut pas accéder.

Pour commencer, double-cliquez sur la ligne utilisateur dans la table des utilisateurs et cliquez sur le bouton "Impruser l'identité" au bas de la fenêtre modale. Après confirmation, vous êtes connecté en tant que cet utilisateur et une bannière rouge est affichée en haut de chaque page: "Vous vous faites passer pour un utilisateur. en mode lecture seule. » Pour revenir à votre propre compte, cliquez sur "Déconnexion et retour à mon compte" dans cette bannière. Se déconnecter tout en usurpant l'identité met également fin à l'usurpation.

L'usurpation d'identité est **lecture seule** : rien ne peut être créé, modifié ou supprimé au nom de l'utilisateur usurpé. Une telle action est refusée avec un message d'erreur et la connexion à la base de données elle-même est en lecture seule pendant la durée de la demande. En outre:

* les entrées ne peuvent pas être ouvertes en mode édition (cela les verrouillerait pour les autres utilisateurs);
* changer d’équipe n’est pas possible : vous restez dans l’équipe où l’usurpation d’identité a commencé ;
* les secrets de l'utilisateur ne sont jamais révélés: les clés de signature privées, les secrets de signature du webhook et les clés d'accès des entrées sont cachés;
* L'usurpation d'identité ne fonctionne que dans l'interface Web: elle n'est pas possible avec une clé API;
* vous ne pouvez pas vous faire passer pour un utilisateur tout en usurpant déjà l’identité de quelqu’un et vous ne pouvez pas vous faire passer pour vous-même;
* Seuls les utilisateurs pouvant se connecter peuvent être usurpés : leur compte doit être validé, non archivé et non expiré dans au moins une équipe.

En tant que Sysadmin, vous pouvez toujours vous faire passer pour n'importe quel utilisateur de l'instance. Si l'utilisateur ne fait pas partie de l'équipe que vous êtes actuellement connecté, la première équipe où il peut se connecter est utilisée.

Les administrateurs peuvent également être autorisés à usurper l'identité des utilisateurs, avec le paramètre "Autoriser les administrateurs à usurper l'identité des utilisateurs de leur équipe" dans la section "Configuration de l'inscription et de l'authentification" de l'onglet Serveur. Il est désactivé par défaut. Lorsqu'elle est activée, un administrateur trouvera le bouton "Impersonner" dans la table des utilisateurs de son panneau d'administration, avec ces restrictions, afin que l'usurpation d'identité ne lui accorde jamais plus d'accès que ce qu'il a déjà :

* l'utilisateur doit être dans l'équipe où l'administrateur est actuellement connecté ;
* toutes les équipes de l'utilisateur doivent être des équipes où l'administrateur est également administrateur;
* L’utilisateur ne peut pas être administrateur Sysadmin, administrateur (dans une équipe) ou avoir le droit de gérer les utilisateurs et les équipes.
* L'utilisateur ne peut pas avoir le droit de gérer les composés ou les emplacements des stocks, sauf si l'administrateur a également ce droit.

Ces conditions sont vérifiées à nouveau à chaque requête : si le paramètre est désactivé ou si l'imitateur perd ses privilèges en usurpant son identité, la session est terminée.

Chaque usurpation d'identité est enregistrée dans le [journaux d'audit](#audit-logs), avec les événements "Impussion commencée" et "Impussion arrêtée". Le demandeur est l'utilisateur qui a usurpé l'identité et la cible est l'utilisateur usurpé.


## Surveillance

### Healthchecks

Pour surveiller le service nginx, utilisez le point de terminaison `/healthcheck`, qui répond avec le code d'état `204` si nginx fonctionne.

Pour surveiller le service php-fpm, utilisez `/php-ping`, qui répond avec le code d'état `200` si php-fpm fonctionne.

Pour surveiller le nginx, le php-fpm et la connexion MySQL, utilisez `/healthcheck.php`, qui répond avec les codes d'état `200` et `ok` dans le corps de la réponse si tout fonctionne.

### Métrique

Pour collecter des mesures à partir du service php-fpm, utilisez `/php-status`, qui répond avec des informations sur les processus php-fpm. Voir la [PHP FPM État de la documentation de la page](https://www.php.net/manual/en/fpm.status.php) pour plus de détails.

Pour collecter des mesures à partir du service nginx, utilisez `/nginx-status`, qui répond avec des informations sur les processus nginx. Voir la [Documentation du module d'état Nginx](https://nginx.org/en/docs/http/ngx_http_stub_status_module.html) pour plus de détails.

Pour collecter des mesures sur l'instance eLabFTW elle-même, telles que le nombre d'expériences ou de fichiers téléchargés, un point de terminaison OpenMetrics 1.0 est exposé sur `/metrics`. Pointez votre collecteur tel que Prometheus vers ce point de terminaison pour recueillir des mesures périodiquement.

Les pages `/php-status`, `/nginx-status` et `/metrics` sont protégées par **Authentification de base** :

* Utilisateur: `elabftw`
* password : la valeur de la variable d'environnement `STATUS_PASSWORD`

Si cette variable n'est pas définie (par défaut), un mot de passe aléatoire inconnu sera généré mais jamais affiché.

Tous les points de terminaison ci-dessus ne produiront pas une entrée de journal d'accès.

## Journalisation

### Journaux d’accès et d’erreurs

Les journaux produits par eLabFTW, nginx ou PHP-FPM sont redirigés vers `/dev/stdout` et `/dev/stderr` du conteneur. Ils apparaissent avec la commande `docker logs elabftw`. Par défaut, le pilote de journalisation est `local`, ce qui signifie qu'il va créer des fichiers sur l'hôte.

Il est recommandé d'émettre des journaux vers un service centralisé, en utilisant un pilote de journalisation différent, tel que `syslog` ou `graylog` ou `loki` (par grafana). Pour cela, modifiez la configuration du fichier de composition pour inclure les paramètres corrects pour votre infrastructure.

### Journaux d'audit {/* #audit-logs */}

Il est possible de configurer les journaux d'audit pour qu'ils soient émis dans les journaux généraux, en plus d'être stockés dans la base de données. Il pourrait être important pour vous de garder une trace de ces actions dans un service centralisé et déporté. Pour activer ce comportement, allez dans l'onglet Journal des audits du panneau Sysconfig et activez "Emettre des journaux d'audit avec le journal des erreurs PHP". Le message de l'événement est JSON et a cette structure :


~~~javascript
{
category_value: number,
category_name: string,
message: string,
requester_userid: number,
target_userid: number
}
~~~

Exemple :

~~~javascript
{
    "category_value": 10,
    "category_name": "Login",
    "message": "User logged in",
    "requester_userid": 1,
    "target_userid": 1
}
~~~

Vous pouvez ensuite configurer votre système de connexion centralisé pour interpréter ces messages afin de créer des requêtes avancées.

## Instance de préproduction

Une instance intermédiaire, parfois appelée « pré-production », est une autre instance eLabFTW fonctionnant en parallèle avec l'instance de production et utilisée pour tester les mises à niveau ou les modifications de configuration sans impacter l'instance de production.

Il est fortement recommandé de configurer une instance intermédiaire.

### Comment créer une instance de préproduction

1. Copier le fichier de configuration de l'instance de production (`/etc/elabftw.yml`) dans un autre dossier (`/path/to/elabftw-staging/docker-compose.yml`)
2. Modifiez la valeur `SITE_URL` : par exemple de elab.uni.de à elab-test.uni.de
3. Modifiez le `volumes` pour qu'il pointe vers un autre dossier que celui de production, pour les deux conteneurs

Bien sûr, ajustez ces instructions en fonction de votre configuration. Essayez d'avoir la configuration la plus similaire entre les deux. Si vous utilisez le stockage NFS avec un serveur MySQL externe, faites de même pour une instance intermédiaire.

Démarrez votre instance de préproduction avec : `docker compose up -d`. Assurez-vous d'ajuster le DNS, les certificats, les équilibreurs de charge et les proxys inverses en conséquence.

Utilisez les instructions [Restaurer la sauvegarde](../install/backups.md#how-to-restore-a-backup) pour copier vos données de production dans l'instance intermédiaire. Il est recommandé de le faire régulièrement, surtout avant les mises à jour, de sorte que les données de mise en scène sont les mêmes que les données de production et que vous n'aurez pas de surprises. C'est aussi une bonne occasion de tester vos sauvegardes, si cela n'a pas été automatisé.

Avant une version majeure, mettez à jour l'instance intermédiaire, en demandant éventuellement aux utilisateurs si tout semble bien sur cette instance et une fois que tout est validé, vous pouvez mettre à niveau l'instance de production.

.. Note: Il est recommandé de publier une annonce générale depuis l'onglet Communications du panneau Sysconfig pour informer les utilisateurs qu'il s'agit d'une instance de test, les empêchant de saisir des données par erreur.

## Correction des problèmes d'authentification après la mise à niveau de MySQL 8.0 vers 8.4 {/* #fix-authentication-issues-after-upgrading-from-mysql-80-to-84 */}

MySQL 8.4 désactive le plugin d'authentification `mysql_native_password` obsolète par défaut.

Si certains utilisateurs MySQL utilisent encore ce plugin d'authentification, ils ne pourront plus se connecter après la mise à niveau de MySQL 8.0 vers 8.4.

Selon la façon dont la connexion est établie, vous pouvez voir une erreur d'authentification telle que :

~~~text
ERROR 1045 (28000): Access denied for user 'user'@'host' (...)
~~~

Les opérations qui utilisent explicitement le plugin désactivé peuvent signaler :

~~~text
ERROR 1524 (HY000): Plugin 'mysql_native_password' is not loaded
~~~

Pour réactiver temporairement le plugin, commencez le conteneur MySQL avec :

~~~yaml
command: --mysql-native-password=ON
~~~

Connectez-vous ensuite à MySQL à l'aide d'un compte administratif et trouvez les utilisateurs qui utilisent toujours `mysql_native_password` :

~~~sql
SELECT user, host, plugin
FROM mysql.user
WHERE plugin = 'mysql_native_password';
~~~

Migrer chaque utilisateur affecté vers `caching_sha2_password` :

~~~sql
ALTER USER 'user'@'host'
    IDENTIFIED WITH caching_sha2_password
    BY 'password';
~~~

Répétez cette opération pour tous les utilisateurs concernés.

Une fois qu'aucun utilisateur ne dépend de `mysql_native_password`, supprimez l'option temporaire `--mysql-native-password=ON` et redémarrez MySQL normalement.

`mysql_native_password` est obsolète et ne doit être activé que temporairement pour permettre la migration vers `caching_sha2_password`.

## Correction de l'avertissement de dépréciation pour le stockage de mot de passe ancien

Si votre journal MySQL est rempli de "WARNING "sha256_password' est obsolète et sera supprimé dans une version future." messages, vous voudrez mettre à jour le mécanisme de stockage de mot de passe. Ce message est présent car vous avez la ligne `command: --default-authentication-plugin=mysql_native_password` présente dans votre fichier de composition. C’était nécessaire avant, mais ce n’est plus le cas et même obsolète.


:::warning
Assurez-vous d'avoir une sauvegarde de votre base de données MySQL en premier!
:::

Tout d'abord obtenir un shell mysql racine :

~~~bash
docker exec -it mysql bash
mysql -uroot -p$MYSQL_ROOT_PASSWORD
~~~

~~~sql
-- List users
mysql> select host, user, plugin from mysql.user;
-- Change password and use modern mechanism
mysql> alter user 'elabftw'@'%' identified with caching_sha2_password by '<elabftw password>';
mysql> alter user 'root'@'%' identified with caching_sha2_password by '<root password>';
mysql> alter user 'root'@'localhost' identified with caching_sha2_password by '<root password>';
~~~


Supprimez ensuite la ligne dans le fichier de composition du Docker et redémarrez le conteneur.

## Migrer les téléchargements du stockage local vers S3

Dans certains contextes, il pourrait être avantageux d'utiliser le stockage sauvegardé S3 pour les fichiers téléchargés. Si vous souhaitez déplacer vos fichiers téléchargés existants (dossier `uploads/`) vers un stockage S3, voici les étapes à suivre :

1. Exécutez `bin/console uploads:check` juste pour vérifier que tout est beau et dandy
2. Configurer le conteneur pour utiliser le stockage S3 : ajouter `ELAB_AWS_{ACCESS/SECRET}_KEY`
3. Dans le panneau Sysconfig, configurez votre compartiment depuis l'onglet "UPLOADS", testez en téléchargeant un fichier dans une expérience
4. Une fois que S3 est correctement configuré, exécutez `bin/console uploads:migrate`. Cela copiera tous vos fichiers stockés localement dans le compartiment S3
5. La dernière étape consiste à supprimer le dossier `/elabftw/uploads/` monté sur bind de la configuration du runtime du conteneur.

## Outils de ligne de commande

Le conteneur est livré avec deux outils CLI: `bin/console` et `bin/init`. Ils fournissent des utilitaires pour Sysadmins tels que l'exportation d'équipe en tant que.eln.

Vous pouvez lister les commandes disponibles avec `bin/console list` ou `bin/init list`.

Exemple : `docker exec -it elabftw bin/console list`.

Vérifiez un manuel de commande avec le drapeau `-h`. Par exemple : `bin/console prune:entries -h`.

## Connexions externes

Si vous exécutez eLabFTW derrière un proxy bloquant toutes les connexions sortantes, vous devrez autoriser ces connexions pour que l'application fonctionne correctement :

- votre service d'horodatage (par exemple, Universign sera https://ws.universign.eu)
- pour les horodatages blockchain: https://certify.bloxberg.org
- pour les reçus de preuve SciMatic : https://api.scimatic.net

Vous voudrez également vous assurer que le conteneur eLabFTW peut se connecter aux services `chem-plugin` et `opencloning` s'ils ne sont pas hébergés sur le même réseau ou sont pare-feu.

Ce sont les seuls points de terminaison externes auxquels le service doit accéder. Sinon, il fonctionne complètement isolé du monde extérieur.

Pour OpenCloning, le backend doit accéder à quelques services, selon ceux que vous autorisez, voir Configuration OpenCloning : https://github.com/manulera/OpenCloning/blob/c6ab6e07477853369f042166f59803a81b7b7d96/docker-compose.yml#L38-L39.
