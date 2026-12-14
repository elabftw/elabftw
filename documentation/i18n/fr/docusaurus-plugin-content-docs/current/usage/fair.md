---
sidebar_position: 12
title: FAIR
---

# Aspects FAIR

FAIR signifie Findable, Accessible, Interopérable et Réutilisable. Ce terme s'applique aux données de recherche et un ELN tel que eLabFTW peut vous aider à rendre vos données de recherche plus FAIR.

## Identifiants persistants dans eLabFTW

### elabid

Il s'agit d'un identifiant immuable généré pour chaque expérience ou ressource et ressemble à ceci :

`20260612-8d5f3a5b81a395c113f954d33d5a7d4da30a7bc9`

Il commence par la date de création suivie d'une chaîne aléatoire de caractères.


### ORCID

ORCID ([site Web](https://orcid.org/)) sont des identifiants pour les chercheurs. Il est possible de paramétrer votre ORCID depuis votre profil :

- Allez sur la page Paramètres
- Allez sur l'onglet Compte
- Réglez votre ORCID

#### Attribution automatique ORCID

Depuis la version 5.6 il est possible de définir un attribut au niveau IdP afin que ORCID puisse être renseigné à partir de la réponse SAML. Par exemple, définissez `eduPersonOrcid` ou `1.3.6.1.4.1.5923.1.1.1.16` dans les attributs IdP, de sorte que les comptes utilisateurs reçoivent un ORCID directement lors de la connexion s'il est envoyé par l’IdP.

### ROR

ROR ([site Web](https://ror.org/)) sont des identifiants pour les organisations. Il est possible de définir des associations ROR à trois niveaux différents :

- Niveau de la procédure
- Niveau équipe
- Niveau utilisateur

En tant que Sysadmin, vous pouvez ajouter des ROR à partir de la page Sysconfig. Ces règles s'appliqueront ensuite à tous les utilisateurs de l'instance.

En tant qu'administrateur d'équipe, vous pouvez ajouter des ROR depuis le panneau Administrateur. Ces règles s’appliqueront ensuite à tous les membres de votre équipe.

En tant qu'utilisateur, vous pouvez ajouter des ROR depuis votre page de profil.

Les ROR sont exportés en `.eln` exports et également visibles en PDF exports.

![Interface d'association ROR](/img/fair-ror.webp)

### ELN

Le format de fichier `.eln` basé sur **RO-Crate** vous permet d'exporter et d'importer des données vers et depuis votre instance eLabFTW. Voir [Importer/Exporter la page](../usage/import-export.md).
