---
sidebar_position: 7
title: Divers
---

# Divers

## Comment regrouper les expériences en projets ?

Plusieurs options sont possibles :

1. Utiliser des catégories pour les expériences : elles sont définies par un administrateur et sont communes à l'équipe.
2. Utilisez les tags/tags favoris : Utilisateur ou administrateur défini, selon les paramètres de l'équipe (par défaut, les utilisateurs peuvent créer de nouveaux tags).
3. Utilisez une ressource de la catégorie "Projet" et le système de liens pour lier les expériences à ce projet.
4. Reliez directement les expériences ensemble en utilisant le système de liaison.


Tout d'abord, essayez d'aller au-delà de la structure imbriquée et arborescente des dossiers hiérarchiques.

Imaginez que vous ayez une expérience qui est:

- sur "Protéine MR73"
- Utilisation de "Western Blot"
- une collaboration externe
- avec "cellules HEK"

Maintenant, si cette expérience était un fichier, vous pourriez vouloir le stocker dans "Collaborations > Western Blot > MR73" peut-être. Ou "Projet MR73 > Collaborations > HEK" ?

Mais que se passe-t-il si vous en avez un autre qui utilise également des cellules HEK mais n’a rien de commun avec le précédent. Comment vous y prendriez-vous pour rechercher toutes les expériences avec HEK? Et toutes les expériences liées à MR73 qui impliquent un Western Blot?

Dans une structure de dossier traditionnelle, vous devrez la rechercher dans presque tous les sous-dossiers.

Entrez **Tags**.

### Tags

Les tags sont un moyen d'étiqueter vos expériences (et les objets de base de données) avec des mots clés définis et vous pouvez en avoir autant que vous voulez !

<figure>
  <img src="/img/tags-view.png" alt="tags-view." />
  <figcaption>Tags</figcaption>
</figure>

Maintenant que les expériences sont correctement étiquetées, les trouver sous différents angles de recherche devient facile! Vous pouvez rechercher une balise ou plusieurs balises directement depuis la page principale.

### Tags favoris

Au fil du temps, vous aurez quelques tags qui deviennent vos favoris, car ils sont toujours ceux que vous recherchez pour un ensemble d'expériences.

Depuis la version 4.2.0 il est possible de définir des "Favoris" qui apparaîtront dans le volet gauche de la page. Il permet un aperçu rapide des entrées connexes. Vous devriez essayer cette fonctionnalité. Commencez par cliquer sur la flèche à gauche de l'écran pour basculer le volet gauche. Cliquez sur le bouton + et commencez à taper une balise pour l'ajouter à la liste des balises préférées.

<figure>
  <img src="/img/favtags.png" alt="favtags" />
  <figcaption>Marques préférées.</figcaption>
</figure>

Notez que si vous utilisez un filtre "Favoris" et créez une expérience, elle sera automatiquement marquée avec cette balise.

### Utilisation des projets

Il existe également une autre façon de regrouper les expériences ensemble, que vous pouvez utiliser avec les balises. Il utilise une ressource de catégorie: Projet.

Accédez au panneau d'administration et créez une catégorie de ressource : "Projet". Allez dans l'onglet Ressources et créez une nouvelle entrée "Projet" décrivant un groupe d'Expériences, un projet. Allez dans l'onglet Expérimentations et créez une expérience. Dans le champ "Ressources liées", tapez le nom du projet et cliquez sur le champ d'autocomplétion qui apparaît, puis appuyez sur Entrée (ou cliquez à l'extérieur). Cette expérience est maintenant liée au projet. Vous pouvez donc facilement accéder à la description du projet depuis l'Expérience, mais plus important encore, vous pouvez depuis l'entrée Projet, cliquer sur l'icône "Afficher les liens" et afficher toutes les Expériences liées à ce projet !

Assurez-vous de créer des modèles d'Expériences qui sont déjà liés à ce projet afin que le lien soit toujours présent lorsque l'Expérience est créée par un Utilisateur.

### Utilisation des catégories
Parmi une équipe, les utilisateurs et les administrateurs peuvent définir plusieurs catégories d'expériences. C'est un moyen rapide et facile de regrouper les expériences.


## Partage avec des collaborateurs externes
Si vous souhaitez partager vos résultats avec un collaborateur externe, vous avez plusieurs options :

### Option 1 : Exporter et envoyer
Cette option est assez simple, vous exportez votre entrée dans une archive PDF ou ZIP et l'envoyer par courrier électronique ou par d'autres moyens à votre collaborateur.

Si bien sûr, cette option a ses limites et n'est pas toujours la meilleure approche, mais fonctionne 100% du temps.

### Option 2 : Autoriser l'accès anonyme
Il est possible d'autoriser l'accès anonyme à une installation eLabFTW, mais cette fonctionnalité est désactivée par défaut. Le Sysadmin doit vérifier ce paramètre depuis le panneau Sysconfig :

<figure>
  <img src="/img/sysconfig-anonymous.png" alt="sysconfig-anonyme" />
  <figcaption>Configuration de l'enregistrement et de l'authentification (panel Sysadmin).</figcaption>
</figure>

Ensuite, les Utilisateurs auront la possibilité de générer un lien avec une clé d'accès dans son URL, depuis la section **Qui peut afficher** de la fenêtre **Autorisations** d'une entrée :

<figure>
  <img src="/img/user-anonymous-link.png" alt="Utilisateur anonyme" />
  <figcaption>Création de lien par un utilisateur.</figcaption>
</figure>

Le partage de ce lien donnera un accès en lecture au destinataire. Si la case est décochée, les liens précédemment partagés deviennent obsolètes. Cela a l'avantage que le destinataire peut suivre l'évolution des résultats au fil du temps.

Pour que cette fonctionnalité fonctionne, l'instance doit être accessible depuis un réseau externe.

### Option 3 : Partager avec un utilisateur sur l'instance
Vous pouvez partager certaines entrées avec un utilisateur, un groupe ou une équipe spécifique présent sur l'instance. Pour cela, cliquez sur le bouton **Autorisations** (icône de partage) dans la barre d'outils d'une entrée :

<figure>
  <img src="/img/toolbar-permissions-btn.webp" alt="bouton autorisations" />
  <figcaption>Afficher les autorisations pour une entrée.</figcaption>
</figure>

Chaque autorisation (**Qui peut afficher**, **Qui peut modifier**...) a un paramètre **Accès général** dans son coin supérieur droit et une entrée de recherche en dessous. Tapez le nom d'une équipe, d'un groupe d'utilisateurs ou d'un utilisateur dans la recherche : chaque suggestion est étiquetée avec son type. Sélectionner un lui donne accès à la fois et il apparaît sous l'entrée. Cliquez sur la croix en regard d'une entrée pour supprimer son accès.

Ajouter une équipe donne accès à tous les membres de cette équipe. Si vous voulez être plus précis, vous pouvez sélectionner un groupe d'utilisateurs ou un utilisateur unique.

Les modifications sont enregistrées dès qu'elles sont effectuées.

## Conseils et astuces

### Recherche simple

Le champ de recherche simple recherche le contenu suivant des expériences et des ressources:

- Titre
- Texte principal
- eLabID
- Valeurs de champ personnalisées, y compris les champs avec plusieurs valeurs

Les noms de champs personnalisés, les descriptions, les options disponibles et les autres paramètres de métadonnées ne sont pas recherchés.

La correspondance d'un terme de recherche dépend de l'endroit où il est recherché :

- **Titre** : le terme recherché peut apparaître n'importe où dans le titre, y compris au milieu ou à la fin d'un mot.
- **eLabID** : le terme de recherche doit correspondre au début de l'eLabID. Coller le eLabID complet, ou seulement son début, trouve l'entrée.
- **Valeurs du texte principal et des champs personnalisés** : la recherche utilise la correspondance de mots en texte intégral, où les termes de recherche sont traités comme des préfixes de mots, ce qui signifie qu'un terme ne peut correspondre qu'au début d'un mot.

Par exemple, avec une expérience intitulée `Microscope calibration` dont le texte principal mentionne `chemistry`, rechercher :

- `scope` correspondra, car `scope` apparaît dans le titre.
- `chem` correspondra, car un mot du texte principal commence par `chem`;
- `istry` ne correspond pas car `istry` ne se trouve qu'au milieu du texte principal.

En d'autres termes, le titre prend en charge la recherche sous-chaîne, tandis que les valeurs du texte principal et du champ personnalisé ne le font pas : elles ne peuvent pas être recherchées pour des séquences arbitraires de caractères situées au milieu ou à la fin d'un mot.

Une sous-chaîne est simplement une séquence de caractères qui apparaît n'importe où dans un mot. Par exemple, `scope` est une sous-chaîne de `microscope`, car la portée des lettres apparaît à la fin de ce mot.

Ce comportement est intentionnel et est utilisé pour améliorer les performances de recherche. Les recherches basées sur des préfixes en texte intégral peuvent utiliser efficacement l'index du texte intégral de la base de données, alors que les recherches arbitraires en sous-chaîne ne peuvent généralement pas et nécessiteraient des analyses beaucoup plus coûteuses du texte stocké, en particulier sur les installations contenant un grand nombre d'entrées. Les titres sont courts et indexés séparément, ils peuvent donc être recherchés sans ce coût.

Lorsque plusieurs mots sont saisis, chaque mot est traité comme un jeton de recherche et, pour les valeurs du texte principal et du champ personnalisé, tous les jetons doivent être présents dans l'entrée correspondante. Pour le titre, le terme recherché est apparié dans son ensemble, espaces compris.

Par exemple, la recherche `culture cellulaire` renvoie les entrées contenant à la fois un mot commençant par `culture` et un mot commençant par `cellulaire`, ainsi que les entrées dont le titre contient `culture cellulaire`.

#### Ordre des résultats

Les résultats d'une simple recherche sont triés par pertinence plutôt que par ordre de tri sélectionné sur la page :

1. les entrées dont le titre est exactement le terme recherché;
2. les entrées dont le titre commence par le terme de recherche;
3. les entrées dont le titre contient le terme recherché, les titres plus courts en premier;
4. les entrées qui correspondent uniquement dans les valeurs du texte principal, eLabID ou du champ personnalisé.

Au sein de chaque groupe, les entrées les plus récemment modifiées viennent en premier. Les entrées épinglées ne sont pas déplacées vers le haut des résultats. La comparaison avec le titre ignore la casse et les accents, donc `quantum` est une correspondance exacte pour `Quantum`.

#### Autres identifiants

La recherche simple reconnaît également un ID personnalisé exact lorsque le terme de recherche correspond à un.

Les termes de recherche très courts (un ou deux caractères) sont traités de manière spéciale car ils ne peuvent normalement pas être utilisés par l'index en texte intégral. Dans ce cas, eLabFTW effectue également une recherche sous-chaîne par rapport aux valeurs de champ date et personnalisé.
