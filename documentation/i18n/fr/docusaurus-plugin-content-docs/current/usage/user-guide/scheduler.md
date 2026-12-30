---
sidebar_position: 4
title: Planificateur
---

# Planificateur

Il est possible d'utiliser le calendrier pour réserver des ressources.

Avant de commencer, assurez-vous d'avoir un **ressource réservable**. Voir section [Rendre une ressource réservable](./resources.md#making-a-resource-bookable).

Sélectionnez un élément en saisissant son nom dans la barre de recherche.
<figure>
  <img src="/img/scheduler-select-item.webp" width='500' alt="Sélectionner un élément" />
  <figcaption>Sélectionnez un élément pour créer un événement.</figcaption>
</figure>

Vous pouvez maintenant glisser-déposer un emplacement, confirmer le "Titre" de l'événement et cliquer sur le bouton `Create event(s)`. Vous pouvez sélectionner plusieurs ressources pour créer plusieurs événements en même temps.
<figure>
  <img src="/img/scheduler-create-events.webp" width='500' alt="programmateur créer des événements modal" />
  <figcaption>Modal pour confirmer la création des événements.</figcaption>
</figure>

Une fois créé, vous pourrez voir une liste de vos réservations planifiées dans la page principale.
<figure>
  <img src="/img/scheduled-bookings.webp" width='500' alt="réservations planifiées dans le tableau de bord" />
  <figcaption>Réservations planifiées dans le tableau de bord.</figcaption>
</figure>

## Événements

Sur la page du planificateur, les éléments répertoriés sont appelés événements. Cliquer sur un emplacement existant affiche une fenêtre modale avec différentes informations :
<figure>
  <img src="/img/scheduler-event.webp" width="300" alt="événements du calendrier" />
  <figcaption>Événements dans le calendrier.</figcaption>
</figure>

<figure>
  <img src="/img/scheduler-event-view.webp" width="700" alt="vue modale d'un événement" />
  <figcaption>Voir un événement.</figcaption>
</figure>

La première ligne indique le titre (ou commentaire) de l'événement. Elle est définie par l'utilisateur lors de la création ou de la modification de l'événement.

Voici la date de l'événement, le créneau horaire et la durée en minutes.

### Événements récurrents

Activez **Répéter** lors de la création d'une réservation, puis choisissez si elle répète chaque période, chaque autre période ou selon un intervalle personnalisé. Les réservations peuvent être répétées quotidiennement, hebdomadairement ou mensuellement. Les réservations hebdomadaires peuvent utiliser le jour de la réservation, deux jours par semaine, les jours de semaine ou une sélection personnalisée des jours de semaine. Une réservation récurrente peut prendre fin après un nombre choisi d'événements ou à une date choisie, avec jusqu'à 100 réservations sur une période allant jusqu'à 10 ans.

:::warning

Pour une répétition mensuelle avec une date de fin, le calendrier calcule la date suivante avant de vérifier si elle dépasse la date de fin. Une série qui commence et se termine le 31 janvier est donc refusée, car le 31 février n’existe pas. Pour éviter ce calcul après la dernière réservation, indiquez le nombre d’occurrences au lieu d’une date de fin. Chaque date de la série doit exister.
:::

Chaque événement est une réservation normale. Avant de créer ou modifier une récurrence, eLabFTW vérifie chaque occurrence pour les autorisations de ressources, les limites de réservation et les conflits. Si une occurrence est invalide, aucune de ses occurrences n'est modifiée.

### Associations

Vous pouvez lier le logement à une expérience ou une ressource. Commencez à taper dans la zone de texte "Rechercher" et sélectionnez l'entrée que vous souhaitez associer à cet événement.
<figure>
  <img src="/img/scheduler-bind-experiment.webp" width="700" alt="Relier une expérience à un événement." />
  <figcaption>Relier une expérience à l'événement.</figcaption>
</figure>

Vous pouvez alors afficher ou annuler le lien.
<figure>
  <img src="/img/scheduler-binded.webp" width="700" alt="Afficher ou délier" />
  <figcaption>Voir ou délier une expérience.</figcaption>
</figure>

### Modifier un événement

Cliquez sur le bouton `Edit` pour modifier un événement. Vous pouvez modifier son titre et ses heures de début/fin.

<figure>
  <img src="/img/scheduler-edit-event.webp" width="700" alt="Modifier un événement" />
  <figcaption>Modifier un événement.</figcaption>
</figure>

Dans la page Planificateur, vous pouvez mettre à jour un événement avec les actions suivantes :

- Glisser-déposer : déplacez l'événement à l'heure de début souhaitée.
- Faites glisser (à la fin) : déplacez uniquement l'heure de fin de l'événement.

<figure>
  <img src="/img/scheduler-event-actions.gif" alt="Modifier un événement" />
  <figcaption>Différentes actions sur un événement.</figcaption>
</figure>

### Annuler un événement

Cliquez sur le bouton `Cancel` pour annuler un événement.

<figure>
  <img src="/img/scheduler-delete-event.webp" width="700" alt="Supprimer un événement" />
  <figcaption>Supprimer un événement.</figcaption>
</figure>

Vous pouvez ajouter un message personnalisé pour informer les membres de l'équipe qui sont connectés à cet événement. Vous pouvez soit envoyer à **Membres de l'équipe** soit à une liste d'utilisateurs ayant réservé cette ressource dans une plage horaire spécifique.

:::tip

Lorsque vous modifiez ou supprimez une réservation récurrente, vous pouvez choisir si l'action s'applique :
- uniquement à cette réserve.
- à cette réserve et à toutes les réserves futures,
- ou à la récurrence complète.

**Le fait de faire glisser ou de redimensionner une réservation dans le calendrier ne modifie que cette occurrence et non la récurrence complète.**
:::

### Parcourir les événements

Vous pouvez utiliser les filtres pour réduire l'encombrement sur la vue du planificateur et rechercher des événements spécifiques.

<figure>
  <img src="/img/scheduler-filters-category.webp" alt="Filtrage par catégorie" />
  <figcaption>Filtrer par catégorie.</figcaption>
</figure>

<figure>
  <img src="/img/scheduler-filters-owner.webp" alt="Filtrage par propriétaire" />
  <figcaption>Filtrage par propriétaire.</figcaption>
</figure>

## Demandes de réservation

Certaines ressources réservables doivent être approuvées avant la confirmation de la réservation. L'approbation est configurée séparément pour chaque ressource en sélectionnant des approbateurs individuels dans son [paramètres de réservation](./resources.md#requiring-approval-for-bookings).

### Soumettre une demande de réservation

Lorsque vous réservez une ressource qui nécessite une approbation, votre réservation est créée avec le statut **En attente de validation** au lieu d'être approuvée immédiatement. L'événement en attente reste visible dans le calendrier et bloque le créneau horaire sélectionné.

<figure>
  <img src="/img/booking-pending-calendar.webp" alt="Réservation en attente dans le calendrier" />
  <figcaption>Fente réservée dans le calendrier.</figcaption>
</figure>

### Suivi ou annulation de vos demandes

L'onglet `My booking requests` répertorie vos propres demandes et leur statut d'approbation. Vous pouvez annuler une demande tant qu'elle est encore en attente. Une fois qu'un approbateur a pris une décision, son statut passe à **Approuvé** ou **Rejeté**.

<figure>
  <img src="/img/booking-my-requests.webp" alt="Mes demandes de réservation" />
  <figcaption>Mes demandes de réservation.</figcaption>
</figure>

Les demandes en attente dont l'heure de début est passée sont marquées comme étant en retard.

<figure>
  <img src="/img/booking-overdue.webp" alt="Réservations en retard" />
  <figcaption>Le statut de mes réservations.</figcaption>
</figure>

Si vous êtes un des approbateurs désignés de la ressource, votre propre réservation est approuvée immédiatement et ne nécessite pas la décision d'un autre approbateur.

:::tip

Pour les réservations soumises à approbation, vous ne pouvez pas modifier directement la ressource réservée ou les heures de début et de fin. Annulez la réservation et créez une autre demande si vous avez besoin d'une autre ressource ou d'un autre créneau horaire.
:::

### Vérifier les demandes de réservation

Les approbateurs désignés peuvent examiner les demandes depuis l'onglet `Pending approvals` de la page Planificateur :

1. Ouvrez le Planificateur et sélectionnez `Pending approvals`.
2. Trouvez la demande pour la ressource et le demandeur.
3. Choisissez `Approve` pour confirmer la réservation ou `Reject` pour la refuser. Vous pouvez ajouter un commentaire, par exemple pour expliquer un rejet.

<figure>
  <img src="/img/pending-approvals.webp" alt="Demandes à valider" />
  <figcaption>En attente d'approbation.</figcaption>
</figure>

:::info

Une décision sur un **Réservation récurrente** s'applique à tous les événements de cette demande qui sont encore en attente.
:::

### Notifications et piste d'audit

Lorsqu'une demande est soumise, les approbateurs reçoivent une notification indiquant qu'une réservation est en attente d'examen et le demandeur est informé que la réservation est en attente. Après une approbation ou un rejet, le demandeur et les approbateurs reçoivent une mise à jour du statut. Les notifications intégrées et la diffusion des e-mails suivent les préférences de notification de chaque utilisateur et la configuration des e-mails de l'instance.

Les décisions d'approbation enregistrent l'approbateur, la date et la décision. Un rejet peut inclure un commentaire explicatif.

:::note

La désactivation de l’approbation pour une ressource ne modifie pas les demandes déjà en attente. Les rapports incluent les réservations approuvées et celles qui ne nécessitaient aucune approbation. Ils excluent les demandes en attente et les demandes rejetées.
:::

Les préférences de notification peuvent être personnalisées depuis le panneau de contrôle de l’utilisateur, où les utilisateurs peuvent activer ou désactiver les notifications intégrées et les notifications par e-mail pour les demandes de réservation et les mises à jour de statut.

## Modification des autorisations

Lorsqu'une ressource est réservable, une nouvelle permission apparaît : "Peut-on réserver" :

<figure>
  <img src="/img/can-book-setting.webp" width='400' alt="peut réserver des paramètres" />
  <figcaption>Modifier les autorisations de réservation.</figcaption>
</figure>

Par défaut, il correspondra à l'autorisation `Visibility` de l'entrée, mais il peut être ajusté pour affiner qui a exactement accès à cette ressource pour la réserver.

## Archivage et suppression des ressources

Les ressources peuvent être archivées ou supprimées comme des expériences. Le comportement est exactement le même. Voir section [Archivage](./experiments.md#archival).
