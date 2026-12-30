---
sidebar_position: 3
title: Documentation pour les développeurs
---

# Documentation pour les développeurs

## Utilisez le dernier doc

Assurez-vous que vous lisez la version "edge" de la documentation, qui est construite à partir de la branche `master`. Regardez en haut à droite de votre écran, sélectionnez Edge dans le sélecteur de version.

Une autre chose est que cette documentation est destinée aux utilisateurs GNU/Linux. Si vous êtes sous Windows ou MacOS, vous devrez adapter certaines choses. Nous ne fournissons actuellement pas de documentation détaillée pour les utilisateurs Windows ou MacOS, car nous sommes de fervents amateurs de logiciels open source et considérons ces systèmes d'exploitation comme des logiciels espions.

## Introduction

Selon votre expérience, le projet eLabFTW peut sembler intimidant au premier abord, car il utilise beaucoup de technologies différentes : Docker, Yarn, Webpack, Composer, TypeScript, Scss, ...

Mais ne craignez rien, car il existe toute une documentation sur le démarrage et vous êtes déjà en train de la lire ;)

## Note sur les dépôts

Le projet eLabFTW a tout ce dont vous avez besoin dans le dépôt [elabftw/elabftw](https://github.com/elabftw/elabftw) :

- Le code source eLabFTW est en `src/`, `var/` et `web/`
- Les conteneurs sont en `containers`
- La documentation est en `documentation/`
- Les spécifications api sont en `apidoc/`

Nous avions auparavant des dépôts séparés, mais nous avons tout fusionné en un seul, ce qui est beaucoup mieux.

Le présent document est généré à partir des fichiers de réduction des marques dans [/dossier de documentation de elabftw](https://github.com/elabftw/elabftw/tree/master/documentation). Donc si vous devez changer la documentation, elle sera là.

L'image Docker est construite à partir du code [/conteneurs/dossier elabimg](https://github.com/elabftw/elabftw/tree/master/containers/elabimg).

D'autres dépôts intéressants sont :

- [elabftw/elabapi-python](https://github.com/elabftw/elabapi-python) pour la bibliothèque python API

Le reste de cette documentation est environ elabftw/elabftw.

## Note sur les branches

La cible pour les Pull Requests est la branche `master`.

Les releases sont étiquetées depuis une branche `release/X.Y`. Et les versions des correctifs sont construites à partir de bugfixes de sélection des cerises dans `master`.

## Note sur les images

Le `elabftw/elabimg` est l'image du runtime de production. Dans dev, vous voulez exécuter l'image `elabftw/elabdev`.

### Organisation du code

* Les pages réellement accessibles sont dans le répertoire web/ (experiments.php, database.php, login.php, etc...)
* Le reste est en web/app/ ou src/ pour les classes PHP
* src/Models contient des classes avec CRUD (Créer, Lire, Mettre à jour, Détruire)
* src/Services, src/Elabftw contiendra des services ou des classes utilitaires
* Une nouvelle classe sera chargée automatiquement grâce à l'utilisation de PSR-4 avec Compositeur (nomespace Elabftw\\Elabftw)
* Voir aussi les scripts en `src/tools`

## Travailler avec JavaScript

Tout le code JavaScript est écrit en [TypeScript](https://www.typescriptlang.org/) en `src/ts`. Pendant la construction, il est converti en JS par `tsc`. Il est ensuite empaqueté par [Webpack](https://webpack.js.org/).

Lorsque vous travaillez sur certains JS, ce que vous voulez est de pouvoir enregistrer le fichier et voir immédiatement les modifications. Pour cela, utilisez `yarn watchjs` pour construire le JS et surveiller les changements. Maintenant les changements prendront un temps très court à compiler et seront visibles.

Vous voudrez également configurer votre éditeur de texte préféré pour afficher les erreurs TypeScript lors de l'écriture du code.

Utilisez vanille JS et interdire l'utilisation de sélecteurs ou fonctions jQuery.

## Migrations de bases de données {/* #database-migrations */}

Les modifications apportées aux bases de données sont gérées via des migrations SQL dans `src/sql/`. Les anciens fichiers numérotés `schemaNNN.sql` sont conservés pour la mise à niveau des installations existantes, mais les nouveaux changements utilisent des fichiers de migration avec des identifiants UUIDv7. N'incrémentez pas `SchemaVersionChecker::REQUIRED_SCHEMA` lorsque vous ajoutez une nouvelle migration.

Générez une paire de fichiers de migration depuis la racine du référentiel :

~~~bash
bin/console dev:genschema add_step_groups
~~~

Le nom optionnel est converti en suffixe compatible avec les noms de fichiers. Cette commande crée deux fichiers, par exemple :

* `src/sql/migration-<uuid>_add-step-groups.sql` : SQL pour appliquer la modification.
* `src/sql/migration-<uuid>_add-step-groups.down.sql` : SQL pour annuler la modification.

Modifiez les deux fichiers pour que la modification puisse être appliquée et annulée. Mettez également à jour `src/sql/structure.sql` pour refléter la structure finale pour les installations fraîches (et `src/Models/Config.php` si la modification de configuration est par défaut). Les fichiers générés sont des modèles ; `dev:genschema` ne met pas à jour la base de données ou `structure.sql` lui-même.

Les compilations de production génèrent `BuildInfo::MIGRATIONS` via le crochet `pre-autoload-dump` de Composer, de sorte que les requêtes n'analysent pas le répertoire SQL. Définissez `DEV_MODE=true` pour découvrir les fichiers de migration directement pendant le développement. Exécutez `composer dump-autoload` pour régénérer la liste de migration de production après avoir ajouté ou supprimé des fichiers.

Pour tester la migration sur votre base de données de développement :

~~~bash
bin/console db:update          # apply pending migrations
bin/console db:status          # list applied and pending migrations
bin/console db:check           # check whether an update is needed
bin/console db:revert <uuid>   # revert a specific migration
bin/console db:update          # apply it again
~~~

`db:revert` sans identifiant retourne le lot le plus récemment appliqué. `dev:forceschema <uuid>` marque une migration telle qu'appliquée sans exécuter SQL ; `dev:forceschema <uuid> --remove` marque une migration en attente. Ces commandes de développement modifient l'état de migration, pas la structure de la base de données.

Lors de la mise à jour, eLabFTW exécute tout schéma numéroté restant en premier, suivi des migrations en attente dans l'ordre des identifiants. Les nouvelles migrations doivent réussir même avec `db:update --force`, de sorte que les migrations partiellement appliquées ne peuvent pas être enregistrées comme terminées. Les migrations appliquées sont enregistrées dans la table `schema_migrations`, y compris leur horodatage par lots et par application. Sur les installations récentes, `structure.sql` inclut déjà la structure actuelle. Les migrations disponibles sont donc enregistrées telles quelles au lieu d'être exécutées à nouveau.

## Divers

* pour les modifications de base de données, suivez les instructions [Migrations de bases de données](#database-migrations) ci-dessus
* commentez votre code avec sagesse, ce qui est important est le pourquoi et non le
* Votre code doit suivre [les normes PSR](https://github.com/php-fig/fig-standards/blob/master/accepted/PSR-1-basic-coding-standard.md)
* ajouter un plugin à votre éditeur pour afficher les espaces blancs en rouge
* ajouter un plugin à votre éditeur pour afficher les erreurs PSR-1
* voir [editorconfig.org](https://editorconfig.org/) et configurer votre éditeur pour suivre les paramètres de `.editorconfig`
* Supprimer la nomenclature
* si vous voulez travailler sur la documentation, regardez dans le dossier `/documentation`
* si vous voulez faire des sauvegardes de votre installation de développement, vous devrez éditer `elabctl.conf` pour pointer vers les dossiers/fichiers de configuration corrects. Voir [exemple](https://github.com/elabftw/elabftw/blob/master/containers/elabctl/elabctl.conf)
* dans le langage camelCase; dans le langage html, séparation des tirets pour les CSS, camelCase pour JS
* Vérifiez les commandes dans la partie "scripts" du fichier `package.json`, beaucoup de belles choses là-dedans ;)

## Glossaire

* Expériences + Ressources + Expériences Modèles + Ressources Modèles = Entités. Donc quand vous voyez Entity cela signifie qu'il peut s'agir d'une expérience/modèle ou d'un élément de base de données.

Les ressources sont appelées items dans le code, les modèles de ressources sont appelés itemsTypes.

## Construire

Les fichiers javascript et css sont stockés sans minification dans le code source. Mais l'application utilise les versions réduites, donc si vous modifiez les fichiers javascript ou css, vous devez les reconstruire.

* Pour réduire les fichiers :

~~~bash
# install the packages first
yarn install
yarn buildall
~~~

D'autres commandes existent, voir `builder.js` (webpack), la partie `scripts` de `package.json` (fils). La feuille de style principale (`src/scss/main.scss`) est fournie par webpack avec le JavaScript. `yarn buildcss` ne construit que la feuille de style utilisée pour l'exportation PDF (`src/scss/pdf.scss`).

Lorsque vous travaillez sur le code, il est préférable que `yarn watchjs` soit exécuté afin que les modifications apportées aux fichiers TypeScript et SCSS soient immédiatement récupérées. Si vous travaillez sur `src/scss/pdf.scss`, utilisez `yarn watchpdfcss`.

## Essais

Les tests unitaires sont exécutés avec [PHPUnit](https://phpunit.de/). Ils ont besoin d'une base de données remplie, alors utilisez les scripts de fils ci-dessous : ils démarrent des conteneurs temporaires et exécutent `vendor/bin/phpunit` à l'intérieur.

~~~bash
yarn unit # will run the unit tests
yarn test # will run the full test suite
~~~

La couverture du code n'est pas collectée par défaut car elle ralentit la course. Utilisez `COVERAGE=1` pour obtenir un résumé du texte dans le terminal, HTML dans `tests/_output/coverage` et Clover XML dans `tests/_output/coverage.xml` :

~~~bash
COVERAGE=1 yarn unit
~~~

Les tests de bout en bout sont effectués avec Cypress.

### Exécuter Cypress en local

:::warning
Ce script ne fonctionne que sur le serveur d'affichage X11.
:::

Exécutez ce script pour démarrer Cypress avec tous les navigateurs localement, à partir d'une image Docker :

~~~bash
./tests/cypress/open_cypress.sh
~~~

## Gestion des exceptions

Voici quelques règles de base pour les exceptions introduites dans le code :

* Le code ne doit pas lancer une exception générique, mais une exception Elabftw.
* `ImproperActionException` lorsque la requête est incorrecte
* ForbiddenException pour les problèmes d'autorisation
* Pour le reste, l'erreur est enregistrée et un message d'erreur générique est affiché à l'utilisateur.
* Le code devrait lancer une exception dès que quelque chose ne va pas
* Les exceptions ne doivent pas être prises dans le code (modèles), seulement dans les contrôleurs
* Au lieu de retourner bool, les fonctions devraient jeter exception si quelque chose ne va pas. Cela élimine le besoin de vérifier la valeur de retour dans le code de consommation (quelque chose souvent oublié!)

## Faire une pull request

1. Avant de travailler sur une fonctionnalité, il est conseillé d'ouvrir un problème pour discuter de sa mise en œuvre.
1. Créer une branche à partir de `master`
1. Travailler sur une fonctionnalité
1. Assurez-vous que `yarn full` se termine sans erreurs
1. Ouvrir une pull request sur GitHub vers `master`

~~~bash
cd $dev/elabftw
git checkout -b my-feature
# modify the code, commit and push to your fork
# go to github.com and create a pull request
~~~

:::note
Un humain **doit** relire tout le code que vous proposez dans une pull request et vous **devez** tester vos modifications. Nous déconseillons les contributions soumises de manière autonome par un agent d’IA. Vous **devez** les signaler explicitement.
:::


## Ajouter une langue

* Ajouter lang sur poeditor.com
* Créer un nouveau dossier dans `src/langs`: `mkdir -p src/langs/<xx_YY>/LC_MESSAGES`
* Obtenez l'exportation .po depuis poeditor
* Enregistrez-le comme `messages.po` dans ce dossier
* Ouvrir avec poeditor et résoudre les problèmes
* Enregistrez le .mo
* Upload .po fixé à poeditor
* Ajoutez-le à `Enums/Language.php`
* Obtenez la traduction de Tinymce depuis [ce dépôt](https://github.com/mklkj/tinymce-i18n/tree/master/langs6)
* Renommer le fichier en 4 lettres dans `src/js/tinymce-langs`
* Modifier la première ligne du fichier pour correspondre au code
* Importez-le dans `tinymce.ts`
* Exécuter `bin/console dev:i18n4js`
* Importez-le dans `ts/i18n.ts`


## Ajouter un nouveau terme pour js i18n

* Ajouter le nouveau terme à src/Elabftw/i18n4Js.php dans le tableau de fonction retourné par la fonction `getTerms()`
* Exécuter `bin/console dev:i18n4js`

## Accéder à la base de données Docker MySQL avec phpmyadmin

Vous pouvez être utilisé pour accéder à votre base de données MySQL dev locale avec PHPMyadmin. L'environnement de développement démarre déjà un conteneur phpmyadmin (voir `containers/elabdev/docker-compose.yml`), il n'y a donc rien à décommenter.

Vous pouvez le rejoindre sur le port 8082. Allez sur [localhost:8082](http://localhost:8082). Connectez-vous avec votre utilisateur mysql (elabftw par défaut) et votre mot de passe mysql trouvé dans le service `mysql` du fichier de configuration. Vous devriez voir la base de données `elabftw` maintenant.

## Comment tester une auth externe

Pour tester facilement une authentification externe, modifiez le conteneur `/run/php/elabpool.conf` (il est généré à partir d'un modèle chaque fois que le conteneur démarre) et ajoutez à la fin :

~~~proto
env[auth_user] = ntesla
env[auth_username] = Nicolas
env[auth_lastname] = Tesla
env[auth_email] = "nico@example.com"
env[auth_team] = "Alpha"
~~~

Redémarrez le processus PHP avec : `reload php`.

Ensuite, configurez les clés correctes dans le panneau Sysconfig et l'authentification externe devrait fonctionner comme prévu.

## Tester LDAP

Décommentez les définitions des conteneurs ldap et ldap-admin dans le fichier de configuration. Ensuite, utilisez ldap-admin (en cours sur le port 6443 par défaut) pour vous connecter avec "cn=admin,dc=example,dc=org" et mot de passe "admin". Cliquez ensuite sur "dc=example,dc=org" dans le menu de gauche et sur "Créer une entrée enfant". Créer un groupe "Generic: Posix". Nous ne nous soucions pas du nom mais il est nécessaire d'en avoir un avant de créer notre utilisateur test.

Cliquez à nouveau sur "dc=example,dc=org" dans la gauche pour être à la racine, "Créer une entrée enfant" et sélectionnez "Generic: User Account". Dans le numéro GID, vous pouvez affecter le groupe précédemment créé. Une fois l'utilisateur créé, allez le sélectionner dans le menu de gauche et "Ajouter un nouvel attribut" : Email. Ajoutez le mail pour cet utilisateur. Vous devriez maintenant pouvoir vous connecter avec cet utilisateur après avoir activé ldap depuis le menu sysconfig. Les valeurs par défaut du script de remplissage doivent être bonnes sans modification.

## Installer un hook de pré-commit

Il est conseillé d'utiliser un crochet pré-commit pour exécuter des linters avant que le commit ne soit réellement terminé. Il empêche de faire un autre commit après pour "fix phpcs" ou "fix lintting". Allez dans `.git/hooks`. Et `cp pre-commit.sample pre-commit`. Modifiez-le et avant la dernière ligne avec le "exec", ajoutez ceci :

~~~bash
# eLabFTW linting pre-commit hook
reset="\e[0m"
red="\e[0;31m"
set -e
if ! docker exec elabftw yarn pre-commit
then
    printf "${red}error${reset} Pre-commit script found a problem!.\n"
    exit 1
fi
~~~

Maintenant, quand vous commettez il devrait exécuter ce script et empêcher la commit s'il y a des erreurs.

## Débogage des requêtes mysql

Connectez-vous en tant que root dans le conteneur MySQL :

~~~bash
docker exec -it mysql bash
mysql -uroot -p$MYSQL_ROOT_PASSWORD
mysql> SET GLOBAL general_log = ON;
# check where it is saved
mysql> SHOW VARIABLES WHERE Variable_name IN ('general_log','log_output','general_log_file');
# exit mysql
tail -f /var/lib/mysql/abcd1234.log
~~~

Cela va enregistrer toutes les requêtes.

## Accessibilité

Outils utiles pour travailler sur l'accessibilité :

- Module externe WAVE: https://addons.mozilla.org/en-US/firefox/addon/wave-accessibility-tool/
- Accessibilité des outils de développement firefox
- TitresCarte: https://addons.mozilla.org/en-US/firefox/addon/headingsmap/
- Section Accessibilité du phare de Chrome
