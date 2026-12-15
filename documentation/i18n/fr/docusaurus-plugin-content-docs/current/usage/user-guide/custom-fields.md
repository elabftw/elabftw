---
sidebar_position: 4
title: Champs personnalisés
---

# Champs personnalisés (colonne metadata)

Cette page décrit l'utilisation des champs personnalisés attachés aux expériences ou aux ressources (et leurs modèles).

## Description

Les champs personnalisés permettent d'ajouter des entrées (texte, date, menus déroulants, etc.) à vos entrées. En interne, il correspond à la colonne `metadata` dans la base de données et est stocké dans JSON.

Avoir ces éléments clé / valeur vous permet ensuite de rechercher une valeur particulière. Par exemple, vous pouvez avoir un champ personnalisé : Température, qui permet seulement une valeur de type Nombre, et peut ensuite faire une recherche telle que : « rechercher toutes les expériences où la température est égale à 12 ».

## Premiers pas

Essayons cela sur une expérience. Créez une nouvelle expérience et faites défiler vers le bas (en mode édition) jusqu'à la partie "Champs personnalisés".

Cliquez sur "Ajouter un champ", une fenêtre modale apparaîtra.

<figure>
  <img src="/img/custom-field-builder.webp" alt="custom-field-builder" />
  <figcaption>Constructeur de champs personnalisé.</figcaption>
</figure>

Si vous souhaitez que vos nouvelles entrées apparaissent dans des groupes, vous pouvez cliquer sur "Gérer les groupes de champs" et sur le bouton "Ajouter un groupe" pour ajouter un nouveau groupe d'entrées. Ou sélectionnez un groupe existant dans le menu déroulant.

Vous pouvez ensuite sélectionner le type d'entrée souhaité pour votre champ personnalisé. Vous êtes libre d'en ajouter autant que vous le souhaitez, de différents types. Il est très utile de les définir dans les modèles. Ainsi, lors de la création d'une entrée, toutes les entrées requises sont déjà présentes.


### Exemple avec menu déroulant

Sélectionnez "Menu déroulant" pour notre exemple. Saisissez un nom pour cette entrée, éventuellement une description et au moins 2 entrées.

<figure>
  <img src="/img/extra-fields-dropdown.png" alt="custom-fields-dropdown" />
  <figcaption>Liste déroulante.</figcaption>
</figure>

Cliquez ensuite sur Enregistrer et la nouvelle entrée (champ personnalisé) apparaîtra directement sous les boutons "Enregistrer" et "Enregistrer et revenir":

<figure>
  <img src="/img/extra-fields-view.png" alt="custom-fields-view" />
  <figcaption>Vue personnalisée du champ.</figcaption>
</figure>

### Exemple avec nombre et unités

Dans notre deuxième exemple, nous allons ajouter une entrée de type `number` avec plusieurs choix pour les unités. Voici à quoi ça ressemble :


<figure>
  <img src="/img/extra-fields-number.png" alt="custom-fields-number" />
  <figcaption>Numéro de champ personnalisé.</figcaption>
</figure>

Cliquez ensuite sur Enregistrer et l'entrée générée acceptera uniquement les nombres. Un menu déroulant avec une liste des unités disponibles sera ajouté à l'entrée :

<figure>
  <img src="/img/extra-fields-number-view.png" alt="custom-fields-number-view" />
  <figcaption>Vue personnalisée du numéro de champ.</figcaption>
</figure>


## Utilisation avancée

Gardez à l'esprit que ce que le menu constructeur fera pour vous est simplement créer un code JSON et le stocker dans l'attribut `metadata` de l'entrée. Vous êtes libre de modifier ce code JSON depuis l'éditeur, dans l'onglet **JSON** de la section **Éditeurs**.

<figure>
  <img src="/img/json-editor-mode.png" alt="json-editor-mode" />
  <figcaption>Editeur JSON.</figcaption>
</figure>

## Positions
Afin d'assigner une position particulière aux entrées, vous pouvez les faire glisser.

Si vous utilisez l’API, utilisez la touche `position`, avec un nombre comme valeur. Les entrées seront ensuite ordonnées en fonction de cette valeur. La valeur la plus basse étant au sommet. Les groupes sont affichés dans la position où ils sont définis.

## Supprimer une entrée
Si vous souhaitez supprimer une entrée, cliquez sur l'icône de corbeille présente en mode édition sur le côté droit du bloc d'entrée.

## Exemple de code

Cela vous permettra de copier/coller facilement le bloc de code suivant dans l'éditeur (une fois que le mode de l'éditeur est défini sur "Code") :

~~~javascript
{
  "extra_fields": {
    "End date": {
      "type": "date",
      "value": "2021-06-09",
      "position": 1
    },
    "Magnification": {
      "type": "select",
      "value": "20X",
      "options": [
        "10X",
        "20X",
        "40X"
      ],
      "position": 2
    },
    "Pressure (Pa)": {
      "type": "number",
      "value": "12",
      "position": 3,
      "blank_value_on_duplicate": true
    },
    "Wavelength (nm)": {
      "type": "radio",
      "position": 4,
      "value": "405",
      "options": [
        "488",
        "405",
        "647"
      ]
    },
    "Sample labels": {
      "type": "text",
      "position": 5,
      "allow_multi_values": true,
      "value": [
        "control",
        "replicate 1"
      ]
    }
  }
}
~~~

Maintenant cliquez sur Enregistrer et faites défiler un peu. Au-dessus des étapes, vous devriez maintenant voir cinq nouvelles entrées sous l'en-tête "Champs personnalisés". Lorsqu'ils sont modifiés, la modification est immédiatement enregistrée.


<figure>
  <img src="/img/extra-fields.png" alt="custom-fields" />
  <figcaption>Champs personnalisés.</figcaption>
</figure>


Et si vous recherchez toutes les entrées ayant le statut "Besoin de réorganiser", vous pouvez le faire depuis la page de recherche !

## Description du schéma

Pour être traité par eLabFTW, le JSON contenu dans `metadata` doit être dans un format particulier. Il ressemble à ceci:

~~~bash
{
 "extra_fields": {
   "Some custom field name": {
     "type": "date",
     "value": "2023-06-23",
     ...
   }
 },
 "elabftw" {
   "display_main_text": false,
   "extra_fields_groups": [
     { "id": 1, "name": "Some group" },
     { "id": 2, "name": "Another group" },
   ]
 }
}
~~~

Dans l'objet clé `extra_fields`, vous trouverez tous les champs supplémentaires. Le nom est la clé objet, puis il contient des propriétés (décrites ci-dessous).

La touche `elabftw` est une touche spéciale pour contenir les groupes ou si nous voulons afficher le texte principal.

Le reste sera ignoré par eLabFTW, donc vous pouvez avoir d'autres choses là aussi.

## Objets des champs supplémentaires

Voici une liste et une description des propriétés que les objets `extra_fields` peuvent avoir :

### value (obligatoire)
Le champ qui contiendra la valeur sélectionnée. Vous pouvez définir une valeur par défaut ici ou la laisser vide. C'est le seul attribut requis pour un `extra_field`. Un champ à valeur unique stocke une chaîne ou un nombre.

Lorsque `allow_multi_values` est `true`, `value` est stocké sous forme de tableau de chaînes ou de nombres. Par exemple, un champ de texte multivaleur peut utiliser `"value": ["first", "second"]`. Utilisez un tableau vide (`"value": []`) lorsque le champ ne contient aucune valeur. Les tableaux sont rejetés pour les champs qui ne permettent pas `allow_multi_values`.

### type (facultatif)

#### checkbox
Une case à cocher. Une étape pourrait être une meilleure option.

#### date
Une entrée de date.

#### datetime-local
Une date et une heure.

#### email
Une saisie par email : seule une adresse email valide sera acceptée.

#### number
Une entrée texte qui accepte seulement un nombre comme valeur.

#### radio
Une entrée radio similaire à select mais toutes les options sont immédiatement visibles.

#### select
Un élément déroulant avec des options à choisir.

#### text
La valeur par défaut si omis. Utilisez-le pour un court texte.

#### time
Une entrée de temps.

#### url
Une entrée texte qui accepte uniquement une URL valide. En mode vue, le lien sera cliquable. Par défaut, le lien s'ouvrira dans un nouvel onglet. Ajoutez `"open_in_current_tab" : true` pour le rendre ouvert dans l'onglet actuel.

#### options (pour type = select)
Un tableau de chaînes (`[]`) avec différentes options pour l'élément déroulant.

### allow_multi_values
Un attribut `boolean`, qui vaut par défaut `false`, pour permettre à tout type de champ personnalisé de contenir plusieurs valeurs. La propriété `value` est stockée sous forme de tableau lorsqu'elle est activée. Les champs déroulants utilisent une entrée native multi-sélection ; les autres types de champs affichent des entrées répétables qui peuvent être ajoutées ou supprimées individuellement.

### value_labels
Un tableau optionnel de chaînes alignées par index avec le tableau `value` d'un champ multivaleur. Par exemple, `"value": ["A", "B"]` et `"value_labels": ["Sample A", "Sample B"]` donnent à chaque valeur son propre label. Les chaînes vides et les entrées manquantes laissent la valeur correspondante sans nom ; utilisez `null` ou omettez `value_labels` quand aucune étiquette n'est nécessaire.

Pour les entrées reproductibles, modifiez l'étiquette dans l'entrée `Name` au-dessus de chaque valeur. Retirer une ligne supprime son étiquette avec. Les champs en lecture seule affichent des étiquettes sans contrôles modifiables. Les étiquettes apparaissent également au-dessus de leurs valeurs dans la page de vue et l'exportation PDF.

### required
Un attribut `boolean` pour indiquer que le remplissage de ce champ est requis. Veuillez noter que cela n'empêchera pas un utilisateur de quitter la page même si la valeur est vide. Cela indiquera visuellement qu'une valeur est requise mais ne bloquera pas le workflow.

### description
Un attribut `string` qui sera affiché sous le nom du champ.

### units (pour type = number)
Un tableau (`[]`) avec différentes unités pour l'élément déroulant unités. Nécessite un attribut `unit` pour stocker l'unité sélectionnée.

### unit
Un attribut utilisé pour stocker l'unité sélectionnée sera mis à jour avec un changement du menu déroulant généré par `units`.

### position
Ajoutez un nombre comme valeur pour commander correctement les champs personnalisés comme vous le souhaitez.

### blank_value_on_duplicate {/* #blank_value_on_duplicate */}
Défini à `true` pour la valeur à effacer lorsque l'entité est dupliquée.

### group_id
Un nombre correspondant au `id` d'un groupe défini dans l'objet `elabftw.extra_fields_groups`. Les groupes sont définis comme un tableau d'objets avec des propriétés `id` et `name`.

## Objet elabftw

Un autre objet, avec la clé `elabftw` est utilisé pour définir certains paramètres.

### extra_fields_groups
Un tableau d'objets qui ont un `id` et `name` et correspondent à des groupes.
