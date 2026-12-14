---
sidebar_position: 4
title: Authentification LDAP
---

# Authentification LDAP

Cette page décrit la configuration de l'authentification LDAP pour une instance eLabFTW.

Il est possible de configurer votre instance LDAP pour authentifier les utilisateurs via un service LDAP. Différents réglages sont possibles pour s'adapter aux différents cas des serveurs LDAP.

## Comment eLabFTW interroge les serveurs LDAP ?

Le schéma général pour chaque requête avec les options définies dans le menu sysadmin ressemble à ceci :

1. Se connecter au serveur LDAP (-> TLS?, hôte, port)
2. Connectez-vous avec votre nom d'utilisateur et mot de passe ou anonymement (-> nom d'utilisateur et mot de passe).
3. Rechercher des utilisateurs dans une certaine région du répertoire mondial LDAP (-> DN de base) et extraire certaines propriétés/champs (-> attribut de filtre, nom de l'équipe, email, prénom, nom)
4. Unbind (déconnexion)

Pour que cela fonctionne, eLabFTW a besoin d'informations de votre part. C'est ce que les options de configuration LDAP documentées dans la section suivante sont.

## Paramètres Sysadmin LDAP

Les paramètres LDAP se trouvent sur l'onglet LDAP du panneau Sysconfig.

### Activer la connexion LDAP

Ceci est votre commutateur ON/OFF général pour basculer l'authentification LDAP depuis la page de connexion. Notez que si vous laissez une connexion locale disponible, un bouton radio permettra aux utilisateurs de sélectionner une connexion locale/ldap et ldap sera sélectionné par défaut. Généralement, vous voudrez désactiver la connexion locale une fois que la connexion LDAP est opérationnelle (voir la configuration de la connexion locale dans le premier onglet du panneau sysconfig).

### Protocole LDAP

Ce paramètre vous permet de remplacer le schéma (`ldap` ou `ldaps`) utilisé lors de la connexion. En effet, différentes mises en œuvre LDAP nécessiteront un protocole différent en fonction de l'utilisation de TLS / StartTLS et du port. Ce paramètre est présent pour nous assurer que nous pouvons couvrir tous les cas.

### Hôte LDAP

Entrez le nom de domaine ou l'adresse IP du serveur LDAP.
Indiquez **uniquement** le nom d’hôte, sans protocole ni port. Pour `ldaps://my.ldap.server:636`, saisissez `my.ldap.server`.
Pour sélectionner le protocole et le port, utilisez les options dédiées "Port LDAP" et "Utiliser TLS".

### Port LDAP

Le port sur lequel le serveur LDAP écoute, `389` par défaut.
Utilisez le port `636` pour les LDAPS ou tout port personnalisé que vous avez configuré.

### DN de base LDAP

C'est le "Nom distingué" pour la recherche, *i.e.* dans quelle partie de l'arbre LDAP (global) vous voulez trouver les utilisateurs.
C'est probablement quelque chose comme `dc=example,dc=org`, mais pourrait également inclure des "Unités organisationnelles", donc quelque chose comme `ou=myinstitute,dc=example,dc=org`.
Il est important de noter que c'est quelque chose de complètement différent du nom d'utilisateur LDAP, même si la notation peut être similaire.

### Nom d’utilisateur LDAP

Il s'agit du nom d'utilisateur ou DN qui se connecte au serveur LDAP.
Exemples : `myuser` ou `cn=AnAdminOf,ou=MyUnit,dc=example,dc=org`.
L'utilisateur doit avoir la permission d'interroger les autres utilisateurs.

### Mot de passe LDAP

Ce mot de passe est nécessaire pour l'authentification sur le serveur LDAP avec le nom d'utilisateur spécifié ci-dessus.

### Utiliser TLS

Sélectionnez ceci si vous utilisez LDAPS (= LDAP avec TLS).

### Attribut LDAP à utiliser pour identifier l’utilisateur

C'est l'attribut "filter" du dessus.
Les choix courants incluent `cn`, `uid` et le `mail`.
Il s'agit du champ LDAP qui contient les informations que vous souhaitez que les utilisateurs entrent dans le champ "connexion" sur la page de démarrage.

### Quel attribut rechercher pour le nom de l’équipe

Le serveur LDAP répondra avec les informations associées à l'utilisateur essayant de s'authentifier.
Quel champ sera utilisé pour déterminer l'équipe dans laquelle créer l'utilisateur ?

### Créer une équipe envoyée par le serveur si elle n’existe pas déjà

Si l'équipe trouvée n'existe pas déjà, voulez-vous en créer un ?

### Si aucun attribut d’équipe n’est trouvé, à quelle équipe l'utilisateur est-il affecté ?

Utilisez cette option pour ajouter des utilisateurs à cette équipe par défaut.
Utile si le serveur LDAP ne répond pas avec un attribut team qui peut être utilisé pour eLabFTW.

### Quel attribut rechercher...

Les trois derniers champs sont à spécifier les champs à rechercher pour l'email utilisateur, prénom et nom.

.. note:

    Si vous rencontrez des difficultés, assurez-vous d'obtenir un message de journal utile avant d'ouvrir un problème, :doc:`see debug documentation <debug>`.


## Utiliser un fichier de certificat personnalisé

Lors de l'authentification avec un serveur LDAPS, un fichier certfile personnalisé peut être nécessaire.
Il peut être facilement ajouté en modifiant la partie web/volumes de `elabftw.yml` comme suit :

~~~yaml
services:
  web:
    ...
    volumes:
      ...
      - /path/to/eLabFTW/certpath:/custom_certs
      - /path/to/eLabFTW/openldap/ldap.conf:/etc/openldap/ldap.conf.tpl:ro
  ...
...
~~~

Ne montez pas tout le répertoire `/etc/openldap` car cela cacherait les fichiers de configuration fournis par l'image conteneur.

Ensuite, ajoutez votre fichier de certificat personnalisé à `/path/to/eLabFTW/certpath` et à `/path/to/eLabFTW/openldap/` ajoutez un nouveau fichier `ldap.conf` avec le contenu

~~~bash
TLS_CACERT /custom_certs/<certname>.pem
TLS_REQCERT hard
~~~

où vous remplacez `<certname>` par le nom du fichier cert pour l'authentification contre le serveur LDAP.
Cela informe `openldap` du fichier de certificat et lui demande de toujours exiger un certificat valide des serveurs.

Après avoir (re)démarré avec `elabctl restart`, le serveur LDAP devrait maintenant être accessible depuis le conteneur.
Vous pouvez vérifier cela en recherchant un utilisateur connu (comme vous?)

~~~bash
docker exec elabftw bash -c "apk add openldap openldap-back-mdb openldap-clients && \
  ldapsearch -v -LLL \
    -H 'ldaps://<LDAP Host>' \
    -b '<LDAP Base DN>' \
    -D '<LDAP Username>' \
    -W \
    '<filter>'"
~~~

où vous pourriez avoir besoin d'utiliser `sudo docker` si vous n'êtes pas `root`.
Assurez-vous de remplacer les champs `<...>` par vos valeurs.
La commande ci-dessus installe les paquets `openldap` nécessaires dans le conteneur `elabftw` en utilisant le gestionnaire de paquets `apk` d'Alpine Linux et lance ensuite une requête de recherche ldap.
`<filter>` peut être par example `cn=MyOwnName`, ou `uid=5`.
Si vous essayez de vous connecter à un serveur LDAP qui écoute sur un port autre que 636, spécifiez-le comme `-H 'ldaps://<host>:<port>'`.

Pour plus d'informations sur la commande `ldapsearch`,

~~~bash
docker exec elabftw ldapsearch --help
~~~

après avoir installé les paquets `openldap`.
