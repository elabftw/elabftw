---
sidebar_position: 7
title: Inventaire
---
# Inventaire

## Introduction
eLabFTW vous permet de définir les emplacements des stocks depuis la page Inventaire (disponible depuis le menu principal Outils), puis de créer des conteneurs dans ces emplacements.

<figure>
  <img src="/img/inventory.png" alt="inventaire" />
  <figcaption>Page d'inventaire.</figcaption>
</figure>

## Premiers pas

Commencez par créer des éléments racine en cliquant sur le bouton "Ajouter un élément racine" sur la droite. Les éléments racines doivent être des bâtiments par exemple. Ils ne peuvent pas tenir les conteneurs directement, seuls leurs enfants peuvent. Vous pouvez avoir un nombre arbitraire d'éléments racines, d'enfants et d'emplacements.

Ajoutez des enfants aux éléments racines créés. C'est là que les conteneurs seront définis.

## Ajout de conteneurs

Depuis une entrée Expérimentation ou Ressources, accédez à la section "Conteneurs" et cliquez sur "Ajouter un conteneur".

<figure>
  <img src="/img/add-container.png" alt="add-container" />
  <figcaption>Ajouter le conteneur.</figcaption>
</figure>

Une fenêtre modale s'ouvre à partir de laquelle vous pouvez ajuster la quantité et l'unité stockées, éventuellement avec un multiplicateur - par exemple si vous avez besoin de stocker 3 jerrycans de 5L.

<figure>
  <img src="/img/add-container-1.png" alt="add-container-1" />
  <figcaption>Ajouter une fenêtre modale.</figcaption>
</figure>

Naviguez jusqu'à l'emplacement physique où le conteneur doit être stocké et cliquez sur "Store in ..."

## Exportation des données

Dans la page Inventaire, cliquez sur le bouton "Exporter" dans le coin supérieur droit pour générer un fichier CSV avec une liste des conteneurs stockés par l'équipe actuelle.

En tant que Sysadmin, vous pouvez faire la même chose depuis la page Sysconfig avec le bouton "Obtenir un rapport d'inventaire" et obtenir la liste complète, indépendamment de l'accès en lecture.
