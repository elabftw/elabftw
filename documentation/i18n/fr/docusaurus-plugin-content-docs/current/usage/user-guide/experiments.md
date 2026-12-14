---
sidebar_position: 2
title: Expériences
---

# Expériences

## Liste des expériences

Les entrées expérimentales sont au cœur du cahier de laboratoire eLabFTW. Sélectionnez "Expériences" dans la barre de menu en haut de la page pour accéder à l'index des expériences.

<figure>
  <img src="/img/user-experiments-menu.webp" alt="Menu Expériences" />
  <figcaption>Menu des expériences eLabFTW.</figcaption>
</figure>

Ce menu permet de filtrer les expériences par périmètre ou par catégorie. Vous pouvez aussi accéder aux modèles, aux catégories et aux statuts des expériences.

<figure>
  <img src="/img/user-experiments-menu-opened.webp" width='350px' alt="Menu Expériences ouvert" />
  <figcaption>Menu Expériences ouvert.</figcaption>
</figure>

<figure>
  <img src="/img/user-show-mode.webp" alt="Liste des expériences eLabFTW" />
  <figcaption>Liste des expériences eLabFTW.</figcaption>
</figure>

Vous pouvez modifier la mise en page en cliquant sur le bouton **Mise en page** en haut à droite de la liste des expériences :

<figure>
  <img src="/img/user-switch-layout.webp" alt="disposition du commutateur" />
  <figcaption>Changer le bouton de disposition.</figcaption>
</figure>

Pour que les entrées apparaissent comme ceci :

<figure>
  <img src="/img/user-alt-layout.png" alt="Disposition commutée" />
  <figcaption>Autre disposition.</figcaption>
</figure>


## Créer votre première expérience

Vous pouvez créer une Expérience en cliquant sur le bouton `Create` en haut à droite de l'écran :

<figure>
  <img src="/img/user-create-experiment.webp" alt="Créer un bouton Expérimenter" />
  <figcaption>Créer une expérience.</figcaption>
</figure>

Une fenêtre modale apparaît, vous permettant d'entrer un titre et éventuellement sélectionner un modèle existant.

<figure>
  <img src="/img/user-create-modal.webp" alt="créer une entrée modale" />
  <figcaption>Créer une entrée.</figcaption>
</figure>

:::note
Cette fenêtre modale sélectionnera le type d'entrée (Expérience/Ressource et leurs modèles) en fonction de la page sur laquelle il a été cliqué. Vous pouvez toujours le changer manuellement.
:::

C'est le mode de vue d'une expérience avec des informations remplies.

<figure>
  <img src="/img/experiment-view.webp" alt="Voir expérience" />
  <figcaption>Mode de visualisation d'une expérience.</figcaption>
</figure>

## Modifier votre première expérience

Vous recevrez alors une nouvelle entrée Experiment. Les entrées expérimentales ont deux modes différents : 'edit' et 'view'. Par défaut, lorsqu'une expérience est créée, elle apparaîtra en mode 'edit' (vous pouvez voir 'mode=edit' dans l'URL).

Une entrée d'expérience peut inclure de nombreux types d'informations différentes, telles que:

* Un titre
* Numéros ID et personnalisés
* Une catégorie
* Un statut
* Tags
* Autorisations
* Le texte principal, qui peut inclure des images, des tableaux et des liens
* Champs personnalisés
* Étapes
* Liens vers d'autres expériences ou ressources
* Pièces jointes (fichiers téléchargés)

La seule information requise est le titre.

Tous les champs sont automatiquement enregistrés lors de la modification. Seul le texte principal doit être enregistré manuellement en cliquant sur le bouton `Save` sous l'éditeur de texte principal. Un enregistrement automatique est déclenché 7 secondes après que vous ayez arrêté de taper.

<figure>
  <img src="/img/experiment-edit.webp" alt="Modifier l'expérience" />
  <figcaption>Modifier le mode d'une expérience.</figcaption>
</figure>

## Barre d'outils

Pour les entrées Expérimentation et Ressources, la partie supérieure de la page affiche une barre d'outils avec plusieurs actions disponibles.

<figure>
  <img src="/img/experiment-view-toolbar.webp" alt="barre d'outils utilisateur" />
  <figcaption>Barre d'outils principale.</figcaption>
</figure>

1. **Revenir en arrière** : Retournez à la page d'index.

2. **Mode** : Basculez entre le mode "modifier" et le mode "vue".

3. **Dupliquer l'entrée** : Créer une nouvelle entrée avec le même titre, les mêmes tags, le même texte et les mêmes liens, mais avec la date du jour et le statut définis comme "Exécutant". Un message contextuel vous demandera si vous souhaitez copier les fichiers joints dans l'entrée dupliquée. Un caractère « I » est ajouté au titre pour indiquer qu'il s'agit d'un duplicata.
<figure>
  <img src="/img/experiment-duplicate-modal.webp" width='500px' alt="dupliquer modal" />
  <figcaption>Fenêtre de duplication</figcaption>
</figure>

4. **Signature** : Ajoutez une signature pour prouver que cette entrée a été approuvée par une personne identifiée. Voir [Documentation des signatures](../traceability-and-auditability.md#electronic-signatures).

5. **Horodatage RFC 3161**: Voir [Section d'horodatage RFC 3161](../traceability-and-auditability.md#trusted-timestamps)

6. **Horodatage Blockchain**: Voir [Section sur l’horodatage par blockchain](../traceability-and-auditability.md#blockchain-timestamps)

7. **Exportation** : Exportez votre entrée dans différents formats de fichiers ou vers des dépôts externes.
<figure>
  <img src="/img/export-button.webp" alt="options de menu déroulant export" />
  <figcaption>Options pour l'exportation d'une entrée.</figcaption>
</figure>

Le format ELN est un nouveau format de fichier basé sur les spécifications RO-Crate. Il contient un fichier spécial (en JSON-LD) décrivant le contenu du jeu de données (une ou plusieurs expériences). Il est conçu et promu par le Consortium ELN, une association de plusieurs fournisseurs ELN qui ont convenu d'un format d'échange pour l'exportation / l'importation de jeux de données. En savoir plus ici : [TheELNConsortium sur GitHub](https://github.com/TheELNConsortium/).

8. **Épingler l’entrée** : Cliquer sur cette icône fera apparaître cette entrée en haut de la liste sur la page principale. Utilisez cette option pour accéder facilement aux entrées fréquemment utilisées.
<figure>
  <img src="/img/experiment-pinned.webp" alt="Exemple d'une expérience" />
  <figcaption>Exemple d'une expérience épinglée dans la page d'index.</figcaption>
</figure>

9. **Verrouillage/déverrouillage** : Utilisez cette option pour verrouiller l'entrée et empêcher toute modification ultérieure. Seul l'utilisateur qui a verrouillé une expérience ou un administrateur de l'équipe de l'expérience peut la déverrouiller.
<figure>
  <img src="/img/experiment-locked.webp" alt="Exemple d'une expérience verrouillée" />
  <figcaption>Exemple d'une expérience verrouillée.</figcaption>
</figure>

10. **Demande d'action** : Demander à un autre utilisateur d'effectuer une action sur une entrée donnée.
<figure>
  <img src="/img/experiment-request-action.webp" width="370" alt="Demander une action" />
  <figcaption>Demander une action modale.</figcaption>
</figure>
- Archive
- Verrouiller
- Révision
- Signe
- Horodatage
- Désarchiver

11. Menu Ellipsis
<figure>
  <img src="/img/experiment-ellipsis.webp" alt="options du menu ellipse" />
  <figcaption>Menu Ellipsis sur le côté.</figcaption>
</figure>
- Transfert de propriété : pour les entrées que vous avez créées, vous pouvez transférer la propriété à un autre utilisateur.
- Voir les révisions : afficher les révisions du texte principal
- Voir changelog : Voir le changelog pour l'entrée
- Masquer le texte principal : vous pouvez masquer la section principale du texte de l'entrée
- Archive/Unarchive : Archivage supprime l'entrée de la liste par défaut et l'ajoute à la liste des entrées archivées
- Supprimer entrée: Effectuer une suppression douce de l'entrée

## Date (commencée)
La date est définie sur la date du jour par défaut. Vous pouvez le modifier comme vous le souhaitez. L'horodatage de création effectif est stocké dans la base de données principale dans un autre attribut (en lecture seule).

## ID personnalisé
Cet attribut (`null` par défaut) peut être défini comme un nombre après la sélection d'une catégorie. Les numéros d'identification personnalisés seront alors automatiquement attribués de manière incrémentielle lorsque de nouvelles expériences avec cette catégorie sont créées. On peut également cliquer sur le bouton `Get next` pour récupérer le prochain ID personnalisé disponible pour les entrées de cette catégorie. L'ID personnalisé est affiché avant le titre.

## Titre
C'est le titre de l'expérience. Une expérience dupliquée aura un caractère «I» ajouté au titre lors de la création.

## Catégorie
Vous pouvez attribuer une catégorie à chaque expérience. Seul un administrateur peut définir les catégories disponibles pour votre équipe. Les catégories peuvent correspondre aux projets, types d'expériences et autres stratégies pour regrouper les entrées d'expériences.

Vous pouvez facilement parcourir des groupes d'Expériences par catégorie depuis la page principale des Expériences ou depuis n'importe quelle page du menu Expériences de la barre de navigation. Il en est de même pour les ressources.
<figure>
  <img src="/img/experiment-categories-menu.webp" alt="Expériences catégorie menu" width="250"/>
  <figcaption>Parcourir les expériences par catégorie.</figcaption>
</figure>

## Statut
Cette fonctionnalité vous permet de définir le statut d'une expérience. Les options par défaut sont :

- En cours
- Il faut refaire
- Succès
- Échec

Ces options de statut peuvent être modifiées par un administrateur via le panneau d'administration.

## Tags
Les tags permettent aux utilisateurs de regrouper et trier facilement les entrées Experiment. Vous pouvez les considérer comme des dossiers, mais ils sont plus puissants car chaque expérience peut avoir de nombreux tags différents. Le système Tag permet ainsi une recherche croisée efficace.

Vous pouvez répertorier toutes les expériences avec une balise donnée en cliquant sur la balise ou en la recherchant dans la barre de recherche de balises. Pour ajouter une balise à une entrée Experiment, tapez le nom de la balise dans le champ de saisie Tag et appuyez sur `Enter` ou cliquez n'importe où en dehors du champ de saisie. Vous pouvez ajouter un nombre illimité de tags. Cliquez sur une balise existante pour lancer une invite qui vous permettra de la supprimer (en mode édition). Les tags sont communs à chaque équipe. La complétion automatique favorise la réutilisation des tags existants.
<figure>
  <img src="/img/experiment-tags.webp" alt="tags" />
  <figcaption>Ajout de tags à une expérience.</figcaption>
</figure>

## Autorisations
Le bouton **Autorisations** (icône de partage) de la barre d'outils ouvre une fenêtre pour contrôler qui peut afficher et modifier une entrée donnée. Chaque autorisation a un paramètre **Accès général** dans son coin supérieur droit et une entrée de recherche pour ajouter des équipes entières, des groupes d'utilisateurs ou des utilisateurs individuels. Les modifications sont enregistrées dès qu'elles sont effectuées.

:::warning
Les permissions sont **additifs** sur l'accès général. Assurez-vous de définir un accès général restrictif si vous ne souhaitez pas partager une entrée, puis **ajouter** équipes, groupes d'équipe ou utilisateurs en conséquence.
:::

## Texte principal
Cet espace décrit librement votre environnement expérimental, votre procédure, vos résultats et toute autre information que vous souhaitez inclure sur votre recherche. Dans cet éditeur de texte enrichi, vous pouvez ajouter du texte avec diverses options de mise en forme, créer des tableaux et ajouter des images, des liens, etc.

<figure>
  <img src="/img/user-tinymce.webp" alt="Tinymce" />
  <figcaption>Éditeur de texte principal.</figcaption>
</figure>

Après avoir cliqué sur l'icône "oeil" pour la prévisualisation:

<figure>
  <img src="/img/user-tinymce-preview.webp" alt="aperçu de minuscules" />
  <figcaption>Éditeur de texte principal.</figcaption>
</figure>

### Vérification orthographique et autocorrection

eLabFTW utilise le correcteur orthographique de votre navigateur Web dans l'éditeur de texte enrichi. Les mots soulignés que vous voyez sont des erreurs orthographiques possibles détectées par le navigateur.

Pour utiliser les suggestions orthographiques, activez la vérification orthographique dans les paramètres de votre navigateur et sélectionnez ou installez un dictionnaire pour la langue dans laquelle vous écrivez. Faites un clic droit sur un mot souligné et choisissez une correction suggérée. Vous pouvez également ajouter des termes scientifiques à votre dictionnaire afin qu'ils ne soient plus marqués. Voir les instructions pour [Firefox](https://support.mozilla.org/en-US/kb/how-do-i-use-firefox-spell-checker) ou [Chrome](https://support.google.com/chrome/answer/12027911).

La vérification orthographique offre des suggestions; elle ne remplace pas automatiquement les mots. eLabFTW ne comprend pas sa propre fonctionnalité de correction automatique ou un paramètre pour en activer une. Si votre navigateur, votre système d'exploitation ou votre clavier prend en charge la correction automatique de l'orthographe, configurez-le. Sa disponibilité et son comportement dépendent de votre navigateur, appareil et langue.

### Insérer une image

Pour insérer une image dans le texte principal, faites simplement glisser et déposez-la dans l'éditeur de texte. Il y a aussi une icône dans la barre d'outils pour ouvrir le navigateur de fichiers et sélectionner votre fichier.
<figure>
  <img src="/img/experiment-tinymce-add-image.webp" width="300" alt="Ajouter une image" />
  <figcaption>Icône image dans la barre d'outils de l'éditeur de texte.</figcaption>
</figure>

Vous pouvez également insérer une image téléchargée en cliquant sur le menu des points de suspension sur l'icône du fichier dans la section "Fichiers joints" (trois points verticaux en haut à droite) et en sélectionnant `Insert in the text at cursor position`.
<figure>
  <img src="/img/experiment-insert-image.webp" width="400" alt="uploads section insérer image" />
  <figcaption>Insérez Image au curseur dans l'éditeur de texte.</figcaption>
</figure>

### Insérer des modèles

Dans le menu Insérer de l'éditeur de texte, vous pouvez sélectionner « Insérer un modèle » pour importer le contenu de l'éditeur de texte à partir d'un modèle Experiment existant. Cela vous permet de combiner le contenu de plusieurs modèles.

### Utilisation de Markdown

<figure>
  <img src="/img/markdown-switch-editor.webp" alt="Comment changer d'éditeur" />
  <figcaption>Passez à l'éditeur de réduction.</figcaption>
</figure>

<figure>
  <img src="/img/markdown-editor.webp" alt="Aperçu de Markdown Editor" />
  <figcaption>Mode de prévisualisation de l'éditeur Markdown.</figcaption>
</figure>

Vous pouvez également utiliser Markdown pour créer le texte principal. Vous pouvez passer à Markdown en cliquant sur le bouton "Switch editor" en bas à droite de la zone de texte principale. Si vous souhaitez que Markdown soit l'option par défaut, allez dans Paramètres et sélectionnez "Désactiver l'éditeur de texte enrichi et écrire Markdown directement".

### Tableaux
Pour trier un tableau en mode consultation, placez les noms des colonnes sur la première ligne et définissez cette ligne comme en-tête (`<th>`). Sélectionnez-la en maintenant le bouton gauche de la souris enfoncé de la première cellule à la dernière. Dans l’éditeur, ouvrez « Tableau » → « Cellule » → « Propriétés de la cellule ». Remplacez le type « Cellule » (`<td>`) par « Cellule d’en-tête » (`<th>`). Activez ensuite le tri dans la barre d’outils avec l’icône illustrée ci-dessous. Elle indique aussi si le tri est actif pour le tableau sélectionné. Enregistrez vos modifications puis passez en mode consultation pour trier les données. eLabFTW ne conserve pas l’ordre obtenu. Le tri ne prend pas en charge les cellules fusionnées dans l’en-tête (colspan) ou sur plusieurs lignes (rowspan).

<figure>
  <img src="/img/sortable-table-icon.png" alt="icône de table triable" />
  <figcaption>Icône pour trier les tables.</figcaption>
</figure>

### Utilisation de LaTeX

Il est possible d'exprimer la notation mathématique/chimique en eLabFTW et les formules sont rendues en mode "view" et exportes en PDF.

Pour ce faire, eLabFTW utilise Mathjax avec l'extension ams.

Essayez l'expression Mathjax ci-dessous (assurez-vous qu'elle n'est pas collée entre les balises `<pre>`!):

~~~latex
$$\sum_{i=0}^n i^2 = \frac{(n^2+n)(2n+1)}{6}$$
~~~

<figure>
  <img src="/img/tinymce-editor-paragraph.png" alt="paragraphe tinymce" />
  <figcaption>Changer la balise `<pre>` en paragraphe.</figcaption>
</figure>

Utilisez un `$` pour le mode en ligne et un `$$` pour le mode bloc.

### Divers

Vous pouvez utiliser des raccourcis et des extraits de code dans l'éditeur de texte pour ajouter des caractères spéciaux, des lignes horizontales, etc.

Pour une liste des raccourcis texte voir ce lien: https://www.tiny.cloud/docs/tinymce/latest/keyboard-shortcuts/

Exemples :

- `ctrl`+`shift`+`d` : ajouter la date/heure au curseur
- `ctrl`+`=` : indice
- `ctrl`+`shift`+`=` : exposant

### Étapes

Vous pouvez utiliser des étapes pour répertorier les actions qui doivent être prises en relation avec une expérience ou une ressource donnée. Une fois une tâche terminée, vous pouvez cocher la case correspondante pour indiquer que cette étape est terminée. La « Prochaine étape » pour chaque Expérience ou Ressource sera affichée sur la page principale Expériences ou Ressources (liste des index) sous le titre de cette entrée. Cela vous permet de visualiser facilement la prochaine étape pour chaque entrée. Vous pouvez également afficher les prochaines étapes pour vos expériences et ressources en cliquant sur l'icône "Liste des tâches" en haut à gauche de la page principale.

<figure>
  <img src="/img/steps-on-experiment.webp" width="700" alt="Étapes sur Experiment" />
  <figcaption>Étapes sur une expérience.</figcaption>
</figure>

Vous pouvez également ajouter des étapes lors de la création d'un modèle et choisir de les verrouiller.

<figure>
  <img src="/img/steps-on-template-locked.webp" width="700" alt="étapes sur le modèle" />
  <figcaption>Étapes sur un modèle avec verrouillage.</figcaption>
</figure>

Lorsqu'une nouvelle expérience ou ressource est créée à partir de ce modèle, les étapes verrouillées apparaissent en lecture seule et ne peuvent pas être modifiées ou supprimées.
<figure>
  <img src="/img/steps-locked-down.webp" width="700" alt="étapes verrouillées dans une expérience" />
  <figcaption>Étapes verrouillées lorsqu'une expérience est créée à partir d'un modèle.</figcaption>
</figure>

## Éditeur de tableurs

Avec la version 5.3 vient un nouvel éditeur de tableur, présent dans la page d'édition d'une entrée, dans l'onglet **Tableur** de la section **Éditeurs**. Il permet aux utilisateurs d'afficher et de manipuler des données tabulaires directement dans eLabFTW, avec prise en charge des opérations courantes de tableur et des calculs de formule (par ex. Import-export CSV / XLSX, calcul des cellules, SOMME, ROW, etc.).

Les onglets **Image** et **JSON** de la même section contiennent l'outil de dessin et l'éditeur JSON. L'onglet sélectionné est mémorisé. Dans l'onglet **Image**, utilisez **Charger la pièce jointe** pour dessiner sur une image déjà attachée à l'entrée ou **Importer une image** pour joindre une nouvelle image et la charger dans l'éditeur.

<figure>
  <img src="/img/spreadsheet-editor.webp" alt="éditeur feuille" />
  <figcaption>Modifier des données tabulaires dans eLabFTW.</figcaption>
</figure>

### Prise en charge des formules

L'éditeur de tableur prend en charge les formules et les opérateurs de tableur courants, permettant aux utilisateurs d'effectuer des calculs directement dans les cellules. Les formules sont analysées lorsque les expressions commencent par le caractère `=`.

Lorsque les cellules référencées par un changement de formule, toutes les formules dépendantes sont recalculées automatiquement (mises à jour réactives). Le comportement Copier, coller et glisser-remplir ajuste également les références de formule de manière appropriée (relative vs. absolu).

#### Opérations arithmétiques

Vous pouvez utiliser la fonction `SUM` pour l'addition et des opérateurs simples en ligne pour la soustraction, la multiplication et la division directement dans les cellules.

Par exemple :

~~~
    =SUM(A1:A5)
    =D1 - D2
    =A5 * E7
    =SUM(B1, C1 * D1)
~~~

Ces formules suivent le comportement standard des feuilles de calcul, prenant en charge les opérations mixtes et les références de cellules.

##### Fonctions spéciales / intégrées

En plus des fonctions standard telles que `SUM` ou `AVERAGE`, plusieurs formules d'aide sont disponibles :

~~~
    =CELL()         Returns the cell reference (for example `A1`).
    =COLUMN()       Returns the current column number.
    =ROW()          Returns the current row number.
    =VALUE(c, r)    Returns the value of the cell at the given column and row.
    col: Number, row: Number, processedValue: Boolean.
~~~

Cette fonctionnalité est actuellement dans **BETA** et doit être utilisée avec prudence lors de la manipulation de données importantes.

Voir plus sur le [jspreadsheet-ce documentation](https://jspreadsheet.com/docs/v8/formulas).

## Ressources/expériences liées {/* #linked-resourcesexperiments */}

Vous pouvez lier une entrée Ressource ou Expérimentation à une autre entrée Expérimentation ou Ressources.
Le nombre de liens est illimité.

Dans le texte principal, tapez `#` et commencez à taper le titre de l'entrée que vous souhaitez lier. Après trois caractères, une liste d'autocomplétion apparaîtra. Sélectionnez l'entrée souhaitée et appuyez sur Entrée. Cette entrée sera automatiquement ajoutée à la section Expériences/Ressources liées et insérée dans l'éditeur de texte sous forme de lien hypertexte vers l'entrée liée.

Dans la section Expériences/ressources liées, tapez le titre de l'entrée que vous souhaitez lier dans la section appropriée. Comme dans l'éditeur de texte, une liste d'autocomplétion apparaîtra. Sélectionnez l'entrée souhaitée et appuyez sur Entrée. Cette entrée sera automatiquement ajoutée à la section Expériences/Ressources liées.
<figure>
  <img src="/img/experiment-link.gif" alt="lien pour expérimenter dans l'éditeur de texte" />
  <figcaption>Ajout d'un lien vers une expérience depuis l'éditeur de texte.</figcaption>
</figure>

La section Expériences/Ressources liée peut être utilisée pour afficher les ressources ou les expériences liées à une entrée donnée. Par exemple, vous pouvez afficher toutes les expériences qui utilisent une ressource particulière en consultant la section Expériences liées dans l'entrée de cette ressource.

Vous pouvez également utiliser cette fonctionnalité pour organiser les entrées par projet, un peu comme un dossier. Par exemple, vous pouvez créer une entrée de ressource pour un projet donné et lier toutes les expériences et ressources associées à ce projet.

En mode Édition, outre **prévisualisation du contenu lié (1)** et **supprimer un lien (4)**, vous pouvez utiliser deux actions pour importer du contenu à partir d'une entrée liée :

<figure>
  <img src="/img/user-linked-entries-actions.webp" alt="actions de lien" />
  <figcaption>Importer relie différentes actions.</figcaption>
</figure>

**Importer des liens (2)** : Copier des liens depuis une entrée liée dans l'entrée courante.

Par exemple, disons qu'il y a une expérience "Voyage dans le temps" qui nécessite certains réactifs (pelure de banane et bière) et des dispositifs (condensateur de flux et Mr. Fusion) qui sont expliquées plus en détail dans les entrées correspondantes. Les ressources sont liées à l’expérience. Malheureusement, l'expérience ne fonctionne pas la première fois, il est donc nécessaire pour une deuxième itération "Voyage dans le temps II". Voyage dans le temps II obtient un lien vers Voyage dans le temps et maintenant tous les réactifs et les appareils nécessaires peuvent être importés facilement en cliquant sur le bouton "Importer des liens".

**Accessoires pour hommes (3)** : Le corps du texte d'une entrée liée est copié dans l'entrée courante à la position du curseur.

## Joindre un fichier

<figure>
  <img src="/img/user-file-uploader.webp" alt="uploader de fichiers utilisateur" />
  <figcaption>Téléchargeur.</figcaption>
</figure>

Cliquez sur cette région pour ouvrir le navigateur de fichiers ou faites glisser un fichier vers cette région pour l'ajouter à l'entrée. La taille limite du fichier dépend de la configuration du serveur, mais il n'y a pas de limite sur le type de fichier. Si vous téléchargez une image, une vignette sera créée. Il n'y a pas de limite au nombre de fichiers que vous pouvez joindre à une expérience.

Différents types de fichiers sont reconnus par eLabFTW :

* fichiers de molécules tels que `cif`, `pdb`, `sdf` et `mol` : L'icône résultante affichera la molécule en 2D ou 3D
* Fichiers ADN tels que `FASTA`, `gb`, `ape`, `dna` et `gff` : Ils seront affichés via un visualiseur complet
* fichiers image tels que `png`, `jpg`, `gif` et `tiff` : ceux-ci s'afficheront sous forme d'icône miniature
* Fichiers `pdf` : Ils sont affichés sous forme d'icônes miniatures et peuvent éventuellement être inclus dans les exportations PDF.

## Sauvegarder vos modifications

Pour enregistrer les modifications apportées à l'éditeur de texte, cliquez sur l'icône de la disquette en haut à gauche de l'éditeur ou sur le bouton Enregistrer sous. Les modifications apportées à l'éditeur de texte sont enregistrées automatiquement 7 secondes après que l'utilisateur ait cessé de taper.

Les modifications apportées à tout autre champ sont enregistrées automatiquement ou enregistrées lorsque vous cliquez en dehors du champ. Une action de sauvegarde réussie est indiquée par la bannière "Enregistré" qui s'affiche en haut à gauche de l'écran.

## elabid
Dans la partie inférieure droite de l'Expérience, vous pouvez voir quelque chose comme: «Unique elabid: 20150526-e7264ecf59b4f72147a52707629150bca0f91». Ce nombre est unique à chaque Expérience et immuable (ne changera jamais). Vous pouvez l'utiliser pour référencer une expérience avec une base de données externe.
<figure>
  <img src="/img/experiment-elabid.webp" width="500" alt="elabid" />
  <figcaption>Numéro d'identification eLab.</figcaption>
</figure>

## Commentaires
Les gens peuvent laisser des commentaires sur les expériences ou les ressources. Tout le monde ne peut pas modifier votre expérience, mais ils peuvent laisser un commentaire s'ils ont un accès en lecture. Le propriétaire de la participation ainsi que toute autre partie utilisateur de la discussion recevront une notification si quelqu'un laisse un commentaire.


## Archivage {/* #archival */}

### Archivage d'une expérience

Des expériences peuvent être archivées pour garder votre espace de travail organisé. Pour archiver une expérience, ouvrez l'entrée, cliquez sur le bouton `More options` dans le coin supérieur droit de la barre d'outils, puis cliquez sur `Archive` :
<figure>
  <img src="/img/experiments-archive.webp" alt="archive d'expériences" />
  <figcaption>Archiver une expérience.</figcaption>
</figure>

Une fois archivée, une expérience n'apparaîtra plus dans les résultats de recherche par défaut ou ne sera plus incluse dans les données exportées.

### Voir les expériences archivées

Pour afficher les expériences archivées :

1. Naviguez jusqu'à la liste des expériences.

2. Cliquez sur le bouton Afficher plus de filtres :

<figure>
  <img src="/img/experiments-show-more-filters.png" alt="Les expériences montrent plus de filtres" />
  <figcaption>Afficher plus de filtres.</figcaption>
</figure>

3. Utilisez le filtre Sélectionner un état et choisissez Archivé.

Les expériences archivées apparaîtront maintenant dans la liste, indiquée par une petite icône d'archive.

### Travailler avec des expériences archivées

Bien que les expériences archivées restent visibles, elles sont en lecture seule. Pour le modifier à nouveau, vous devez d'abord annuler l'archivage de l'expérience.

Vous pouvez sélectionner plusieurs expériences pour les archiver en masse :

<figure>
  <img src="/img/archived-experiments-multiselect.webp" alt="Expériences Multiselect" />
  <figcaption>Afficher plusieurs expériences pour effectuer des actions en masse.</figcaption>
</figure>

Vous pouvez également ouvrir une expérience archivée individuelle pour examiner son contenu. Si vous décidez de le restaurer, cliquez sur le bouton "Plus d'options" situé dans le coin supérieur droit de la barre d'outils.

<figure>
  <img src="/img/archived-experiment-more-options.webp" alt="Expérimentez plus d'options" />
  <figcaption>Plus d'options > unarchive.</figcaption>
</figure>

Une fois non archivée, l'expérience reviendra à la liste active et sera entièrement modifiable.

## Supprimer une expérience

Les expériences peuvent être supprimées lorsqu'elles ne sont plus pertinentes. Une fois supprimé, une expérience est retirée de la liste active et placée dans la corbeille. Les expériences supprimées ne sont pas incluses dans les recherches ou les exportations. Le mécanisme de suppression douce empêche la suppression réelle des données.

## Voir les expériences supprimées

Pour répertorier les expériences supprimées, sélectionnez État supprimé, de la même manière que ce qui est décrit ci-dessus pour les entrées archivées.

Les expériences supprimées apparaîtront désormais dans la liste, indiquée par une icône de corbeille.

## Travailler avec des expériences supprimées

Les expériences supprimées peuvent toujours être consultées et restaurées, mais elles restent en lecture seule jusqu'à ce qu'elles soient restaurées.

Vous pouvez sélectionner plusieurs expériences supprimées pour les restaurer en masse:

<figure>
  <img src="/img/deleted-experiment-multiselect.webp" alt="expériences supprimées multiselect" />
  <figcaption>Sélectionnez plusieurs expériences supprimées.</figcaption>
</figure>

Sinon, ouvrez une expérience individuelle supprimée pour examiner son contenu. Pour le restaurer, cliquez sur le bouton "Restaurer entrée".

<figure>
  <img src="/img/deleted-experiment-restore-entry.webp" alt="Expérience Restauration" />
  <figcaption>Restaurer une expérience supprimée.</figcaption>
</figure>

Une fois restaurée, l'expérience reviendra à la liste active et redeviendra modifiable et exportable.
