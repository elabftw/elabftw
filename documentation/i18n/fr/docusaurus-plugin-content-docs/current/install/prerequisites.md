---
sidebar_position: 2
title: Prérequis
---

Avant d’installer eLabFTW, vérifiez que votre environnement répond aux exigences ci-dessous. Vous devez savoir administrer un serveur en ligne de commande, appliquer les mises à jour, configurer les sauvegardes et sécuriser le système d’exploitation hôte.

## Plateforme

- **Système d'exploitation GNU/Linux 64 bits**

## Spécifications matérielles

eLabFTW peut fonctionner correctement sur du matériel modeste. Cela dépend vraiment si vous visez à soutenir 6 utilisateurs ou 6.000.

### Minimal

- 2 Go de RAM
- 1 CPU avec au moins 2 cœurs
- Un peu d'espace disque pour les fichiers téléchargés
- un conteneur MySQL fonctionnant avec eLabFTW sur la même machine virtuelle

### Recommandé pour les petites instances

- 4 Go de RAM
- 1 CPU avec au moins 4 cœurs
- Un peu d'espace disque pour les fichiers téléchargés
- un conteneur MySQL fonctionnant avec eLabFTW sur la même machine virtuelle

### Recommandé pour les grandes instances

- Répartiteur de charge
- Deux nœuds disposant chacun de 8 Go de RAM et d’au moins 4 cœurs
- Stockage S3 ou NFS pour les fichiers joints
- Redis pour les sessions utilisateur
- cluster MySQL

## Dépendances requises

### Moteur de conteneurs

- **Docker** (recommandé pour la plupart des configurations)
- **Podman** (recommandé sur les hôtes de la famille <abbr title='Red Hat Entreprise Linux'>RHEL</abbr>)
- **Kubernetes (k8s)** (recommandé pour les déploiements importants ou gérés)
- Tout autre moteur <abbr title='Open Container Initiative'>OCI</abbr> compatible

Ce guide utilise Docker avec le plugin Compose, la méthode la plus simple pour déployer eLabFTW.

:::warning
Sur Ubuntu, **Docker installé via Snap est connu pour causer des problèmes**; préférez une méthode d'installation non-snap.
:::

### Fortement recommandé (surtout si vous utilisez `elabctl`)

- `curl` (récupérer les fichiers depuis la ligne de commande ; probablement déjà installé)
- **[Plugin Docker Compose](https://docs.docker.com/compose/)** (requis par `elabctl` ; n'utilisez pas l'outil/paquet `docker-compose`)
- `borgbackup` (requis si vous prévoyez d'utiliser `elabctl backup` ; pas nécessaire juste pour installer)

## Remarque importante sur la base de données

- La configuration par défaut inclut déjà un conteneur **MySQL**. En général, vous **n’avez donc pas à installer** de paquet tel que `mysql-server` sur l’hôte.
- Si vous utilisez un service de base de données existant au lieu du conteneur fourni, il doit s'agir de **MySQL (pas MariaDB)**.

Lorsque vous êtes prêt, passez à la section **Installation**.
