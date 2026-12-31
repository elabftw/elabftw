---
sidebar_position: 1
title: Introduction
---

# Introduction

## Qu'est-ce que l'open source ?

eLabFTW est un logiciel libre. Cela signifie que les utilisateurs ont la liberté de visualiser, copier, distribuer, exécuter et améliorer le code. La communauté des utilisateurs eLabFTW est très active sur [GitHub](https://github.com/elabftw/elabftw). Rejoignez la conversation.

## Lexique

Définissons quelques termes en premier :

* **Instance** : un service eLabFTW, par exemple : https://eln.example.org
* **Utilisateur** : un utilisateur disposant d'un compte sur l'Instance, appartenant à au moins une Équipe. Voir le [Guide de l’utilisateur](./user-guide/intro.md).
* **Équipe** : unité principale pour un groupe d'utilisateurs
* **Administrateur** : un utilisateur disposant des droits d'administrateur pour une équipe donnée a accès au panneau d'administration et peut gérer les paramètres liés à son équipe. Un utilisateur donné peut être administrateur dans l'équipe A et utilisateur dans l'équipe B. Voir le [Guide de l’administrateur](../usage/admin-guide.md). Certains administrateurs peuvent également avoir le droit d'affecter les utilisateurs des autres équipes.
* **Sysadmin** : rôle technique : un utilisateur disposant des droits Sysadmin peut modifier la configuration de l'instance et créer des équipes. Il s'agit généralement de la même personne qui a installé l'instance et gère le serveur. Voir le [Guide de l’administrateur système](../usage/sysadmin-guide.md).


Certains établissements désignent aussi un **coordinateur d’instance**. Cette personne maîtrise eLabFTW et peut être responsable des données de recherche, chercheur ou ingénieur. Elle peut faire le lien entre les utilisateurs et les équipes ou animer un espace de discussion interne. Consultez le [guide du coordinateur d’instance](../usage/coordinator-guide.md).

## Principes généraux

Une instance eLabFTW peut héberger plusieurs équipes.

Chaque utilisateur doit être membre d’au moins une équipe. Chaque équipe doit avoir au moins un utilisateur.

~~~html

      ┌────────────────────────┐
      │                        │
      │    eLabFTW Instance    │
      │                        │
      └────┬───────────┬─────┬─┘       ┌──────────┐
           │           │     │         │  Team C  │
           │           │     │         ├──────────┤
           │           │     └──────►  │ Admin 1  │
           │           │               │ User 1   │
           ▼           ▼               │ User 2   │
    ┌──────────┐    ┌──────────┐       │ User 3   │
    │  Team A  │    │  Team B  │       │ User 4   │
    ├──────────┤    ├──────────┤       └──────────┘
    │ Admin 1  │    │ Admin 1  │
    │ User 1   │    │ Admin 2  │
    │ User 2   │    │ Admin 3  │
    │ User 3   │    │ User 1   │
    └──────────┘    │ User 2   │
                    │ User 3   │
                    └──────────┘
~~~

## Équipes

Une équipe correspond généralement à un groupe de recherche ou à un service. Évitez de créer une équipe par projet, car ce fonctionnement devient vite difficile à gérer. Utilisez plutôt les groupes au sein d’une équipe. Les utilisateurs membres de plusieurs équipes choisissent leur équipe à la connexion.

Chaque équipe dispose d’au moins un administrateur. Celui-ci peut définir le modèle d’expérience par défaut, les catégories de ressources, les statuts des expériences, les tags et d’autres paramètres communs à l’équipe.

Le Sysadmin crée les équipes depuis la page Sysconfig ([voir la documentation](../usage/sysadmin-guide.md#configure-teams-optional)).

## Expériences et ressources

Le menu principal donne accès aux deux grands types d’entrées, les **expériences** et les **ressources**, chacun sur sa propre page.

Les **expériences** constituent le cœur du cahier de laboratoire. C’est là que vous consignez vos résultats.

Les **ressources** décrivent ce qui se trouve au laboratoire, par exemple des plasmides, des équipements, des anticorps ou des produits chimiques. Elles partagent de nombreuses propriétés avec les expériences. Vous pouvez aussi rendre une ressource réservable dans le planificateur ou autoriser les commandes pour renouveler le stock.

Par défaut, les expériences et les ressources sont accessibles au sein d’une seule équipe. Vous pouvez étendre cet accès à tous les utilisateurs inscrits, voire aux personnes anonymes si le Sysadmin l’autorise. Les permissions définissent précisément qui peut lire ou modifier chaque entrée et chaque modèle.

## Comptes utilisateurs

Un Sysadmin ou un administrateur d’équipe peut créer les comptes. La création peut aussi avoir lieu lors de l’authentification auprès d’un annuaire centralisé.

Pour créer vous-même votre compte, ouvrez la page d’inscription (`/register.php`) depuis la page de connexion, puis sélectionnez votre équipe dans la liste.

Par défaut, les nouveaux comptes sont désactivés. Un administrateur de l’équipe doit les valider depuis le panneau d’administration.

Vous pouvez également provisionner les comptes ou utiliser un service d’authentification externe comme un fournisseur d’identité (IdP/SAML2) ou un annuaire LDAP.
