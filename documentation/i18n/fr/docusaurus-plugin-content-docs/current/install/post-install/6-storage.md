---
sidebar_position: 6
title: Stockage
---

# Stockage

Pour stocker les fichiers téléchargés, vous avez plusieurs options:

## Option A : bind-mount sur l'hôte

C’est la solution la plus simple et la plus simple : le stockage local. Si vous utilisez le `elabftw.yml` fourni, vous utilisez déjà cette option. Les fichiers téléchargés seront enregistrés dans le conteneur vers `/elabftw/uploads` et ce dossier est monté sur l'hôte (via la section Volume du fichier de configuration) vers `/var/elabftw/web`. Cela signifie que par défaut, les fichiers téléchargés par l'utilisateur apparaîtront dans ce répertoire dans l'hôte.

## Option B : montage sur un point de montage NFS

Similaire à l'option A, sauf que le chemin d'accès hôte est en fait un dossier monté sur NFS. Assurez-vous de démarrer le démon NFS avant le service conteneur (utilisez les instructions `After=` dans le fichier unité systemd).

## Option C : utilisation du stockage objet (S3)

Dans l'onglet Chargements du panneau Sysconfig, sélectionnez **S3 Bucket** et entrez les informations nécessaires. Les clés d'accès et les clés secrètes sont fournies comme secrets d'environnement au conteneur (`ELAB_AWS_ACCESS_KEY` et `ELAB_AWS_SECRET_KEY`).
