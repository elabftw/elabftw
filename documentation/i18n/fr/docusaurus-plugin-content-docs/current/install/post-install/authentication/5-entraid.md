---
sidebar_position: 5
title: Microsoft Entra ID
---

# Configuration de Microsoft Entra ID

Microsoft Entra ID peut être utilisé avec eLabFTW. Nous pouvons configurer l'authentification SAML avec.

Note : cette documentation est un travail en cours. Les contributions seraient les bienvenues.

## Panneau Entra ID

### Créer une application

La première étape est **Enregistrer une application**.

Définissez le nom sur eLabFTW ou ce que vous préférez.

Sélectionnez les types de compte pris en charge et pour l'URI Redirection, ajoutez votre eLabFTW FQDN suivi de : `/index.php?acs`.

Cela devrait vous donner un App ID (GUID).

### Configuration SSO

Du registre du panneau de connexion basé sur SAML :

* Identifiant (ID d'entité): `spn:<appid-uuid>`
* URL de réponse : `https://<your-elabftw-fqdn>/index.php?acs`


### Ajouter des utilisateurs

Ajoutez des utilisateurs à l'application afin qu'ils puissent l'utiliser.

## Configuration eLabFTW

### Configuration de l’IdP

Obtenez l'URL XML de l'application à partir de Entra ID.

`https://login.microsoftonline.com/<uuid>/federationmetadata/2007-06/federationmetadata.xml?appid=<appid-uuid>`

Où `<uuid>` est l'UUID de l'organisation visible dans toutes les URL et `<appid-uuid>` est l'id de l'application.

Dans eLabFTW, sur le panneau Sysconfig, dans SAML, ajoutez cette URL et cliquez sur Actualiser pour créer l’IdP.

Modifiez l’IdP pour configurer les attributs comme ceci :

* Courriel: http://schemas.xmlsoap.org/ws/2005/05/identity/claims/name
* Prénom: http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname
* Nom de famille: http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname

(Supprimer les valeurs du nom et de l'identifiant interne de l'équipe)

### Configuration du SP (eLabFTW)

La valeur d'EntityId pour le SP devrait être : `spn:<appid-uuid>`. Assurez-vous qu'il est défini sur cet identifiant.
