---
sidebar_position: 6
title: Paramètres
---

# Paramètres

La page Paramètres est l'endroit où vous pouvez ajuster les préférences pour votre compte. Vous pouvez y accéder en sélectionnant "Paramètres" dans le menu supérieur droit.

## Onglet général
Vous pouvez sélectionner une langue, ajuster les paramètres d'affichage, modifier les raccourcis clavier, modifier les paramètres PDF, sélectionner un éditeur de texte différent et définir les paramètres d'autorisation par défaut.

## Onglet Compte
Cette page vous permet de modifier votre email/mot de passe, activer l'authentification multifacteur et changer votre nom ou ajouter votre [ORCID](https://orcid.org/) si vous en avez un.

## Qu'est-ce que l'authentification à deux facteurs?
L'authentification multifacteur, MFA (ou 2FA) est un mécanisme pour protéger davantage votre compte. Après vous être connecté avec votre mot de passe, vous devrez entrer un code à 6 chiffres qui change toutes les 30 secondes. Ce code sera affiché par une application spéciale sur votre téléphone portable. Si vous n'avez jamais utilisé un tel mécanisme, vous devez d'abord installer une application 2FA sur votre téléphone.

* Pour les téléphones Android, l'application recommandée est [Aegis](https://getaegis.app/) (Open Source).
* Pour iPhone, vous pouvez utiliser [Authy](https://authy.com/download/) (Propriétaire mais avec de bonnes fonctionnalités).

Si vous avez déjà une application 2FA, eLabFTW peut fonctionner avec elle : vous n'avez pas besoin d'installer une autre application.

Une fois l’application installée, choisissez « Oui » à la question « Utiliser l’authentification à deux facteurs ? » dans eLabFTW, puis cliquez sur Enregistrer. Scannez le code QR avec l’application de votre téléphone et saisissez le code qu’elle affiche. L’authentification à deux facteurs est maintenant activée.

**Note** : il est fortement recommandé d'activer la 2FA partout où vous le pouvez.

## Onglet Clés API
Cet onglet permet de créer une clé API pour accéder à votre compte depuis un programme via l’API REST. Protégez-la comme vos identifiants de connexion. Consultez la [documentation de l’API](../api.md).
