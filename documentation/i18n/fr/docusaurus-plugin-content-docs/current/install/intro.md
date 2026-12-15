---
sidebar_position: 1
title: Introduction
---

eLabFTW est un cahier de laboratoire électronique (ELN) accessible depuis un navigateur. Vous pouvez l’héberger vous-même pour votre équipe ou votre établissement.

Ce guide présente les modes de déploiement pris en charge et vous accompagne jusqu’au démarrage de votre instance.

:::note
Ce guide concerne les installations sur vos propres serveurs. Pour les offres d’hébergement (SaaS), consultez le [site de Deltablot](https://www.deltablot.com/elabftw/).
:::

## Plateformes prises en charge

En production, eLabFTW est pris en charge **uniquement sous GNU/Linux** et **uniquement dans des conteneurs**.

## Ce que vous allez installer

Une installation classique comprend les éléments suivants.

- Un **conteneur pour l’application web** qui exécute eLabFTW avec nginx et php-fpm
- Un **serveur de base de données MySQL**
- Un espace de stockage persistant pour les données de l’application et les fichiers joints

Passez à la section **Prérequis** pour préparer votre système.
