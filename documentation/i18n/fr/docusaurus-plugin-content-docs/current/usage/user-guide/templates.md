---
sidebar_position: 4
title: Modèles
---
# Modèles

Un modèle est un point de départ réutilisable pour une expérience ou une ressource. Cela permet à votre équipe d’enregistrer les mêmes informations de manière cohérente au lieu de commencer par une page vide à chaque fois.

| Type de modèle | Utilisations typiques |
| --- | --- |
| Modèle d'expérience | Procédures répétées, telles que la PCR, la microscopie ou la préparation des échantillons. |
| Modèle de ressource | Matériel, équipement ou documentation partagée, tels que des anticorps, des plasmides, des instruments ou des protocoles. |

Un modèle définit le contenu et les valeurs par défaut des nouvelles entrées. Ressources liées aux groupes [Catégorie de ressources](./resources#resource-categories) : par exemple, la catégorie « anticorps » peut contenir des entrées créées à partir de modèles « anticorps primaires » et « anticorps secondaires ».

## Créer un modèle

1. Ouvrez **Modèles d'expériences** depuis le menu **Expériences**, ou **Modèles de ressources** depuis le menu **Ressources**.
2. Cliquez sur **Créer**, sélectionnez le type de modèle approprié, entrez un titre descriptif et créez le modèle.
3. Modifiez-le comme vous le feriez pour une entrée ordinaire : ajoutez du texte, des champs personnalisés, des étapes, des balises, des liens et des pièces jointes réutilisables.
4. Enregistrez vos modifications et configurez les autorisations décrites ci-dessous.

<figure>
  <img src="/img/templates-menu.png" alt="menu modèles" />
  <figcaption>Page de modèles.</figcaption>
</figure>

Vous pouvez également sélectionner **Créer un modèle à partir d'une entrée** dans le menu de la barre d'outils d'une expérience ou d'une ressource. Avant de partager le modèle résultant, supprimez les résultats, les dates et les identifiants qui appartiennent uniquement à l'entrée originale.

## Concevoir un modèle utile

Commencez par les informations que votre équipe doit enregistrer et gardez le modèle simple à remplir :

* **Texte principal :** fournir des instructions et des titres, tels que Objectif, Matériaux, Méthode, Résultats et déviations du protocole. Laissez un espace pour les observations spécifiques à chaque expérience.
* **Champs personnalisés :** utilise des entrées structurées pour les informations que vous souhaitez rechercher ou comparer, telles que le fournisseur, le numéro de lot, l'identifiant de l'échantillon ou la température. Les menus déroulants encouragent une formulation cohérente; les champs numériques peuvent inclure des unités. Groupez les champs connexes et ajoutez des descriptions expliquant ce que vous devez entrer. Voir [Champs personnalisés](./custom-fields).
* **Étapes** ajouter une liste de contrôle pour les tâches récurrentes, telles que la préparation des contrôles ou la vérification des paramètres des instruments.
* **Liens et pièces jointes :** inclut des protocoles partagés, des documents de référence ou des ressources qui s'appliquent à chaque entrée créée à partir du modèle. Ajoutez l'échantillon particulier, le stock de réactifs ou les fichiers de données à l'entrée résultante quand ils sont connus.

Par exemple, un modèle de ressource sur les anticorps pourrait contenir des champs pour le fournisseur, le numéro de catalogue et le numéro de lot. Créez des ressources distinctes pour les matériaux ou les stocks que vous devez distinguer, puis reliez les ressources réelles utilisées dans une expérience. Cela facilite l'identification des expériences qui ont utilisé un lot particulier.

Gardez les noms de champs personnalisés cohérents entre les modèles de votre équipe. Les recherches enregistrées et les importations CSV utilisent ces noms. Ainsi, renommer un champ peut les empêcher de correspondre aux entrées plus récentes. Adaptez les descriptions des champs pour expliquer les conventions de votre équipe.

Pour les champs qui doivent être remplis à nouveau, comme un exemple d'identifiant ou une date de mesure, définissez [`blank_value_on_duplicate`](./custom-fields#blank_value_on_duplicate) à `true` dans l'éditeur JSON. Leurs valeurs seront effacées lors de la création d'une entrée à partir du modèle ou lors de la duplication d'une entrée. Effacer une valeur la laisse vide ; elle ne restaure pas un modèle par défaut.

## Créer une entrée depuis un modèle

Sur la page **Expériences** ou **Ressources**, cliquez sur **Créer**, sélectionnez le type d'entrée et développez **Commencez à partir d'un modèle**. Trouvez le modèle et cliquez sur son bouton **Créer à partir d'un modèle**. Sinon, ouvrez un modèle et cliquez sur **Créer une entrée à partir d'un modèle** dans sa barre d'outils (l'icône du document avec un signe plus).

La nouvelle entrée copie le texte du modèle, les champs personnalisés et leurs valeurs par défaut, les étapes, les balises, les liens, les pièces jointes, la catégorie et le statut. Mettre à jour son titre, remplir les champs et enregistrer les informations spécifiques à cette entrée. Cochez les liens copiés et remplacez les identifiants ou URL réservés fournis par l'auteur du modèle.

:::note
La modification d'un modèle affecte les entrées créées par la suite. Il ne met pas à jour les entrées déjà créées.
:::

Vous pouvez également réutiliser des parties d'un modèle lors de la modification d'une entrée existante : **Charger les champs** dans la section Champs personnalisés charge des champs à partir d'un modèle et **Insérer → Insérer un modèle** dans l'éditeur de texte enrichi insère le texte principal du modèle expérimental.

## Partage et permissions

Les modèles ont deux ensembles distincts d'autorisations :

* **Autorisations pour le modèle** contrôle qui peut lire et utiliser le modèle et qui peut le modifier.
* **Autorisations pour l'entrée dérivée** définit les permissions initiales en lecture et écriture des Expériences ou Ressources créées à partir de lui.

Par exemple, vous pouvez rendre un modèle lisible par votre équipe et modifiable uniquement par ses responsables, tout en permettant aux membres de l'équipe de modifier les ressources créées à partir. Configurez les deux ensembles avant de partager le modèle. Les options **Verrouiller les autorisations de lecture** et **Verrouiller les autorisations d'écriture** permettent uniquement aux administrateurs de modifier les autorisations correspondantes sur les entrées dérivées.

Utilisez **Périmètre** pour trouver vos propres modèles (**Soi-même**), ceux appartenant à votre équipe (**Équipe**) ou tous les modèles que vous avez la permission de lire (**Tout**). Le sélecteur Scope est également disponible lors du choix d'un modèle dans la boîte de dialogue de création.

## Épingler des modèles

Utilisez l'icône de la punaise pour épingler les modèles fréquemment utilisés afin qu'ils apparaissent en haut de votre liste de modèles. Le pinning est personnel : chaque utilisateur choisit ses propres modèles. Cliquez à nouveau sur l'icône pour dénouer un modèle.

<figure>
  <img src="/img/user-toggle-pin-templates.png" alt="user-toggle-pin-templates" />
  <figcaption>Une épingle à bascule.</figcaption>
</figure>

## Réutiliser les modèles de la communauté

Vous pouvez télécharger des modèles partagés depuis [eln.community](https://eln.community/) ou [SFB 1638 eLabFTW Référentiel](https://github.com/sfb1638/elabftw-templates). Importez leurs fichiers `.eln` via **Importation** dans le menu utilisateur ; voir [Importation d'une archive .eln](../import-export#importing-a-eln-archive).

Après l'importation, consultez les catégories, les ensembles d'autorisations et les descriptions des champs. Adaptez les URL intégrées et les identifiants d'entrée réservés à votre instance, puis créez une entrée test pour vérifier le résultat avant de partager le modèle avec votre équipe.

Pour des exemples détaillés de matériaux liés, des stocks, des instruments et de la documentation d'expérience, voir [eLabFTW Paquet de modèles pour les sciences de la vie](https://zenodo.org/records/20605341) par Neele Drobnitzky (SFB 1638 / CRC 1638, Université de Heidelberg). Le guide [CC par 4.0](https://creativecommons.org/licenses/by/4.0/) a informé les suggestions pratiques de conception sur cette page; ses conventions spécifiques aux paquets sont facultatives.
