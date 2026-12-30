---
sidebar_position: 5
title: Importer des anticorps depuis un tableur
---

Notre projet est d'importer des anticorps stockés dans un fichier tableur. Nous utiliserons un programme Python pour y parvenir.

Ce tutoriel vous montrera comment utiliser le HTTP REST API fourni par eLabFTW.

:::note
Nous utilisons la terminologie « fichier tableur » car Excel de Microsoft n'est pas le seul logiciel capable de traiter des feuilles de calcul et le format de fichier .xlsx n'est pas le seul format de fichier existant.
:::

## Description de haut niveau

Dans ce tutoriel, nous allons créer un programme Python qui va :

- lire un fichier .csv
- Créer une ressource pour chaque ligne
- ajuster les champs supplémentaires

Ce tutoriel suppose un environnement Mac, GNU/Linux ou BSD avec des outils standards installés (python3, mkdir, etc...). Sous Windows, nous vous recommandons d'installer [Ubuntu depuis le Windows Store](https://ubuntu.com/desktop/wsl) et d'utiliser cet environnement GNU/Linux.

## Préparation du fichier

Le fichier tableur doit être préparé à l'avance.

Si vous avez un fichier `.xlsx`, vous voudrez l'enregistrer comme un fichier CSV UTF-8.

Ouvrez-le dans votre éditeur de feuille de calcul préféré (par exemple Libreoffice Calc, Microsoft Excel) et cliquez sur Fichier > Enregistrer sous...., sélectionnez CSV, assurez-vous de sélectionner UTF-8 si disponible.

Sur LibreOffice, cochez "Modifier les paramètres du filtre" pour avoir une chance de sélectionner l'encodage UTF-8 si votre fichier était en ISO-8859-1 par exemple. Si vous n'enregistrez pas le fichier en tant qu'UTF-8, les caractères accentués et certains caractères spéciaux comme μ ou β ne seront pas traités correctement et produiront des erreurs.

:::note
Nous utilisons une extension de fichier CSV dans ce tutoriel pour standardiser l'entrée, qui pourrait provenir du fichier .ods, .xls ou .xlsx.
Cela simplifie également le traitement car le CSV est bien pris en charge dans Python.
:::

## Créer le programme

Un programme Python est simplement un fichier texte avec une extension .py (un script). Si c'est votre premier programme, vous pouvez utiliser un éditeur de texte tel que [Notepad++](https://notepad-plus-plus.org/) sous Windows ou [ZED](https://zed.dev/download) sur n'importe quelle plate-forme.

Nous utiliserons l'outil `uv` pour créer notre environnement de développement.

Téléchargez et installez `uv` en suivant les instructions de [Le site de UV](https://docs.astral.sh/uv/getting-started/installation/).

:::note
Si vous connaissez déjà différents outils Python, tels que `conda`, `pipenv`, `poetry`, `pip` ou `virtualenv`, n'hésitez pas à les utiliser au lieu de `uv`. Mais soyons honnêtes : vous ne regretterez pas d'avoir essayé `uv` ! ;)
:::

Créez votre environnement avec :

~~~bash
mkdir import-antibodies
cd import-antibodies
# this will create a few basic files
uv init
ls
~~~

Modifier le fichier `main.py` :

~~~python title="main.py"
#!/usr/bin/env python3
print('Import antibodies script')
~~~

Exécutez-le :

~~~bash
uv run main.py
~~~

Vous devriez voir "Importer le script anticorps" imprimé à l'écran. Maintenant que nous avons les bases couvertes, faisons quelque chose de significatif!

## Lecture du fichier CSV

Nous aurons besoin des modules `csv` et `json` standard dans notre programme:

~~~python title="main.py"
# we will use the generic csv module
import csv
# we also need the json module for the metadata (extra fields) part
import json
~~~

Supposons que le fichier que nous voulons importer est nommé `antibodies.csv` et est présent dans le même dossier que le script `import.py` que nous venons de créer. Nous allons coder en dur le chemin d'accès.

:::note
N'hésitez pas à ajouter des arguments de commande pour demander un chemin d'accès au fichier en entrée au lieu de coder en dur le chemin d'accès au fichier dans le programme.
:::

~~~python title="main.py"
CSV_PATH ="antibodies.csv"
~~~

Nous avons défini ici une constante avec le nom du fichier.

Ajoutons un peu de code pour lire le fichier :

~~~python title="main.py"
with open(CSV_PATH, encoding='utf-8', newline='') as csvfile:
    # we read the CSV using the standard "csv" library from python. No need for anything fancier.
    reader = csv.DictReader(csvfile, delimiter=',', quotechar='"')
    rows = list(reader)
    row_count = len(rows)
    column_count = len(rows[0]) if rows else 0

    print(f"Rows: {row_count}")
    print(f"Columns: {column_count}")
~~~

Essayez : `uv run main.py`. Il doit afficher le nombre de lignes et de colonnes dans votre fichier csv.

## Préparation eLabFTW

Nous allons créer un **Catégorie de ressources** "Antibody" et un **Modèle de ressource** "Primary Antibody". Depuis l'interface web, allez sur la page **Ressources Catégories** du menu **Ressources** et cliquez sur le bouton **Créer** pour créer une nouvelle catégorie :


<figure>
  <img src="/img/tutorial-create-category.webp" alt="créer une catégorie" />
  <figcaption>Créer une nouvelle catégorie pour les anticorps.</figcaption>
</figure>

Ensuite, allez sur la page **Modèles de ressources** et créez un nouveau modèle :

<figure>
  <img src="/img/tutorial-create-resource-template.webp" alt="tutorial-create-resource-template" />
  <figcaption>Créez un nouveau modèle de ressource.</figcaption>
</figure>

Définissez la catégorie sur "Antibody" :

<figure>
  <img src="/img/tutorial-set-category.webp" alt="tutorial-set-category" />
  <figcaption>Définissez la catégorie sur "Antibody"</figcaption>
</figure>

Prenez note du `#ID`, dans la capture d'écran ci-dessus, il est `23`.

## Ajouter l'ID du modèle de ressource

Dans le script, remplacez `23` par l’identifiant de votre modèle de ressource. Ce modèle sera utilisé pour toutes les lignes importées.

~~~python title="main.py"
RESOURCE_TEMPLATE_ID = 23
~~~

## Installer elabapi-python

Pour interagir avec notre instance eLabFTW, nous utiliserons la bibliothèque officielle python : `elabapi-python`.

Ajoutez-le aux dépendances avec :

~~~bash
uv add elabapi-python
~~~

Importez-le dans le script avec :

~~~python title="main.py"
import elabapi_python
~~~

## Configurer la bibliothèque

~~~python title="main.py"
import os

# START CONFIG
# Basic configuration: Api Key and Host URL: use environment variables
API_KEY = os.getenv('API_KEY')
if API_KEY is None:
    raise EnvironmentError("API_KEY is not set!")
# Get the server address from the environment or use the default development value
API_HOST = os.getenv('API_HOST')
if API_HOST is None:
    raise EnvironmentError("API_HOST is not set!")

# Initialize a configuration object from the library
configuration = elabapi_python.Configuration()
# Set the host
configuration.host = API_HOST
# Create an API client object with our configuration
api_client = elabapi_python.ApiClient(configuration)

# Set the Api Key in Authorization header
api_client.set_default_header(header_name='Authorization', header_value=API_KEY)
# END CONFIG
~~~

:::note
Un exemple plus complet est disponible dans le dossier des exemples : [client.py](https://github.com/elabftw/elabapi-python/blob/master/examples/client.py)
:::


## Traitement des données

Vous pouvez maintenant vous débrouiller seul en lisant le script complet (très similaire) ici :

https://github.com/elabftw/elabapi-python/blob/master/examples/09-import-csv.py

Bonne chance.
