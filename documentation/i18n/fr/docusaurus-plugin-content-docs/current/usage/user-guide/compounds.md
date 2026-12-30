---
sidebar_position: 5
title: Composés
---

# Composés

La base de données des composés chimiques est commune à toutes les équipes de l’instance. Vous pouvez y accéder depuis le menu **Outils**. Par défaut, seuls les membres de votre équipe peuvent voir un composé ajouté manuellement, et seuls vous et les administrateurs de votre équipe pouvez le modifier. En revanche, toute personne disposant d’un compte peut consulter et modifier un composé importé depuis PubChem par défaut. Vous pouvez [modifier ces autorisations](#permissions-of-a-compound) avant l’ajout.

<figure>
  <img src="/img/compounds-db.png" alt="composés-db" />
  <figcaption>La base de données des composés partagés.</figcaption>
</figure>

Les composés ont des propriétés spécifiques telles qu'un numéro CAS ou une représentation SMILES/InChI. Ils peuvent également être associés à des risques pour la sécurité. Une fois qu'un composé est présent dans la base de données eLabFTW locale, il peut être référencé (lié) à partir d'une expérience ou d'une ressource.

## Importation d'un composé depuis PubChem

Les composés peuvent être importés depuis PubChem. Depuis la page Composés, cliquez sur le bouton "Importer depuis PubChem", vous êtes présenté avec une fenêtre modale :

<figure>
  <img src="/img/compounds-import-pubchem-modal.png" alt="compounds-import-pubchem-modal" />
  <figcaption>Importation de composés de PubChem.</figcaption>
</figure>

Vous pouvez spécifier un PubChem CID (identifiant unique pour tous les composés présents dans PubChem) ou un numéro CAS (identifiant unique présent pour la plupart des composés). Saisissez le numéro (CID ou CAS) et cliquez sur Rechercher. Un aperçu des données est affiché ci-dessous. Si c'est le bon composé, cliquez sur Importer.

Votre composé nouvellement importé est maintenant visible dans le tableau les énumérant tous. Double-cliquez dessus pour modifier ses propriétés.

<figure>
  <img src="/img/compounds-edit.png" alt="composés-edit" />
  <figcaption>Modifier les attributs d'un composé.</figcaption>
</figure>


Depuis cette fenêtre, vous pouvez modifier toutes les propriétés du composé. Seul le "Nom" est un champ obligatoire. Tous les autres champs sont facultatifs.

La section sur la sécurité vous permet de définir les dangers pour la santé associés à ce composé et aussi si c'est une substance contrôlée comme un précurseur de drogue ou des nanomatériaux.

<figure>
  <img src="/img/compounds-safety.png" alt="composés-sécurité" />
  <figcaption>Modifier les informations de sécurité pour un composé.</figcaption>
</figure>

### Danger et conseils de prudence

La section sur la sécurité contient également le mot indicateur du SGH (« Danger » ou « Avertissement ») et les mentions de danger (H et EUH) et de précaution (P) du composé. Tapez un code ou quelques mots dans le champ sous les listes pour ajouter une instruction : elle est sauvegardée immédiatement. Cliquez sur la croix à côté d'une instruction pour la supprimer.

Quand un composé est importé depuis PubChem, son mot signal et ses instructions sont également importés. PubChem rassemble les classifications déclarées par plusieurs sources, telles que les notifications à l'inventaire ECHA C&L, afin que la liste puisse contenir des déclarations qui ne s'appliquent pas au produit que vous avez. Vérifiez-les par rapport à la fiche de données de sécurité de votre fournisseur et supprimez ce qui ne s'applique pas. L'importation du composé ajoute à nouveau les déclarations de PubChem, mais n'en supprime jamais.

Les textes des déclarations sont ceux en anglais du règlement CLP de l'UE et du SGH des Nations Unies pour les codes qui ne font pas partie du CLP. Les déclarations retirées sont conservées sur les composés qui les ont déjà, mais ne peuvent plus être ajoutées à la main.

Le mot signal et le texte intégral des déclarations sont affichés avec le composé sur les expériences et les ressources qui lui sont liées et dans leurs exportations PDF.

Maintenant que votre composé est correctement créé, vous pouvez cliquer sur le bouton "Créer une ressource à partir du composé" en haut de cette fenêtre modale pour créer une ressource liée à ce composé. Cette ressource peut être vue comme une instanciation de ce composé abstrait présent dans cette base de données commune et partagée.

Avec une ressource, vous pouvez définir des autorisations et ajouter plus d'informations, joindre des fichiers, définir un inventaire et créer un lien vers d'autres ressources ou expériences.

Une ressource (ou une expérience) peut être liée à un ou plusieurs composés existants, ce qui vous permet de créer une ressource représentant un mélange de composés.

## Créer un composé manuellement

Peut-être que vous venez de créer un composé chimique jamais vu auparavant, ce qui signifie que vous ne pouvez pas l'importer depuis PubChem. Dans ce cas, cliquez sur le bouton "Ajouter un composé" pour ajouter manuellement un composé. Avant de l'ajouter, vous pouvez choisir qui peut le voir et le modifier.

## Permissions d'un composé {/* #permissions-of-a-compound */}

Comme une entrée, chaque composé dispose des autorisations de lecture et d'écriture : une base (membres de l'équipe, propriétaire et administrateurs...) au dessus de laquelle les équipes, groupes d'utilisateurs ou utilisateurs peuvent être ajoutés. Cliquez sur le bouton **Autorisations** de la fenêtre composée pour les changer ou sur les fenêtres "Ajouter un composé" et "Importer depuis PubChem" pour les choisir avant que le composé ne soit ajouté. Par défaut, un composé importé depuis PubChem est visible et modifiable par tous ceux qui possèdent un compte : il s'agit de données publiques et un composé ne peut être ajouté qu'une seule fois sur l'instance. Un composé ajouté manuellement est souvent sensible : par défaut il est visible par les membres de votre équipe et peut être modifié par vous et les administrateurs de votre équipe. Les composés ajoutés avant cette fonctionnalité sont visibles et modifiables par tous ceux qui ont un compte.

Un composé que vous ne pouvez pas lire n'est pas répertorié dans la base de données des composés ni dans les composés liés à une entrée. Les identifiants d'un composé (numéro CAS, InChIKey, PubChem CID...) sont uniques sur l'instance : ajouter un composé déjà existant vous donne l'existant si vous pouvez le lire, et est refusé autrement.

Lorsque l'instance restreint l'édition des composés à certains utilisateurs, ces autorisations s'appliquent en plus de cette restriction.

## Importation manuelle de composés

Regardez la section [Importer des composés via CLI](../../tutorials/import-compounds.md) pour savoir comment importer vos composés à partir d'un fichier tableur ou via l’API.

## Empreintes moléculaires

Lorsque vous ajoutez un composé où la représentation SMILES est définie et si l'instance est configurée pour utiliser le service Fingerprinting, une empreinte digitale du composé sera stockée dans la base de données, permettant la recherche de sous-structures.

## Éditeur de structures chimiques

Lorsque vous modifiez une expérience, une ressource ou un modèle, ouvrez l’onglet **Réactions** de la section **Principale**. L’éditeur, auparavant accessible depuis le menu Outils, permet de dessiner des molécules, d’ajouter une structure à la base de composés ou de rechercher des molécules similaires par sous-structure. Cette recherche nécessite une empreinte pour chaque composé. Le service de calcul des empreintes doit être actif et le composé doit avoir une représentation SMILES.

<figure>
  <img src="/img/compounds-editor.png" alt="Composés-éditeur" />
  <figcaption>Utiliser l'éditeur pour dessiner, importer ou exporter des molécules.</figcaption>
</figure>

Pour obtenir des instructions détaillées, cliquez sur l'icône (?) en haut de l'éditeur.

<figure>
  <img src="/img/compounds-editor-help.png" alt="compounds-editor-help" />
  <figcaption>Documentation de l'éditeur.</figcaption>
</figure>

## Enregistrer les réactions dans une entrée

L’éditeur de structures chimiques partage son emplacement avec le texte principal. Cliquez sur l’onglet **Réactions** au-dessus du texte. eLabFTW mémorise votre choix pour les prochaines entrées. Dessinez ou chargez une réaction comportant une seule flèche, puis cliquez sur **Créer une réaction**. Vérifiez les réactifs de départ, les produits et les réactifs auxiliaires détectés, donnez un titre à la réaction et enregistrez-la. Enregistrer uniquement une pièce jointe depuis l’éditeur ne crée pas de fiche de réaction structurée.

En mode consultation, ouvrez l’onglet **Réactions** de la section **Principale**, à côté du texte principal. Lorsque vous dépliez une entrée dans la liste des expériences ou des ressources, ses réactions apparaissent également sous le texte.

Le tableau de réaction conserve les structures chimiques et leurs propriétés dans l’entrée. L’InChIKey permet d’identifier les composés déjà connus. Les nouvelles structures ne sont pas ajoutées automatiquement à la base commune. Modifier un composé par la suite ne change pas les calculs des réactions existantes.

Dans **Propriétés et liens**, indiquez la masse molaire, la pureté, la masse volumique, la concentration molaire de la solution mère et les coefficients stœchiométriques. Vous pouvez aussi associer un composé ou une ressource précise (flacon, lot ou échantillon). Le tableau accepte des réactifs auxiliaires, catalyseurs et solvants absents du schéma. L’ajout d’un lien vers une ressource ne modifie ni le stock ni la fiche d’inventaire.

### Prévoir et consigner les quantités

Les quantités prévues et les quantités réelles sont indépendantes. Saisissez une masse (g ou mg), un volume (mL ou µL) ou une quantité de matière (mol ou mmol). Vous pouvez aussi exprimer les quantités prévues en équivalents. Le logiciel calcule les autres valeurs sans écraser votre saisie. Les valeurs inconnues restent vides.

Pour les substances non diluées, le calcul utilise la masse molaire, la pureté et la masse volumique. Pour une solution mère, sélectionnez **Solution** et indiquez sa concentration molaire. Celle-ci permet de convertir un volume en quantité de matière. Pour convertir une masse de solution, il faut aussi connaître sa masse volumique. La pureté ne s’applique pas une seconde fois à la concentration molaire.

Choisissez séparément la substance de référence qui définit **1 équivalent** et la **base de calcul du rendement**, généralement le réactif limitant. Le calcul du rendement en produit isolé utilise les quantités réelles et les coefficients stœchiométriques. Le logiciel ne déduit du dessin ni le réactif limitant ni l’équation équilibrée. Si les quantités ou la base de calcul manquent, le rendement reste vide.

### Modifier et conserver les réactions

Cliquez sur **Modifier** pour changer le tableau ou les conditions d’une réaction enregistrée. Pour modifier son dessin, chargez-le dans l’éditeur, effectuez vos modifications, ouvrez le formulaire de réaction et choisissez **Utiliser le dessin actuel de l’éditeur**. Les molécules qui se correspondent conservent leurs quantités. Chaque structure modifiée devient un nouveau composant. Vérifiez le tableau avant d’enregistrer. Une modification du dessin dans l’éditeur seul ne met pas à jour la réaction enregistrée.

Les réactions héritent des permissions et du verrouillage de l’entrée. Lorsque vous dupliquez une entrée ou en créez une à partir d’un modèle, vous obtenez une copie indépendante de ses réactions et des quantités consignées. Les réactions figurent dans la vue de consultation, les PDF, les exports JSON et les archives ELN. L’import ELN conserve les structures et les quantités locales, mais supprime les liens vers les identifiants de composés et de ressources propres à l’instance d’origine.

Chaque enregistrement ou suppression crée un instantané immuable sur l’instance. L’historique subsiste après la suppression et reste inaccessible aux utilisateurs anonymes. Comme les révisions du texte, il demeure sur l’instance d’origine. Les archives ELN contiennent uniquement la version actuelle des réactions. L’import démarre un nouvel historique.

### Rechercher des réactions

Sur la page Expériences ou Ressources, cliquez sur **Rechercher des réactions** sous la barre de recherche. La liste affiche les entrées dont au moins une réaction satisfait tous les critères saisis. Les autres filtres de la page (catégorie, propriétaire, tags, périmètre…) restent actifs. La recherche exclut les réactions supprimées.

- **Réaction ou composant** : recherchez du texte dans le titre, les conditions ou l’atmosphère de la réaction, ou dans le nom ou la formule moléculaire d’un composant.
- **Structure** : une chaîne SMILES permet de rechercher une sous-structure dans les composants. La comparaison des empreintes peut aussi renvoyer des structures similaires. Une InChIKey retrouve la molécule, ses autres stéréoisomères et ses différents états de protonation. Cochez **Structure exacte** pour limiter les résultats à la structure identique. Pour saisir un motif, sélectionnez **SMARTS** devant le champ. Par exemple, `[OX2H]c` recherche un groupe phénol. La recherche vérifie le motif exact sans filtrage préalable par empreinte. Si les candidats sont trop nombreux, précisez un rôle ou ajoutez des critères.
- **Rôle** : limitez la recherche aux réactifs de départ, aux produits, aux réactifs auxiliaires, aux catalyseurs ou aux solvants.

Depuis une réaction, cliquez sur **Trouver les expériences avec la même réaction** pour retrouver les mêmes réactifs de départ et produits, indépendamment des réactifs auxiliaires, catalyseurs, solvants et conditions. Une icône de recherche permet aussi de retrouver les expériences utilisant un composant doté d’une InChIKey.

À l’enregistrement, eLabFTW conserve une chaîne SMILES de réaction (`reactants>agents>products`), une clé identifiant la transformation et une empreinte de la structure de chaque composant. Une structure sans empreinte est enregistrée, mais reste introuvable par recherche de sous-structure. Un Sysadmin peut calculer les empreintes manquantes avec `bin/console reactions:fingerprint`. Le calcul de la clé de transformation nécessite une InChIKey pour chaque réactif de départ et chaque produit.

Cette première version gère une transformation par fiche de réaction. Les réactions en plusieurs étapes, les matrices de criblage, les rendements analytiques et la consommation automatique des stocks nécessitent des modèles supplémentaires. Ces informations ne sont pas déduites du dessin.
