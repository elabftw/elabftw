---
sidebar_position: 3
title: Ressources
---

# Ressources

Les ressources sont similaires aux expériences, mais servent un but différent : répertorier et organiser les *choses* utilisées dans les expériences.

La plupart des options de la ressource sont les mêmes que celles d'une entrée Expériment.
<figure>
  <img src="/img/resources-menu.webp" width="550" alt="Menu Ressources" />
  <figcaption>Menu déroulant Ressources.</figcaption>
</figure>

## Catégories de ressources {/* #resource-categories */}

Les catégories de ressources peuvent être définies au niveau de l'équipe depuis la page "Catégories de ressources" disponible dans le menu déroulant Ressources. Vous pouvez par exemple définir des catégories telles que :

* Anticorps
* Microscopes
* Plasmides
* Drogue
* Produits chimiques
* Matériel
* Projets

Une fois que vous avez des catégories de ressources (qui sont composées d'un nom et d'une couleur), vous pouvez créer un modèle de ressource avec cette catégorie affectée. Cela vous permet d'avoir plusieurs modèles de ressources pour une catégorie donnée.

Par exemple, dans la catégorie de ressources "Anticorps", vous pouvez vouloir un modèle de ressource pour "Anticorps primaire" et un pour "Anticorps secondaire". Il est également bon de garder une relation un-à-un entre les modèles de ressources et les catégories de ressources.

Les autorisations par défaut des ressources permettent à toute personne de l'équipe de les modifier, mais vous êtes libre de les configurer différemment de leur modèle.

## Importations

Consultez la section [Importation des données](../import-export.md#importing-data) pour savoir comment importer vos ressources à partir d'un fichier tableur ou via l’API.

## Liens
Une fois que vous avez vos ressources présentes, vous pouvez les mentionner dans vos expériences en tapant `#` et leur titre, et en sélectionnant l'autocomplétion proposée, ou utiliser directement le système de lien pour les relier à une expérience.
Voir section [Liens](./experiments.md#linked-resourcesexperiments).

De plus, les ressources peuvent être réservables, voir la section ci-dessous.


## Réservation des ressources

Il est possible d'utiliser le calendrier présent sur la page Planificateur pour réserver des ressources.
<figure>
  <img src="/img/scheduler.webp" width="550" alt="Page Planificateur" />
  <figcaption>Page du planificateur.</figcaption>
</figure>

### Rendre une ressource réservable {/* #making-a-resource-bookable */}

Les ressources ne sont pas réservables par défaut. Pour activer les réservations pour une ressource, ouvrez la page de la ressource et cliquez sur le bouton `Modify booking parameters` dans la barre d'outils.

<figure>
  <img src="/img/resource-activate-booking.webp" width="500" alt="activer les paramètres de réservation" />
  <figcaption>Barre d'outils : Modifier les paramètres de réservation.</figcaption>
</figure>

Une fois ce paramètre activé, cliquer sur ce même bouton vous redirigera vers le planificateur avec la ressource sélectionnée.
Si vous souhaitez modifier les paramètres plus tard, cliquez sur le menu en haut à droite avec trois points verticaux:

<figure>
  <img src="/img/modify-booking-menu.webp" width="300" alt="Modifier le menu de réservation" />
  <figcaption>Modifier le menu de réservation.</figcaption>
</figure>

Un modal avec différents paramètres s'ouvre :

<figure>
  <img src="/img/modify-booking-modal.webp" width="600" alt="modify-booking-modal" />
  <figcaption>Modifier la réservation modale.</figcaption>
</figure>

Une fois que tout est défini, les utilisateurs peuvent cliquer sur le bouton `Book item` dans la barre d'outils ou le sélectionner dans la page Planificateur et cliquer sur le calendrier pour faire glisser un emplacement de réservation.
<figure>
  <img src="/img/book-item-button.webp" width='300' alt="book-item-button" />
  <figcaption>Bouton Réservation.</figcaption>
</figure>

La page du planificateur se charge avec l'élément sélectionné :
<figure>
  <img src="/img/scheduler-selected-item.webp" width='300' alt="Scheduler élément sélectionné" />
  <figcaption>Élément sélectionné dans la page du planificateur.</figcaption>
</figure>

<figure>
  <img src="/img/create-event-with-recurring.webp" width='650' alt="Créer un événement avec" />
  <figcaption>Créez un événement avec des réservations récurrentes.</figcaption>
</figure>

Vous pouvez maintenant passer à la section [Planificateur](./scheduler.md) pour voir comment travailler avec vos événements.

### Exiger l'approbation pour les réservations {/* #requiring-approval-for-bookings */}

Dans le modal `Modify booking parameters`, vous pouvez activer `Require approval for bookings` et sélectionner un ou plusieurs approbateurs. Les approbateurs peuvent être n'importe quel utilisateur de l'instance, même d'une autre équipe : commencez à taper un nom ou un email pour les rechercher.

Lorsque l'approbation est requise :

- une nouvelle réservation est créée comme une demande en attente et les approbateurs reçoivent une notification. Les approbateurs eux-mêmes peuvent réserver sans approbation;
- une requête en attente occupe déjà son créneau horaire, donc les autres utilisateurs ne peuvent pas la réserver, même si des créneaux se chevauchant sont autorisés;
- Les approbateurs examinent les demandes dans l'onglet `Pending approvals` de la page Planificateur, où ils peuvent les approuver ou les rejeter, éventuellement avec une raison. Une décision sur une réservation récurrente s'applique à tous ses événements en attente.
- les utilisateurs suivent leurs demandes dans l'onglet `My booking requests`, où ils peuvent annuler une demande en attente;
- les dates et les ressources d’une réservation contrôlée par approbation ne peuvent pas être modifiées, annulez-la et réservez à nouveau;
- Seules les réservations approuvées (et les réservations qui ne nécessitent pas d'approbation) apparaissent dans les rapports de réservation.

Les administrateurs d'équipe n'ont pas le droit d'approuver les réservations à moins qu'ils ne soient sélectionnés comme approbateurs. Désactiver l'approbation ultérieurement ne modifie pas les demandes en attente.

## Autoriser la commande d’une ressource

Les ressources ne sont pas disponibles par défaut. Pour activer l'approvisionnement pour une ressource, vous devez configurer ses paramètres d'approvisionnement.

Ouvrez la ressource que vous souhaitez rendre disponible et cliquez sur le bouton Modifier les paramètres d'approvisionnement dans la barre d'outils.

<figure>
  <img src="/img/resources-make-procurable.webp" width="650" alt="Rendre une ressource accessible" />
  <figcaption>Rendre une ressource disponible.</figcaption>
</figure>

Dans la boîte de dialogue qui s'ouvre, activez l'option Achat et configurez les paramètres d'achat disponibles selon les besoins. Une fois sauvegardée, la ressource sera disponible dans le système d'approvisionnement.

Une fois l'achat activé, cliquez sur le même bouton pour ouvrir le mode achat, vous permettant de passer une commande pour l'article.

<figure>
  <img src="/img/resources-proc-request.webp" width="450" alt="Passer une commande" />
  <figcaption>Passez une commande pour votre article.</figcaption>
</figure>

Après la soumission d'une commande, un message de confirmation est affiché sur la page des ressources pour informer le demandeur que la demande d'achat a été enregistrée.

<figure>
    <img src="/img/resources-proc-made.webp" width="900" alt="Message de confirmation de demande d'achat" />
    <figcaption>Un message de confirmation est affiché après avoir placé une demande d'achat.</figcaption>
</figure>

Les demandes d'approvisionnement peuvent ensuite être gérées depuis la page Équipe sous l'onglet **Commandes**, où les membres de l'équipe peuvent examiner les demandes en attente, suivre les quantités et mettre à jour leur statut.

<figure>
    <img src="/img/resources-proc-team-page.webp" width="900" alt="Gestion des demandes d'achat" />
    <figcaption>Gérer les demandes d'approvisionnement depuis la page Équipe.</figcaption>
</figure>

<figure>
    <img src="/img/resources-proc-change-state.webp" width="300" alt="Changement de l'état des achats" />
    <figcaption>Modifier l'état de la demande d'achat.</figcaption>
</figure>
