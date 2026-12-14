---
sidebar_position: 15
title: OpenCloning
---
# OpenCloning

## Introduction

[OpenCloning](https://opencloning.org/) est un outil de clonage d'ADN open source intégré dans eLabFTW. Vous devriez pouvoir y accéder directement depuis le menu Outils :

<figure>
  <img src="/img/opencloning/opencloning-menu.png" alt="opencloning-menu" />
  <figcaption>Menu OpenCloning.</figcaption>
</figure>

Si le menu est grisé, demandez à votre administrateur système de l'activer. Si vous recherchez des informations sur la façon de l'activer en tant que Sysadmin, consultez la section [Installation de OpenCloning](../install/addons.md).

## Comment utiliser

Pour en savoir plus sur les fonctionnalités génériques de OpenCloning, veuillez vous référer au [Documentation OpenCloning](https://docs.opencloning.org). L'application prend en charge les actions suivantes:

- Importation de séquences plasmidiques à partir d'AddGene, de distributions iGEM, etc. et de séquences génomiques à partir de NCBI.
- Charger vos propres fichiers.
- Planifier le clonage et concevoir des amorces en utilisant des techniques courantes (Gibson, Golden Gate, Gateway, etc.).
- Planification de la lignée cellulaire et de la souche en utilisant CRISPR et la recombinaison homologue.

Nous couvrons les fonctionnalités spécifiques à l'intégration de OpenCloning dans eLabFTW dans la section suivante.

Voir aussi la vidéo ci-dessous :

<iframe width="560" height="315" src="https://www.youtube.com/embed/5LEFR1vQwZU?si=4uD0sdB7-MNVeR6T" title="OpenCloning tutorial eLabFTW" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>

## Chargement des ressources dans OpenCloning

### Chargement d'une séquence

Pour charger une séquence dans OpenCloning depuis eLabFTW, créez d'abord une entrée de ressource de tout type avec un fichier de séquence attaché. Le fichier peut être dans différents formats, tels que GenBank, FASTA ou SnapGene, ou peut être un fichier JSON créé par OpenCloning (ces fichiers contiennent l'historique du clonage).

Dans l'exemple ci-dessous, nous avons créé une entrée de ressource de type plasmide appelée pFA6a-kanMX6-P81nmt1 avec un fichier séquentiel attaché :

<figure>
  <img src="/img/opencloning/sequence-pre-load.png" alt="séquence-précharge" />
  <figcaption>.</figcaption>
</figure>

Pour charger ce fichier dans OpenCloning, allez dans une source vide, cliquez sur `Source type`, puis sélectionnez `Import from eLabFTW`. Ensuite, vous pouvez sélectionner l'entrée de ressource que vous souhaitez charger et le fichier contenant la séquence.

<figure>
  <img src="/img/opencloning/sequence-load.gif" alt="séquence-charge" />
</figure>

:::note
Si une entrée de ressource a été créée avec OpenCloning, vous pouvez charger le fichier JSON à la place et l'historique du clonage sera chargé automatiquement.
:::

### Chargement d’une amorce

Pour charger une amorce dans OpenCloning depuis eLabFTW, vous avez besoin d'une entrée de ressource avec un champ nommé "sequence" contenant la séquence d'amorce. La séquence doit être au format texte brut et ne doit contenir que les caractères `ACGTacgt`. Le type de ressource ne doit pas nécessairement être Primer, il peut être n'importe quel autre type.

Dans l'exemple ci-dessous, nous avons une entrée de ressource dans eLabFTW avec un champ de séquence contenant la séquence d'amorce :

<figure>
  <img src="/img/opencloning/primer-pre-load.png" alt="primer-pre-load" />
</figure>

Pour le charger dans OpenCloning, allez dans l'onglet `Primers`, cliquez sur `Import from eLabFTW`, puis sélectionnez l'entrée de ressource que vous souhaitez charger. La séquence sera alors affichée et vous pourrez cliquer sur `Import Primer` pour l'ajouter à la session. Vous pouvez continuer à charger les amorces de cette façon, puis fermer la section d'importation en cliquant sur `Cancel`.

<figure>
  <img src="/img/opencloning/primer-load.gif" alt="primer-load" />
</figure>

## Création de ressources avec OpenCloning

### Création d'une séquence

Si vous souhaitez enregistrer une séquence depuis OpenCloning en tant qu'entrée de ressource dans eLabFTW, vous pouvez cliquer sur l'icône de disquette dans le coin supérieur droit de la vue de séquence. Vous pourrez y sélectionner le type et le nom de la ressource.

<figure>
  <img src="/img/opencloning/sequence-save.png" alt="sequence-save" />
</figure>

Lorsque vous enregistrez une séquence, une nouvelle entrée de ressource est créée avec les composants suivants :

* Un fichier GenBank (.gb) contenant la séquence et les annotations.
* Un fichier JSON contenant l'historique du clonage.
* Liens vers les ressources parents stockées dans la base de données eLabFTW (séquences et amorces, le cas échéant).

La bordure de séquence deviendra verte dans l'interface OpenCloning, indiquant qu'elle est enregistrée dans la base de données eLabFTW. Au lieu de l'icône de disquette, vous verrez une icône de lien. En cliquant dessus, vous ouvrirez l'entrée eLabFTW dans un nouvel onglet.

De plus, si votre séquence utilisait des amorces (p. si cette séquence est un produit PCR), OpenCloning vous demandera de sélectionner une catégorie pour enregistrer ces amorces dans la base de données.

* Si vous le laissez vide, les entrées de ressources pour les amorces ne seront pas créées, mais elles seront stockées dans le fichier JSON.
* Si vous sélectionnez une catégorie, une nouvelle entrée de ressource sera créée pour chaque amorce portant le même nom que celui de l'amorce dans OpenCloning.

<figure>
  <img src="/img/opencloning/sequence-save-with-primers.png" alt="sequence-save-with-primers" />
</figure>

Vous ne voudrez peut-être pas enregistrer certaines séquences intermédiaires comme entrées dans la base de données eLabFTW (par ex. un produit PCR que vous avez utilisé dans un assemblage Gibson). Dans ce cas, vous pouvez enregistrer le produit final (le produit d'assemblage Gibson dans l'exemple ci-dessous). Les séquences intermédiaires seront stockées dans le fichier JSON, afin qu'elles ne soient pas perdues. Si vous enregistrez uniquement le produit final, vous verrez que seul le produit final devient vert.

<figure>
  <img src="/img/opencloning/sequence-intermediates-example.png" alt="séquence-intermédiaires-exemple" />
</figure>


> Dois-je créer des entrées de ressources de séquence directement dans eLabFTW ou exporter depuis OpenCloning ?

   Bien que les deux approches fonctionnent, la création de ressources dans OpenCloning stocke automatiquement les informations de provenance. Par exemple, pour les plasmides d'AddGene, l'identifiant unique sera stocké. Pour les séquences génomiques, les numéros d'assemblage et d'accession des séquences seront stockés avec les coordonnées et les identifiants des gènes. Même si vous chargez une séquence à partir d'un fichier, vous pouvez la glisser-déposer dans OpenCloning, puis l'enregistrer comme entrée de ressource.


## Créer une amorce

En plus de créer des amorces lorsque vous enregistrez des séquences qui les utilisent (comme ci-dessus), vous pouvez également enregistrer des amorces en cliquant sur l'icône de disquette à côté d'eux dans l'interface OpenCloning.

<figure>
  <img src="/img/opencloning/primer-save.png" alt="primer-save" />
</figure>

Lorsque vous enregistrez une amorce, une nouvelle entrée de ressource est créée avec un champ "séquence" contenant la séquence d'amorce. Une fois enregistré, vous ne pouvez plus modifier la séquence ou le nom dans OpenCloning. Vous devrez modifier la séquence dans l'entrée eLabFTW et recharger le primaire dans OpenCloning.

## Supprimer des ressources de la session

OpenCloning ne peut pas supprimer les entrées de ressources de la base de données eLabFTW. Si vous avez enregistré une séquence ou une amorce dans la base de données et que vous cliquez sur les icônes de suppression dans OpenCloning, elles seront supprimées de l'interface OpenCloning, mais l'entrée de ressource ne sera PAS supprimée.

## Séquençage des données

Pour charger des données de séquençage depuis eLabFTW et les aligner sur votre séquence de ressources :

* Enregistrez votre séquence comme entrée de ressource dans eLabFTW
* Dans eLabFTW, ajoutez les fichiers de séquençage à l'entrée de ressource (attachez les fichiers ab1, les fichiers fastq, etc.)
* Cliquez sur l'icône `Verification files` en haut à droite de la séquence
* Cliquez sur `Load from eLabFTW`
* Sélectionnez les fichiers contenant les données de séquençage et cliquez sur `Load`
* Attendez que l'alignement se termine, puis cliquez sur `See alignments on editor` ou cliquez sur l'icône en forme d'œil en haut à droite de la séquence pour voir les alignements.

<figure>
  <img src="/img/opencloning/verification-files.png" alt="fichiers de vérification" />
</figure>

## Organisation du type de ressources

Pour gérer les plasmides et les amorces, suivez les instructions ci-dessus et OpenCloning gérera les relations entre les ressources. Si vous souhaitez représenter des lignées et des souches cellulaires, nous vous recommandons la configuration suivante.

Créez au moins un type de ressource pour chacun des éléments suivants (les noms peuvent être tout ce que vous voulez) :

* Allele
* Locus
* Strain et/ou lignée cellulaire


## Créer des allèles

Un allèle est une variante d'un gène. Lorsque nous décrivons le génotype d'une souche modifiée ou d'une lignée cellulaire comme du texte, nous énumérons les noms des allèles présents dans cette souche ou cette lignée cellulaire qui diffèrent du génome de référence. Nous pouvons faire quelque chose de similaire dans eLabFTW, tout en gardant une trace de la provenance des allèles grâce aux liens entre les entrées de ressources.

Imaginons que nous voulons créer un allèle de suppression du gène ase1 dans une souche de `S. cerevisiae`. Une façon de le faire est par PCR et recombinaison homologue: nous pouvons utiliser des amorces contenant des bras homologues pour amplifier un fragment plasmidique contenant un marqueur de résistance, puis transformer les cellules avec ce produit PCR. Si c'est la première fois que vous créez un allèle du gène ase1 dans OpenCloning, vous pouvez le faire par:

* Charger le plasmide que vous allez utiliser depuis eLabFTW (si c'est la première fois que vous l'utilisez, chargez-le depuis AddGene ou un autre dépôt, puis enregistrez-le dans eLabFTW).
* Chargement de la région Génome d'intérêt dans OpenCloning via `Genome region`.
* Concevoir des amorces contenant des bras homologues pour le gène ase1 (vous pouvez le faire directement dans OpenCloning).
* Effectuer une recombinaison homologue.

Vous devriez voir quelque chose comme ça, où le plasmide est vert (sauvé dans eLabFTW) et le reste des séquences sont bleues (pas encore sauvegardées dans eLabFTW).

<figure>
  <img src="/img/opencloning/homologous-recombination.png" alt="homologue-recombinaison" />
</figure>

Ensuite:

* Enregistrez le locus ase1 comme entrée de ressource `Locus`.
* Enregistrez l'allèle comme une entrée de ressource `Allele` (vous ne voulez probablement pas enregistrer le produit PCR comme sa propre entrée, mais vous pouvez si vous voulez). Suivez la convention de nomenclature associée à votre discipline pour le nom de l'allèle.

Maintenant, chaque fois que vous voulez créer un nouvel allèle du gène ase1, au lieu de charger la séquence du génome depuis le NCBI, chargez votre entrée de ressource ase1 depuis eLabFTW. De cette façon, tous les allèles générés à partir de ce locus seront liés à l'entrée et vous pourrez facilement les trouver plus tard.

:::note
Lors du chargement d'un locus dans OpenCloning via `Genome region`, vous pouvez spécifier le nombre de bases en amont et en aval du gène que vous souhaitez charger. Par défaut, cette valeur est 1000, mais vous devriez l'augmenter si vous pensez que vous utiliserez une région plus grande pour le clonage dans ce locus à l'avenir, puisque vous continuerez à utiliser la même séquence pour tous les allèles générés à partir de ce locus.
:::

## Création de souches et de lignées cellulaires

Vous devez commencer par une souche ou une lignée cellulaire de référence. Créez une ressource et nommez-la idéalement avec un identifiant unique (p. ex. numéro de catalogue dans un centre de stock). Vous pouvez également créer un modèle pour les souches / lignées cellulaires pour enfants. Cela pourrait être quelque chose de basique comme ceci :

<figure>
  <img src="/img/opencloning/strain-template.png" alt="strain-template" />
</figure>

Pour représenter une lignée cellulaire / souche transformée avec un plasmide autoréplicatif, créez simplement une nouvelle entrée de ressource lignée cellulaire / souche et mentionnez la souche mère et le plasmide transformé dans la description (en utilisant `#`). Ainsi, les ressources seront liées les unes aux autres dans eLabFTW.

<figure>
  <img src="/img/opencloning/strain-plasmid.png" alt="souche-plasmide" />
</figure>

Pour représenter le génotype d'une souche / lignée cellulaire qui a été conçue, créez simplement une nouvelle entrée de ressource de lignée cellulaire / souche et mentionnez la souche mère et les allèles dans la description (en utilisant `#`). Pour représenter un génotype hétérozygote, vous pouvez utiliser le symbole `+` (ou toute convention suivie dans votre discipline).

<figure>
  <img src="/img/opencloning/strain-genotype.png" alt="souche-génotype" />
</figure>

Si vous créez de nouvelles souches par accouplement, créez une nouvelle entrée faisant référence aux deux parents et incluez les allèles présents dans la souche résultante.
