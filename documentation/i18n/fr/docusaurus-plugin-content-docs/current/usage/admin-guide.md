---
sidebar_position: 3
title: Guide de l’administrateur
---

# Guide de l’administrateur

Ce guide est destiné aux administrateurs des équipes. Un administrateur est un utilisateur dans une équipe avec des droits d'administrateur et un accès au panneau d'administration (accessible via le menu en haut à droite). Une équipe peut avoir plusieurs administrateurs et doit en avoir au moins un.

<figure>
  <img src="/img/admin-panel-menu.png" alt="admin-panel-menu" />
  <figcaption>Lien vers le panneau d'administration.</figcaption>
</figure>

## Comment devenir un Admin ?
Un utilisateur est automatiquement un administrateur s'il est le premier utilisateur d'une équipe. Un administrateur peut promouvoir un autre utilisateur au niveau administrateur à partir du panneau Admin > onglet Utilisateurs. Un administrateur système peut promouvoir un utilisateur au niveau administrateur de la même manière (à partir du panneau Sysadmin).

## Aperçu général
Depuis le panneau d'administration, un administrateur peut :

* générer un rapport CSV d'utilisation par utilisateur
* modifier les paramètres liés à l'organisation interne de l'équipe
* Configuration Onboarding email envoyé aux nouveaux utilisateurs
* ajouter une bannière informative pour les nouveaux utilisateurs
* Créer des groupes d'utilisateurs
* gérer les membres de l’équipe : valider les comptes ou modifier la date de validité
* gérer les tags
* exécuter des actions en lot


## Validation des comptes
À moins que ce paramètre n'ait été modifié par l'administrateur système ou que le provisionnement ne soit effectué automatiquement, les nouveaux comptes devront être validés par un administrateur d'équipe avant que les nouveaux utilisateurs puissent se connecter. L'administrateur est responsable de la validation des nouveaux comptes utilisateurs. Pour valider les nouveaux utilisateurs, accédez au panneau Admin où vous verrez une liste des utilisateurs en attente de validation.

<figure>
  <img src="/img/admin-validate-user.png" alt="admin-validate-user" />
  <figcaption>Admin Validation utilisateur.</figcaption>
</figure>

Si vous ne souhaitez pas valider un compte parce que cet Utilisateur n'appartient pas à votre Équipe, vous pouvez soit demander à l'administrateur système de modifier l'Équipe associée à ce compte, soit supprimer le compte vous-même.

## Onglet ÉQUIPE
Le premier onglet du panneau d'administration contient divers paramètres pour l'équipe. Vous pouvez configurer ce que les utilisateurs peuvent ou ne peuvent pas faire dans l'équipe et les paramètres liés aux nouveaux utilisateurs.

## Onglet GROUPES D’UTILISATEURS
L'administrateur peut créer des groupes d'utilisateurs à partir du panneau d'administration. Une fois un groupe d'utilisateurs créé, l'administrateur peut ajouter des utilisateurs à ce groupe en tapant leurs noms dans le champ de saisie et en sélectionnant les utilisateurs suggérés. Les utilisateurs d'un groupe peuvent définir les autorisations d'une ressource/expérience pour ce groupe de telle sorte que seuls les membres du groupe puissent voir/modifier une entrée.

Notez qu'il est possible d'ajouter des utilisateurs d'autres équipes à un groupe d'utilisateurs.

## Onglet UTILISATEURS
L'onglet Utilisateurs permet une modification limitée des comptes Utilisateurs membres de l'Équipe. Double-cliquez sur une ligne du tableau pour modifier le paramètre "Valider jusqu'à" d'un compte utilisateur. Si vous avez reçu les droits de l'administrateur système, vous pouvez également gérer l'association entre les utilisateurs et les équipes.

À partir de cette page, vous pouvez également ajouter directement un nouvel utilisateur à votre équipe, si Sysadmin le permet. Le nouvel Utilisateur devra activer la fonctionnalité "Réinitialiser le mot de passe" pour accéder à son compte.

### Utilisateurs restreints
Un administrateur peut marquer un utilisateur de son équipe comme **Utilisateur à accès restreint**. Ceci est utile pour les utilisateurs qui ne devraient pas parcourir tout ce que produit l'équipe, tels que les étudiants ou les membres temporaires.

Tout en agissant dans cette équipe, un utilisateur restreint a uniquement accès à :

* entrées qu'ils possèdent
* entrées explicitement partagées avec eux, en tant qu'utilisateur individuel
* entrées partagées avec un groupe d'utilisateurs dont ils sont membres

Toutes les autres façons dont une entrée est normalement disponible sont ignorées. Un utilisateur restreint verra **non** des entrées dont l'accès général est fixé au public, à l'organisation ou à l'équipe, et une entrée partagée avec l'ensemble de l'équipe ne leur donne pas accès non plus. Ceci s'applique aux permissions de lecture et d'écriture, pour les Expérimentations, les Ressources et leurs modèles.

Pour partager une entrée avec un utilisateur restreint, ajoutez-les par leur nom dans la fenêtre des autorisations de l'entrée ou ajoutez-les à un groupe d'utilisateurs (voir l'Onglet GROUPES D’UTILISATEURSS) et partagez l'entrée avec ce groupe.

Pour activer ou désactiver la restriction, double-cliquez sur l'utilisateur dans la table de l'onglet Utilisateurs et utilisez l'option « Utilisateur restreint » à côté du nom de l'équipe. Les utilisateurs restreints sont affichés avec une icône de verrouillage à côté du nom de l'équipe dans la table.

Quelques points à garder à l'esprit :

* La restriction est définie sur **par équipe** : un utilisateur peut être restreint dans une équipe et un membre régulier d'une autre équipe.
* Seul un administrateur de l'équipe (ou un administrateur système) peut le modifier : les utilisateurs ne peuvent pas modifier leur propre restriction et les administrateurs des autres équipes ne peuvent pas le modifier non plus.
* chaque changement est enregistré dans les journaux d'audit

## Onglet EXPORT
Cet onglet vous permet d'exporter des expériences, des articles ou des réservations planifiées dans différents formats.

## Onglet GESTION DES TAGS
Cette interface permet à un administrateur de modifier les balises existantes. Par exemple, si vous avez des tags appelés "RPE1" et "RPE-1" et que vous voulez que tous les tags soient sous la forme "RPE-1", trouvez la balise "RPE1", cliquez dessus pour le modifier en "RPE-1".

## Onglet ACTIONS PAR LOT
Cet onglet vous permet d'exécuter des actions sur plusieurs éléments à la fois. Par exemple, changer la visibilité de toutes les expériences d'un utilisateur donné ou d'une catégorie donnée.
