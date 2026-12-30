---
sidebar_position: 3
title: Authentification SAML
---

# Authentification SAML

Cette page décrit les étapes nécessaires pour configurer l'authentification SAML2 sur eLabFTW avec un fournisseur d'identité (IdP). En conséquence, cette section est destinée aux utilisateurs qui sont déjà familiers avec le processus de configuration et d'exécution d'une instance d’eLabFTW et les bases de l'authentification SAML2.

## Configurer le fournisseur de services

Le fournisseur de services (SP) est votre instance eLabFTW. Tout d'abord, dirigez-vous vers le panneau Sysadmin et cliquez sur l'onglet SAML.

* Mode de débogage : Défini sur "Oui". Nous voulons imprimer des erreurs lors de la configuration initiale. Une fois que tout fonctionne, changez ce réglage en "Non"
* Mode strict : défini sur "Oui". Sinon le mécanisme n'est pas sécurisé
* URL de base : il s'agit de l'URL de base de votre instance SP, _i.e._, l'URL accessible au public de votre instance eLabFTW. Exemple : https://elabftw.example.edu
* EntityId : identique à l'URL de base dans la plupart des cas.
* NameIDFormat : correspond au NameIDFormat pris en charge de l’IdP, eLabFTW ne l'utilise pas mais doit être spécifié la plupart du temps. Exemples de valeurs :

  - urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress [par défaut]
  - urn:oasis:names:tc:SAML:2.0:nameid-format:persistent
  - urn:oasis:names:tc:SAML:2.0:nameid-format:transient
  - urn:oasis:names:tc:SAML:1.1:nameid-format:unspecified

* x509 certificat : Générer un certificat auto-signé et l'exporter dans PEM
* Clé privée : la clé privée correspondant au certificat
* Certificat x509 : utilisé lorsque le certificat x509 arrive à échéance. Peut être défini sur un nouveau certificat à publier dans les métadonnées.

Pour générer un certificat, vous pouvez utiliser cette commande :

~~~bash
openssl req -newkey rsa:2048 -nodes -keyout private.key -x509 -days 9999 -out cert.crt
~~~

Utilisez le contenu des fichiers `private.key` et `cert.crt`.

## Configurer le fournisseur d'identité

### Option A : utiliser un fichier XML (recommandé)

Nous vous recommandons d'utiliser un fichier XML source pour ingérer des informations IdP dans eLabFTW. De cette façon, les informations seront automatiquement actualisées. Il est également beaucoup plus simple à configurer, car toutes les métadonnées seront remplies automatiquement.


<figure>
  <img src="/img/saml-idp-from-url.webp" alt="SAML IdP à partir de XML URL" />
  <figcaption>Utilisez une URL pointant vers des métadonnées XML pour les IdP.</figcaption>
</figure>

Entrez l'URL dans le champ de saisie, cliquez sur le bouton Enregistrer, puis cliquez sur le bouton Actualiser pour que le contenu soit traité et les IdP sont ajoutés dans la base de données eLabFTW. Les IdP seront désactivés par défaut. Vous devrez donc les activer manuellement.

#### Exemples d'URL de métadonnées :

Voici quelques URL de liste de métadonnées IdP que vous pourriez utiliser dans votre institution :

* France: Fédération des renatiers, utilisation: https://metadata.federation.renater.fr/renater/main/main-idps-renater-metadata.xml.
* Allemagne: DFN AAI federation: https://www.aai.dfn.de/metadata/dfn-aai-idp-metadata.xml
* Portugal: RCTSaai exporté vers eduGAIN: https://registry.rctsaai.pt/rr/signedmetadata/federation/edugain/metadata.xml
* Microsoft Entra ID, l'URL ressemblera à ceci: https://login.microsoftonline.com/183ad437-6002-47ad-8886-c5185ce9be1a/federationmetadata/2007-06/federationmetadata.xml
* Italia: Fédération IDEM: https://md.idem.garr.it/metadata/idem-metadata-sha256.xml
* Pays-Bas : SurfConext : https://metadata.surfconext.nl/idps-metadata.xml
* Suisse: SwithAAI: https://metadata.aai.switch.ch/metadata.switchaai+idp.xml
* Suède: SWAMID: https://mds.swamid.se/md/swamid-idp.xml

### Option B : ajouter des IdP manuellement

Cliquez sur le bouton "Ajouter un nouveau IDP", donnez-lui un nom et un entityId et configurez les attributs.

Ensuite, dans la liste IdP, ajoutez un ou plusieurs certificats et un ou plusieurs points de terminaison.

#### Attributs pour l’IdP

Nous devons spécifier où rechercher les attributs envoyés dans la réponse pour le courrier électronique, l'équipe et le nom de l'utilisateur. Vous pouvez utiliser le nom amical ou le nom du tableau ci-dessous.
Notez que cela dépendra de votre IdP. Vous pouvez utiliser le plugin SAML Tracer (voir ci-dessous) pour voir la réponse. Cela vous aidera à déterminer les champs que vous souhaitez utiliser.

| Attribut | FriendlyName | Nom | Requis |
| --- | --- | --- | --- |
| Courriel | mail | urn:oid:0.9.2342.19200300.100.1.3 | Oui |
| Prénom | givenName | urn:oid:2.5.4.42 | Non |
| Nom | sn | urn:oid:2.5.4.4 | Non |
| Userid (ID interne) | uid | urn:oid:0.9.2342.19200300.100.1.1 | Non |


Si vous ne pouvez pas avoir d'informations sur l'équipe ou si vous ne souhaitez pas l'utiliser, assurez-vous que le paramètre "Laissez l'utilisateur sélectionner une équipe" est défini lors de la création de l'utilisateur lors de la première connexion.

Notez que le fichier metadata.xml (accessible à `/metadata.php`) contiendra une section informant l’IdP des attributs demandés.

## À propos du Userid / Internal ID

Si vous configurez le paramètre `uid` (ID utilisateur/interne) pour un IdP, la valeur sera lue à partir de l'assertion SAML et :

- pour la création d'utilisateur à la volée, le champ `orgid` (ID d'organisation) de l'utilisateur contiendra la valeur de l'attribut `uid`
- pour un utilisateur existant, si l’IdP transmet une valeur non nulle pour `uid`, celle-ci remplace son `orgid` à la connexion, même si son adresse e-mail correspond déjà à celle du compte.

Si vous activez "Retour à l'identifiant interne si un utilisateur existant ne peut pas être associé à un email", alors le `uid` sera utilisé pour essayer de faire correspondre un utilisateur existant si, lors de la connexion, la correspondance ne pouvait pas être faite sur le champ `email` (utilisateur changé email par exemple). Vous pouvez ensuite choisir d'activer "Si l'utilisateur est associé à un identifiant interne, mettez à jour le courrier électronique envoyé par IdP?" afin que le courrier électronique envoyé par l’IdP soit mis à jour dans la base de données locale.

## Désactiver le login/enregistrement local

Dans l’onglet **Authentification locale** du panneau Sysadmin, vous pouvez désactiver la connexion locale pour imposer l’authentification SAML. Vous pouvez aussi désactiver la création de comptes locaux.

## Comment ça marche ?

Lorsqu'un utilisateur se connecte au IdP, l'application recherche un compte existant avec son adresse e-mail. Si cette adresse e-mail n'est pas trouvée, un nouveau profil utilisateur est créé dans le système. Si l'équipe de l'utilisateur n'existe pas, une nouvelle équipe est créée automatiquement.

Vous pouvez configurer ces comportements depuis le panneau Sysconfig.


## Renouvellement des certificats

### Que faire lorsque l’IdP change de certificat

Si l’IdP a une URL Source, ce qui signifie qu'il a été ajouté à partir d'un fichier XML, le renouvellement devrait se faire sans problème, surtout si l’IdP commence à annoncer le nouveau certificat avant de l'utiliser au moins 24 heures avant le changement.

Sinon, vous pouvez ajouter le nouveau certificat manuellement en modifiant l’IdP correspondant. Vous pouvez choisir de garder l'ancien certificat si il est encore utilisé ou de le supprimer si vous savez qu'il n'est plus utilisé.

### Modification du certificat du fournisseur de services (SP)

Dans l'onglet SAML du panneau Sysconfig, dans la section "Fournisseur de services", modifiez "x509 Certificat au format PEM" et "x509 Clé privée du certificat". Assurez-vous que vos IdP sont au courant du changement. Si les IdP consomment les métadonnées SP, ajoutez le nouveau certificat dans la section spécifique de basculement afin qu'ils aient une chance de mettre à jour leurs métadonnées. Ensuite, définissez-le dans la section principale x509 avec la clé privée correspondante pour commencer à l'utiliser.

## Débogage

La configuration SAML peut être délicate. Je vous recommande d'utiliser le module complémentaire SAML-tracer pour voir les demandes et être en mesure de vérifier ce qui est envoyé et reçu.

* [lien vers addon pour Firefox](https://addons.mozilla.org/en-US/firefox/addon/saml-tracer/)
* [lien vers addon pour Chrome](https://chrome.google.com/webstore/detail/saml-tracer/mpdajninpobndbfcldcmbpnnbhibjmch?hl=en)

En regardant les journaux PHP sera également utile pour obtenir le message d'erreur complet.
