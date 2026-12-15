---
sidebar_position: 5
title: Guide du coordinateur
---

# Guide du coordinateur

## Qu'est-ce qu'un coordonnateur d'instance

Un coordinateur d'instance aide à gérer les utilisateurs dans une instance. Par exemple, ils peuvent ajouter et supprimer des utilisateurs de différentes équipes et aider à mettre en œuvre des stratégies de sortie pour les utilisateurs et les données. Plus d'informations sur l'utilité de ce rôle et des stratégies utiles seront bientôt ajoutées!

## Séances de formation

En tant que coordinateur d'instance, il est judicieux d'organiser des sessions de formation pour les utilisateurs. Vous pouvez soit opter pour la session de formation Deltablot ou en faire une vous-même. Il peut également être juste une discussion avec les utilisateurs sur leur utilisation du logiciel et les difficultés qu'ils pourraient avoir avec elle et comment les résoudre.

## Échange interne

Nous vous recommandons de créer un espace pour que vos utilisateurs puissent échanger des informations sur l'utilisation d’eLabFTW. Cela peut être une chaîne Slack/Teams/Mattermost, un forum ou toute autre chose facile d'accès. Les utilisateurs peuvent utiliser cet endroit pour poser des questions au groupe et contacter directement le coordinateur.


## Différentes stratégies pour gérer les utilisateurs en équipe

### Quand un utilisateur quitte une équipe (stratégies de sortie)

Dans eLabFTW, il existe actuellement plusieurs options pour gérer les données des utilisateurs qui sont sur le point de quitter une équipe. Voici quelques stratégies de sortie à considérer:

#### A. L'utilisateur n'a plus besoin d'accéder à l'instance

Si quelqu'un a cessé de travailler dans le laboratoire et ne reviendra probablement pas, leur archivage est la meilleure option. Cela les empêche d'utiliser leur compte tout en permettant aux autres membres de l'équipe de voir leur travail passé.

Dans le panneau d'administration, double-cliquez sur le nom de l'utilisateur et activez la section "Gérer les équipes pour l'utilisateur". À partir de là, vous pouvez les archiver dans une équipe donnée en basculant la propriété "Is Archived".

Notez que le statut Archivé d'un Utilisateur est dépendant de l'équipe, ce qui signifie qu'un Utilisateur peut être archivé dans une Équipe et actif dans une autre.

<figure>
  <img src="/img/archive-action.png" alt="archive-action" />
  <figcaption>Archivage d'un utilisateur.</figcaption>
</figure>

#### B. L'utilisateur rejoint une autre équipe sur la même instance

En tant qu'administrateur Sysadmin ou administrateur avec les autorisations « Peut gérer les utilisateurs/associations d'équipes », ajoutez l'utilisateur à la nouvelle équipe et archivez-les dans l'ancienne. S'ils ont encore besoin d'accéder à leurs anciennes entrées, ils peuvent les exporter depuis leur page Profil et les réimporter dans la nouvelle équipe.


## Documentation des bonnes pratiques dans eLabFTW

eLabFTW contribue à assurer la traçabilité et la tenue des dossiers. Nous recommandons aux utilisateurs de développer et de suivre des pratiques claires en matière de documentation.

### Ce que les utilisateurs doivent faire

Les utilisateurs doivent documenter leur travail de la manière suivante :

- clair
- Complet
- Date
- structurée
- facile à réviser

### Teneur minimale pour une expérience

Chaque expérience doit comprendre au moins :

- Un titre clair
- a date
- une description écrite du travail
- fichiers joints pertinents ou liens vers des éléments connexes

La description devrait permettre de comprendre ce qui a été fait, pourquoi et quel en a été le résultat.

### Rédaction de recommandations

Les utilisateurs doivent :

- Utilisez des titres spécifiques et significatifs
- enregistrer les méthodes, les observations et les résultats
- Notez les changements importants ou les événements inattendus
- éviter les entrées vagues ou incomplètes
- écrire des enregistrements au fur et à mesure que le travail progresse, avec un délai minimal

### Conformité et sécurité

Les pratiques de documentation dans eLabFTW doivent suivre les règles et les politiques qui s'appliquent au sein de l'organisation. Cela peut inclure des exigences liées à:

- sécurité information
- contrôle d'accès
- stockage et cryptage des données
- Authentification multifacteur
- Politiques internes de conformité

### Rôle du coordonnateur

Le coordonnateur devrait aider les utilisateurs à appliquer ces règles en :

- Définition des règles simples de documentation
- promouvoir des pratiques cohérentes en matière de dénomination et d’organisation
- Fournir des modèles quand cela est utile
- Rappeler aux utilisateurs les exigences de conformité et de sécurité

### Authentification à deux facteurs (2FA)

Les utilisateurs doivent activer l'authentification à deux facteurs chaque fois que possible.

2FA améliore la confiance dans les actions enregistrées en fournissant une assurance plus forte que les entrées, les modifications, les signatures et les approbations ont été effectuées par l'utilisateur authentifié. Il renforce la sécurité des comptes et soutient la fiabilité de la piste d'audit.

2FA ne remplace pas les bonnes pratiques documentaires mais contribue à renforcer la responsabilisation et la traçabilité.

### Les attentes liées aux BPF

Lorsque eLabFTW est utilisé dans un contexte BPF, la documentation doit respecter les exigences de qualité et de conformité applicables de l'organisation.

Cela signifie généralement que les enregistrements doivent être:

- attribuable
- lisible
- contemporain
- original
- précis
- Complet

Les utilisateurs doivent entrer les informations à temps, éviter les changements non documentés et veiller à ce que les enregistrements restent compréhensibles et contrôlables tout au long de leur période de conservation.

eLabFTW peut prendre en charge les pratiques de documentation GMP, mais la conformité dépend de la configuration correcte du système, des procédures validées et du comportement correct de l'utilisateur.
