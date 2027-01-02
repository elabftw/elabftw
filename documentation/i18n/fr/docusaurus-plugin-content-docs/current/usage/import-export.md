---
sidebar_position: 6
title: Import et export
---

# Import et export

## Introduction

Vos données doivent pouvoir circuler librement entre les outils que vous utilisez. eLabFTW propose plusieurs formats d’import et d’export, ainsi qu’une [API publique](../usage/api.md) pour automatiser les échanges.

Cette page décrit les fonctionnalités d'importation et d'exportation disponibles dans eLabFTW.

## Importation des données {/* #importing-data */}

L'importation de données peut être utilisée pour faciliter l'ingestion de plusieurs enregistrements dans le système actuel. Cela peut également être un moyen pratique de transférer des données entre les systèmes. Par exemple, un groupe de recherche quittant une institution peut exporter toutes les données de son équipe et les importer dans la nouvelle institution.

L'importation peut se faire depuis l'interface web, accessible à tous les utilisateurs, mais aussi depuis la ligne de commande (CLI), qui est uniquement accessible aux administrateurs système ayant accès au conteneur. L'importation CLI est la méthode recommandée pour importer des fichiers volumineux (comme une exportation complète de l'équipe), car elle empêche des problèmes tels que les délais d'attente, si l'importation prend trop de temps.

Deux types de fichiers sont actuellement pris en charge pour l'importation : `.eln` (vnd.eln+zip) et `.csv` (text/csv).

### Importation d'une archive .eln {/* #importing-a-eln-archive */}

Vous pouvez importer des données à partir d'une archive `.eln` générée par tout logiciel ELN conforme au [Spécification](https://github.com/TheELNConsortium/TheELNFileFormat/blob/master/SPECIFICATION.md).

L'importation d'un fichier `.eln` créé par une instance eLabFTW produira les meilleurs résultats. Cette documentation se concentre sur ces.

Un `.eln` peut contenir tout type de données :

* Expériences
* Modèles d'expériences
* Ressources
* Catégories de ressources

eLabFTW va récupérer le type de chaque entrée via son attribut [genre](https://schema.org/genre). Vous pouvez également forcer le type d'entrée en sélectionnant un dans le menu déroulant (interface utilisateur Web) ou en utilisant l'option `--type` (CLI). La même logique s'applique au choix de la catégorie appropriée.

### Importation via une interface web

Rendez-vous sur l'onglet "Importer" de votre page de profil en sélectionnant "Importer" dans le menu en haut à droite.

Sélectionnez un fichier `.eln` pour afficher les options d'importation. Cliquez ensuite sur Importer.

#### Limites d'importation

Pour protéger les ressources du serveur, les importations `.eln` via l'interface Web appliquent les limites par défaut suivantes :

| Limite | Défaut | Variable d'environnement |
| --- | --- | --- |
| Membres des archives (fichiers et répertoires) | 10 000 | `IMPORT_MAX_MEMBERS` |
| Taille non compressée d'un seul fichier | 1 Gio | `IMPORT_MAX_MEMBER_BYTES` |
| Taille totale non compressée | 1 Gio | `IMPORT_MAX_TOTAL_BYTES` |
| Taux de compression (fichiers supérieurs à 1 MiB) | 1 000:1 | `IMPORT_MAX_COMPRESSION_RATIO` |
| Taille du `ro-crate-metadata.json` | 32 MiB | `IMPORT_MAX_METADATA_BYTES` |

Les administrateurs système peuvent ajuster ces limites grâce aux variables d'environnement correspondantes. Le téléchargement compressé doit également correspondre à la limite de taille du serveur.

Pour les archives volumineuses, utilisez [Importation CLI](#importing-through-cli) chaque fois que possible. `bin/console import:eln` contourne toutes ces limites d'archive, y compris pendant `--dry-run`.

### Importation via CLI {/* #importing-through-cli */}

:::note
Cette approche est uniquement disponible pour les administrateurs système ayant accès au shell.
:::

Si vous souhaitez importer une archive `.eln` assez grande (par exemple une exportation complète de l'équipe), la CLI est la meilleure approche. Afficher l'aide avec :


~~~bash
docker exec -it -u nginx:nginx elabftw bin/console import:eln -h
~~~

Comme vous pouvez le voir, il y a deux arguments obligatoires, le chemin vers le fichier et l'ID d'équipe où l'importation sera effectuée. La première chose à faire est de copier le fichier au bon endroit dans le conteneur. Il doit être dans le dossier `/elabftw/exports`. Copiez-le avec une commande similaire à celle-ci :

~~~bash
docker cp your.eln elabftw:/elabftw/exports/
~~~

Déterminez l'ID de l'équipe en regardant l'onglet Équipes du panneau Sysconfig, où l'ID sera affiché à côté de l'équipe. Ensuite, importez votre fichier avec :

~~~bash
# import in team 12 and be verbose
docker exec -it -u nginx:nginx elabftw bin/console import:eln -vv your.eln 12
# import in team 25, force everything to be owned by user 5 and be extra verbose
docker exec -it -u nginx:nginx elabftw bin/console import:eln -vvv your.eln 25 --userid 5
# import in team 42, force everything to be of type "Resources" with category "6"
docker exec -it -u nginx:nginx elabftw bin/console import:eln --type items --category 6 your.eln 42
~~~

Par défaut, si vous omettez l’option `--userid`, eLabFTW attribue les entrées en comparant les adresses électroniques des utilisateurs sur les serveurs source et destination. Vous pouvez ainsi transférer les données même si les identifiants `userid` diffèrent entre les deux instances. Si le propriétaire d’une entrée n’a pas de compte sur l’instance de destination, l’import en crée un.


### Importation d'un fichier .csv

Si vous avez déjà des Ressources cataloguées dans un fichier Excel ou une base de données File Maker, vous pouvez les importer dans eLabFTW avec un fichier.csv.
Un fichier .csv est un format de fichier très simple. Vous pouvez enregistrer un fichier .xlsx ou .ods dans ce format. Si vous utilisez Microsoft Office, assurez-vous de sélectionner "CSV UTF-8" dans le menu déroulant. Il doit être "plat", ce qui signifie que la première ligne est le nom des colonnes et que toutes les lignes suivantes correspondent à une entrée.

Pour obtenir une importation réussie, assurez-vous de suivre ces instructions :

1. Préparation du fichier

Il est important de vous assurer que le fichier que vous allez importer est "clean". Ouvrez votre fichier (.xls/.xlsx/.ods/.csv) dans un éditeur comme LibreOffice Calc ou Microsoft Excel.

Assurez-vous qu'il n'y a pas de lignes vides ou d'informations supplémentaires en dehors des données principales. Et que vous n'avez pas de colonnes avec le même nom ou des colonnes sans informations utiles.

Vous devriez avoir un certain nombre de colonnes et de lignes, ressemblant à cela:



| Nom | Hôte | Cible | Référence | Vendeur | Stockage |
| -------------------- | -------- | -------------- | ----------- | -------------- | --------- |
| Anti α-actin | Souris | Humain | AB3148 | Abcam | -20°C |
| Anti γ-tubulin | Lapin | Humain | AB1337 | Abcam | +4°C |
| Anti β-actin | Souris | Humain | SC47778 | Santa Cruz | -20°C |
| Anti GAPDH | Lapin | Humain | 2118S | Cell Signaling | -20°C |
| Anti Histone H3 | Lapin | Humain | 4499S | Cell Signaling | +4°C |
| Anti CD4 | Rat | Souris | 100401 | BioLegend | +4°C |
| Anti GFP | Lapin | Étiquette GFP | A11122 | Thermo Fisher | -20°C |
| Anti FLAG (M2) | Souris | Étiquette FLAG | F1804 | Sigma-Aldrich | +4°C |



Vous devez maintenant avoir une colonne nommée **title**. C'est la colonne qui sera choisie comme titre de l'entrée eLabFTW une fois importée. Cette colonne ne doit pas nécessairement être la première, mais elle doit être là. Ici nous allons changer la colonne "Nom". Alors maintenant ça ressemble à ça :

| title | Hôte | Cible | Référence | Vendeur | Stockage |
| -------------------- | -------- | -------------- | ----------- | -------------- | --------- |
| Anti α-actin | Souris | Humain | AB3148 | Abcam | -20°C |
| Anti γ-tubulin | Lapin | Humain | AB1337 | Abcam | +4°C |
| Anti β-actin | Souris | Humain | SC47778 | Santa Cruz | -20°C |
| Anti GAPDH | Lapin | Humain | 2118S | Cell Signaling | -20°C |
| Anti Histone H3 | Lapin | Humain | 4499S | Cell Signaling | +4°C |
| Anti CD4 | Rat | Souris | 100401 | BioLegend | +4°C |
| Anti GFP | Lapin | Étiquette GFP | A11122 | Thermo Fisher | -20°C |
| Anti FLAG (M2) | Souris | Étiquette FLAG | F1804 | Sigma-Aldrich | +4°C |


Si vous souhaitez inclure des balises pendant l'importation, ajoutez une colonne `tags` et séparez les balises multiples avec un caractère `|`. Vous pouvez également ajouter une colonne `metadata` contenant des métadonnées valides eLabFTW JSON.

#### Comment les colonnes sont traitées

- `title` devient le titre d'entrée et est requis.
- `body` devient le texte principal (HTML). Pour importer Markdown, ajoutez une colonne `content_type` avec la valeur `2` (`1` est HTML).
- `date` devient la date définie par l'utilisateur. Préférez le format `YYYY-MM-DD`.
- `category_title` et `status_title` deviennent la catégorie et le statut. Une catégorie ou un statut manquant est créé si nécessaire.
- `metadata` est traité comme eLabFTW métadonnées JSON.
- `tags` sont ajoutés comme balises et doivent être séparés par `|`.
- `location` crée ou réutilise un chemin de stockage des ressources. Séparez ses niveaux avec `/`, par exemple `Building C / Floor 2 / Freezer 4`.
- `quantity` et `unit` fixent la quantité stockée à l'emplacement, par exemple `25` et `mL`.
- `canread` et `canwrite` contiennent des autorisations au format eLabFTW JSON.
- `rating`, lorsqu'il est présent, doit être une valeur de 0 à 5.

Toutes les autres colonnes sont importées en tant que champs personnalisés. Les valeurs qui sont des URL valides sont créées en tant que champs URL ; les autres valeurs sont créées en tant que champs texte.

Une fois que vous êtes satisfait du fichier, exportez-le sous forme de fichier UTF-8 `.csv`. Créez un deuxième fichier contenant uniquement l'en-tête et deux ou trois lignes et utilisez ce fichier plus petit pour tester l'importation en premier.

### Importation du fichier via l'interface web

Sélectionnez **Importation** dans le menu utilisateur pour ouvrir l'onglet Importer de votre page Profil, puis sélectionnez votre fichier CSV de test.

<figure>
  <img src="/img/import-csv-select-file.webp" width='285px' alt="Sélection d'un fichier CSV depuis l'onglet Importer de la page Profil" />
  <figcaption>Sélectionnez le fichier CSV pour afficher les options d'importation disponibles.</figcaption>
</figure>

Choisissez si chaque ligne va créer une expérience ou une ressource. Sélectionnez la catégorie de destination, le propriétaire (disponible pour les administrateurs) et les autorisations de lecture et d'écriture.

<figure>
  <img src="/img/import-csv-options.webp" width='450px' alt="Options d'importation CSV pour le type d'entité, la catégorie, le propriétaire et les autorisations" />
  <figcaption>Choisissez le type de destination et les options appliquées aux entrées importées.</figcaption>
</figure>

### Utiliser un modèle d'expérience ou de ressource

Pour les importations d'expériences et de ressources, vous pouvez sélectionner un modèle existant. Choisissez **N’utilisez pas de modèle** pour créer des entrées directement depuis le fichier CSV ou sélectionnez un modèle pour utiliser sa structure et ses valeurs par défaut pour chaque ligne importée.

Lorsqu'un modèle est sélectionné :

- chaque ligne crée une nouvelle entrée à partir de ce modèle;
- les valeurs CSV `title`, tags, emplacement des ressources et métadonnées sont appliquées à la nouvelle entrée;
- un champ personnalisé dont le nom correspond à un champ modèle conserve le type et la configuration du champ modèle tout en recevant la valeur importée;
- une colonne CSV non réservée qui ne correspond pas à un champ de modèle est ajoutée en tant que nouveau champ personnalisé;
- Les valeurs importées manquantes dans un champ Sélectionner, Sélectionner un champ, Radio ou Sélectionner plusieurs champs sont ajoutées aux choix disponibles.

Si le fichier CSV contient une colonne JSON `metadata` et des colonnes individuelles correspondant aux mêmes champs personnalisés, eLabFTW fusionne les deux dans les métadonnées du modèle. Les colonnes CSV individuelles sont appliquées en dernier et ont donc priorité pour les champs correspondants.

:::tip
Testez avec deux ou trois lignes avant d'importer le fichier complet. Vérifiez les types de champs personnalisés, les listes de choix, les balises et les emplacements des ressources. Si le résultat est correct, supprimez les entrées de test et importez le fichier CSV complet.
:::

Cliquez sur **Importation**. Chaque ligne CSV crée une entrée. L'importation signale une erreur si une ligne ne peut pas être traitée.

### Contrôler l’importation avec l’API

Si vous voulez avoir un contrôle total sur le processus d'importation, vous pouvez utiliser quelques lignes de Python pour effectuer l'importation. Suivez notre [tutoriel pour importer des données depuis des fichiers tableurs](../tutorials/import-csv.md).


### Importation de composés via CLI (fichier csv)

:::note
Cette approche est uniquement disponible pour les administrateurs système ayant accès au shell.
:::

Si vous travaillez avec une grande base de données de composés, utiliser la CLI est une approche plus efficace. Afficher l'aide avec :

~~~bash
docker exec -it elabftw bin/console import:compounds -h
~~~

Le fichier doit être disponible à l'intérieur du conteneur au niveau /elabftw/exports. Utilisez les éléments suivants pour copier votre fichier dans le conteneur :

~~~bash
docker cp your_compounds.csv elabftw:/elabftw/exports/
~~~

Déterminez l'ID de l'équipe en regardant l'onglet Équipes du panneau Sysconfig, où l'ID sera affiché à côté de l'équipe. Ensuite, importez votre fichier avec :

~~~bash
# import in team 2 and be verbose
docker exec -it elabftw bin/console import:compounds -vv your_compounds.csv 2
# import in team 25, force everything to be owned by user 5 and be extra verbose
docker exec -it elabftw bin/console import:compounds -vvv your_compounds.csv 25 --userid 5
~~~

### Préparation du fichier CSV pour l'importation

Une chose à savoir est que la commande import a une option (`-p`) pour faire correspondre les composés avec PubChem, via le CAS ou PubChem CID. Ainsi un fichier .csv avec une seule colonne `cas` ou `pubchemcid` est suffisant pour importer des composés dans eLabFTW.

Lors de l'importation, il existe une option pour créer automatiquement une ressource pour chaque composé importé. La ressource sera liée au composé et son titre sera le nom du composé. Pour cela, il suffit de fournir l'ID de la catégorie de ressource avec le drapeau `-c`.

Pour importer des emplacements/conteneurs avec quantité et unités, utilisez les colonnes :

- `location` : comme une valeur séparée par `/`. Par exemple : « Bâtiment C / Étage 2 / Salle de chimie ». Notez qu'il est possible de spécifier un autre séparateur, ce qui peut être utile si vos données existantes utilisent un autre caractère que `/`.
- `quantity` : il doit s'agir d'un nombre correspondant à la quantité stockée
- `unit`: cette valeur doit être telle que μg, mg, g, kg, mL

Les informations relatives à la sécurité du SGH d'un composé peuvent être fournies avec ces colonnes. Lors de l'importation depuis PubChem, il vient de PubChem à la place :

- `ghs_signal_word`: `Danger` ou `Warning`
- `ghs_statements` : les codes des mentions de danger et des conseils de prudence, séparés par des virgules ou des espaces. Par exemple : "H225, H319, P210, P305+P351+P338". Les codes sont sensibles à la casse (H360FD n'est pas H360Fd), et les codes inconnus sont ignorés.

D'autres colonnes telles que `inchi`, `smiles`, `molecularweight`, `molecularformula` seront également associées et importées dans le composé.

Colonnes CSV prises en charge : `cas`, `chebi_id`, `chembl_id`, `dea_number`, `drugbank_id`, `dsstox_id`, `ec_number`, `hmdb_id`, `inchi`, `inchikey`, `iupacname`, `is_antibiotic`, `is_antibiotic_precursor`, `is_cmr`, `is_controlled`, `is_corrosive`, `is_drug`, `is_drug_precursor`, `is_explosive`, `is_explosive_precursor`, `is_flammable`, `is_gas_under_pressure`, `is_hazardous2env`, `is_hazardous2health`, `is_nano`, `is_oxidising`, `is_radioactive`, `is_serious_health_hazard`, `is_toxic`, `is_ed2health`, `is_ed2env`, `is_pbt`, `is_pmt`, `is_vpvb`, `is_vpvm`, `kegg_id`, `metabolomics_wb_id`, `molecularformula`, `molecularweight`, `name`, `nci_code`, `nikkaji_number`, `pharmgkb_id`, `pharos_ligand_id`, `pubchemcid`, `rxcui`, `smiles`, `unii`, `wikidata`, `wikipedia`.

Une fois que vous avez votre fichier CSV prêt, envoyez-le à votre administrateur système et dites-lui s'il doit être importé avec PubChem et si vous souhaitez créer des ressources.

### Correspondre à une base de données existante

Peut-être avez-vous déjà une catégorie de ressource : "Composés chimiques" par exemple, avec des composés associés à un champ personnalisé "CAS". Et vous souhaitez importer les composés déjà existants dans la table Composés dans eLab afin qu'ils existent comme composés appropriés.

Pour ce faire, l'importation doit être effectuée avec l'option de commande `--match-with`, qui correspondra à une ressource existante via sa valeur de champ personnalisée. Par exemple : `--match-with cas` importe le composé et le lie à la ressource où un champ personnalisé `cas` a la même valeur que la ligne de la colonne `cas` dans le.csv.


## Exportation des données

### Exporter via une interface web

L'onglet Exporter de votre profil permet une exportation complète de toutes vos données, dans plusieurs formats. Cliquez sur "Créer une nouvelle exportation" pour configurer la façon dont vous souhaitez que les données soient exportées. Une entrée "Fichier n'est pas prêt" sera affichée. Attendez quelques secondes et cliquez sur "Actualiser". Une fois que vous voyez un lien vers le fichier, vous pouvez cliquer dessus et télécharger le fichier exporté.

Les exportations très longues seront toujours traitées si vous fermez votre navigateur ou naviguez.

Remarque à l'attention des administrateurs système : sur une instance donnée, les tâches d'exportation ne sont traitées qu'une seule fois. Les utilisateurs peuvent chacun conserver seulement 6 fichiers exportés. Ils sont stockés dans `exports` dans le dossier racine elabFTW. Le dossier `exports` peut être mappé vers un chemin en dehors du conteneur pour éviter de dépasser le quota d'utilisation du disque du conteneur.
Cela peut être fait en ajoutant une entrée correspondante à `/etc/elabftw.yml` sous le mappage existant pour le chemin de téléchargement. Dans l'exemple ci-dessous, le dossier exports est mappé vers `/var/elabftw/exports`.

~~~yaml
volumes:
    # this is where you will keep the uploaded files persistently
    # for Windows users it might look like this
    # - D:\Users\Nico\elab-data\web:/elabftw/uploads
    # host:container
    - /var/elabftw/web:/elabftw/uploads
    # mapping of exports folder
    - /var/elabftw/exports:/elabftw/exports
~~~

### Exporter via CLI

En tant que Sysadmin avec accès au shell, vous pouvez exporter une équipe entière, ce qui peut être utile si cette équipe migre hors de votre instance par exemple. Utilisez `bin/console export:eln -h`. Le seul argument est l'ID d'équipe que vous souhaitez exporter.

Il va tout exporter dans un fichier.eln, que vous devez copier hors du conteneur. Ce fichier peut être réimporté ultérieurement sur une autre instance.

Remarque importante : Import/Export est uniquement pris en charge entre les instances de la même version, de préférence la dernière version !

## Outils tiers

### elAPI

Le Centre universitaire de calcul (URZ, division FIRE) de l'Université de Heidelberg a développé un outil en ligne de commande **elAPI** pour faciliter certaines opérations. Voir aussi : https://github.com/uhd-urz/elAPI/.

### plugins elAPI

Le CRC 1638 du Centre universitaire de biochimie de Heidelberg (BZH) a construit un outil au-dessus d'elAPI pour faciliter les actions d'importation / exportation. Voir aussi : https://github.com/sfb1638/elAPI_Plugins.
