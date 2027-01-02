---
sidebar_position: 9
title: Traçabilité et auditabilité
---

# Traçabilité et auditabilité

eLabFTW comporte plusieurs mécanismes pour suivre les changements de manière vérifiable.

## Horodatage

L'horodatage d'une entrée vous permet de créer une preuve juridique solide que ces données étaient présentes à ce moment.

### Horodatage par un tiers de confiance {/* #trusted-timestamps */}

Ce mécanisme d'horodatage est le protocole standardisé défini par la RFC 3161. Voici comment cela fonctionne :

1. nous générons d'abord une exportation JSON de l'entité, contenant toutes les données pertinentes pour cette entrée
2. nous le passons à travers une fonction de hachage cryptographique pour obtenir son empreinte digitale
3. nous demandons un jeton d'horodatage auprès de la Time Stamping Authority (TSA)
4. nous stockons le fichier JSON avec le jeton dans une archive ZIP immuable (visible si vous affichez les pièces jointes archivées d'une entrée horodatée)

Un TSA est un service d'horodatage fiable qui sera utilisé pour demander un jeton. Plusieurs TSA sont déjà configurés dans eLabFTW :

- DFN.de (service académique gratuit, TSA par défaut)
- Universign (eIDAS qualifié, service payant)
- Digicert (gratuit)
- Sectigo (gratuit)
- GlobalSign (gratuit)
- Preuve (eIDAS qualifié, nécessite un compte)
- SciMatic Proof (pas RFC 3161, pas eIDAS qualifié, nécessite un compte, voir [Reçus SciMatic Proof](#scimatic-proof-receipts))
- Personnalisé : vous pouvez définir votre propre service si nécessaire

Lorsque vous cliquez sur ce bouton, une archive d'horodatage est créée. Il s'agit d'un instantané signé et juridiquement contraignant de l'entrée stockée aux côtés des fichiers joints dans une archive immuable. L'horodatage d'une entrée implique la génération d'une exportation JSON complète de l'entrée et la création d'un hachage cryptographique de ces données. Ce hachage est ensuite envoyé à un tiers de confiance : l'autorité TimeStamping (TSA).

Le TSA reconnaît l'existence des données et renvoie un jeton signé, qui sert de preuve que les données existaient à ce moment précis. Ce processus suit la norme RFC 3161 pour Trusted Timestamping.

Les données horodatées et le jeton correspondant sont ensuite enregistrés dans la section "Fichiers joints" de l'entrée sous forme de fichier zip. Ce fichier est initialement dans un état "Archivé", ce qui signifie qu'il est caché de la vue par défaut. Pour afficher les fichiers archivés, cliquez sur le bouton `Show Archived` sur le côté droit de la section "Fichiers téléchargés" en mode édition :

<figure>
  <img src="/img/show-archived-uploads.webp" width="200" alt="montrer les téléchargements archivés" />
  <figcaption>Afficher les pièces jointes archivées.</figcaption>
</figure>

Cette archive est immuable et ne peut être modifiée ou supprimée.

<figure>
  <img src="/img/timestamp-archive.png" alt="timestamp archive" />
  <figcaption>Fichier ZIP archivé.</figcaption>
</figure>

#### Vérifier le timestamp

Pour vérifier localement la validité de l'horodatage, vous pouvez utiliser `openssl` avec une commande similaire à :

~~~bash
openssl ts -verify -CAfile /etc/ssl/cert.pem -data /path/to/X-timestamped.json -in /path/to/X-timestamped.asn1 -text
~~~

S'il était signé avec un certificat approuvé sur votre système, il devrait afficher "Vérification: OK". Vous pouvez également vérifier le contenu du jeton directement avec :

~~~bash
openssl ts -reply -in /path/to/X-timestamped.asn1 -text
~~~

La sortie devrait ressembler à :

~~~console
Using configuration from /etc/ssl/openssl.cnf
Status info:
Status: Granted.
Status description: Operation Okay
Failure info: unspecified

TST info:
Version: 1
Policy OID: 1.3.6.1.4.1.22177.300.22.1
Hash Algorithm: sha256
Message data:
    0000 - 5a 58 7b 86 c3 a6 79 27-35 b8 4d 57 bc 5a 7e 80   ZX{...y'5.MW.Z~.
    0010 - 52 89 92 60 0b 8d 03 d4-f2 9e 4a 4c 6d ec 91 a4   R..`......JLm...
Serial number: 0xCDAB07382DF7B1BBE0CC970E93A7625B63F4DB7A
Time stamp: Jul 16 23:07:34 2025 GMT
Accuracy: unspecified
Ordering: no
Nonce: unspecified
TSA: unspecified
Extensions:
~~~

La ligne "Time stamp" vous donne l'heure d'horodatage. Les algorithmes "Hash" et "Message data" doivent correspondre au condensé du fichier de données (le .json). Comparer avec: `openssl dgst -sha256 /path/to/X-timestamped.json`

Pour vérifier un horodatage Universign/Signaturit, utilisez ce script à la place : [Vérifier le script d'horodatage Universign](https://gist.github.com/NicolasCARPi/16869ab2e05e475d89d9e61fd8c4aab6).


### Horodatage Blockchain {/* #blockchain-timestamps */}

Cette méthode utilise la blockchain [Consortium Bloxberg](https://bloxberg.org) pour horodater vos données. Voici comment cela fonctionne :

1. nous générons d'abord une exportation JSON de l'entité, contenant toutes les données pertinentes pour cette entrée
2. nous le passons à travers une fonction de hachage cryptographique pour obtenir son empreinte digitale
3. nous l'ajoutons à la blockchain basée sur Ethereum
4. nous stockons le fichier JSON avec un PDF certifiant nos données dans une archive ZIP immuable (visible si vous affichez les pièces jointes archivées d'une entrée horodatée)

### Reçus SciMatic Proof {/* #scimatic-proof-receipts */}

[SciMatic Preuve](https://proof.scimatic.net) est un service hébergé géré par ZincirX Inc. Un Sysadmin le sélectionne dans la liste des autorités d'horodatage, mais ce n'est pas un service RFC 3161. Voici comment cela fonctionne :

1. nous générons d'abord un export JSON de l'entité (ou son PDF lorsque Keeex est activé), comme pour les horodatages de confiance
2. nous calculons son hachage SHA-256 et envoyons uniquement ce hachage à `https://api.scimatic.net/v1/receipts`
3. SciMatic répond avec un reçu : un document JSON avec le hachage et l'heure où il a été enregistré, signé avec le ML-DSA-44 (NIST FIPS 204). Les reçus sont ensuite mis en lots dans un arbre Merkle dont la racine est écrite dans la chaîne de blocs SciChain, environ une fois par minute.
4. nous stockons le fichier de données (`X-timestamped.json` ou `X-timestamped.pdf` lorsque Keeex est activé), le reçu (`X-timestamped.receipt.json`) et un `README.txt` avec le lien vers la page de reçu public dans une archive ZIP immuable

Il ne s’agit pas d’un horodatage qualifié eIDAS. SciMatic propose ce service à titre expérimental, sans engagement de niveau de service. Si vous avez besoin d’un horodatage qualifié, choisissez une autorité d’horodatage qualifiée.

La clé API (`prf_live_…` ou `prf_test_…`) va dans le champ mot de passe. Si le champ contient autre chose, par exemple le mot de passe du service sélectionné précédemment, rien n'est envoyé. Les clés commençant par `prf_test_` sont des clés sandbox : leurs reçus sont étiquetés TEST, ne sont jamais ancrés et ne sont jamais chargés.

#### Vérification d'un reçu de preuve SciMatic

N'importe qui peut vérifier un reçu hors ligne, sans demander SciMatic, avec les clés publiées, le [Spécification](https://proof.scimatic.net/spec/receipt-v1) et son vérificateur open source :

~~~bash
# the receipt is about the data file in the archive: both commands print the same hash
sha256sum X-timestamped.json    # X-timestamped.pdf when Keeex is enabled
jq -r .body.hash.value X-timestamped.receipt.json
# key, signature and Merkle path (Node.js, see the instructions at the top of verify-receipt.mjs)
curl -O https://proof.scimatic.net/tools/verify-receipt.mjs
curl -o keys.json https://proof.scimatic.net/.well-known/scimatic-receipt-keys.json
node verify-receipt.mjs X-timestamped.receipt.json --keys keys.json
~~~

Le reçu dans l'archive est celui émis au moment de la demande, son `anchor` est donc `null` et le vérificateur le signale comme non encore ancré. Une fois que sa racine Merkle est sur chaîne, le même reçu avec son bloc d'ancrage peut être téléchargé depuis la page de réception liée en `README.txt` (`https://proof.scimatic.net/r/<id>/receipt.json`) ; ajoutez `--onchain` pour vérifier également la racine sur SciChain.


## Signatures électroniques {/* #electronic-signatures */}

Les signatures sont importantes dans de nombreux contextes, comme la recherche scientifique.

Une signature peut prouver que ces *données* ont été approuvées par cet *humain*. C'est un concept différent de celui de l'horodatage, qui prouve que cette *données* particulière existait à cette *heure* particulière.

eLabFTW vous permet d'avoir trois types différents de signatures.

### Signatures manuscrites

Dans votre page Paramètres, vérifiez le paramètre : "Activer le bloc signature de style français dans Export PDF", dans la section "Configuration PDF" de l'onglet "Général". Maintenant, lorsque vous générez un PDF, il y aura une section dédiée en bas pour permettre les signatures de l'auteur et un observateur.

### Signatures simples

Dans une application authentifiée comme eLabFTW, où tous les utilisateurs sont identifiés et vérifiés, une signature peut être en cliquant sur une case à cocher, en laissant un commentaire ou en effectuant une action telle que le verrouillage d'une expérience.

Le niveau de confiance que vous pouvez associer à cette action est renforcé par l'utilisation de l'authentification multifacteur.

### Signatures cryptographiques avancées

Depuis la version 5.1, un mécanisme de signature avancé existe pour eLabFTW. Il utilise le système de signature à clé publique hautement sécurisé Ed25519 et est compatible avec [minisign](https://jedisct1.github.io/minisign/).

### Comment ça marche ?

#### À un haut niveau
Chaque utilisateur reçoit une paire de clés composée d'une clé privée et publique. La clé privée est protégée par une phrase secrète. Pour signer un document, l'utilisateur fournit sa phrase secrète et le document est signé cryptographiquement. Le fichier de signature est stocké à côté de la clé publique et du document en cours de signature. Cette archive contient également un petit script shell pour vérifier la signature avec `minisign`.

Avant la signature, une signification est sélectionnée (Examen, Approbation, etc.). La signature implique plusieurs actions :

- le fichier de signature cryptographique est créé : il signe les données
- ce fichier est stocké dans un fichier zip archivé (en pièce jointe à l'entrée)
- Un commentaire immuable est créé pour indiquer qu'une signature a eu lieu.

Si un bit du document est modifié, la signature ne sera plus valide. Cette vérification peut être effectuée à tout moment et ne nécessite pas d'accès à un service externe.

L'aspect important est le niveau de confiance que vous pouvez avoir sur l'association d'une paire de clés et d'un humain particulier. Si vous pouvez vérifier qu'un humain particulier possède une clé privée donnée, la vérification de signature effectuée avec sa partie publique peut être entièrement fiable.

#### Aperçu de bas niveau

:::warning
Cette section est pour les cryptonerds !
:::

Nous utilisons [Ed25519](https://ed25519.cr.yp.to/) pour créer une paire de clés. Nous générons également 8 octets de bits aléatoires pour avoir la clé ID, avec un sel qui est `SODIUM_CRYPTO_PWHASH_SCRYPTSALSA208SHA256_SALTBYTES` long.

Nous faisons également une somme de contrôle en utilisant Blake2 de l'algorithme de signature, l'id de clé et la clé privée.
Le sel est combiné à la phrase secrète dans une fonction de dérivation de clé (KDF) : cela nous permet de dériver une clé de cette phrase secrète et nous l'utiliserons pour OU OU XOR l'identifiant de clé, la clé privée et la somme de contrôle. La fonction de dérivation de clé (KDF) utilise scrypt (`sodium_crypto_pwhash_scryptsalsa208sha256`).

Pour enregistrer ceci dans un format lisible par un humain, la clé privée est sérialisée dans le format minisign :

~~~text
    untrusted comment: <arbitrary text>
    base64(<signature_algorithm> || <kdf_algorithm> || <cksum_algorithm> ||
           <kdf_salt> || <kdf_opslimit> || <kdf_memlimit> || <keynum_sk>)
~~~

Et la clé publique :

~~~text
    untrusted comment: <arbitrary text>
    base64(<signature_algorithm> || <key_id> || <public_key>)
~~~

Les clés privées et publiques sont stockées sous ce formulaire dans la base de données MySQL, jointe à un utilisateur particulier.

Pour la signature, nous extrayons la clé privée grâce au mot de passe fourni et créons une signature détachée du hachage du message (le message étant une exportation json complète de en entrée ici). Il s'agit de la version pré-hashed de Ed25519: Ed25519ph (voir [RFC8032 Section 5.1](https://datatracker.ietf.org/doc/html/rfc8032#section-5.1)).

Nous ajoutons un commentaire de confiance aux données de signature. Ce commentaire est fiable car nous pouvons le vérifier avec sa signature. Il s'agit d'une chaîne JSON avec des métadonnées sur la signature (qui, quand, pourquoi). Un fichier de signature peut ressembler à ceci :

~~~text
    untrusted comment: <arbitrary text>
    base64(<signature_algorithm> || <key_id> || <signature>)
    trusted_comment: <arbitrary text>
    base64(<global_signature>)
~~~

Un exemple concret :

~~~text
    untrusted comment: elabftw/50100: signature from key f3690b6554b4f817
    RUTzaQtlVLT4F5C81w4VBNIodngF4Kna0RqfOTY3CGIB+6AlzsFeX2BPpm49HyIKVnZHHhUQ8C/osp/uTyhAo0WrCoASqm2d0w0=
    trusted comment: {"firstname":"Toto","lastname":"Le sysadmin","email":"toto@yopmail.com","created_at":"2024-03-18T00:48:39+01:00","site_url":"https:\/\/elab.local:3148","created_by":"eLabFTW 50100","meaning":"Approval"}
    LvN7bwKzaU3GwjJtEou1aZs2F4jeBJl5kQcblNSmW1mbZlBzL7h0RqfvDZeeIvBS3g6cfnybQAP93QzVFrlfBA==
~~~

Comme vous pouvez le voir, nous mentionnons la version eLabFTW et l'identifiant de clé. Il s'agit simplement d'un indice sur la clé utilisée (nous ne pouvons pas faire confiance à cette information).

Mais la troisième ligne peut être fiable et contient les métadonnées.

Puis nous avons bundle:

* le message (`data.json`)
* le fichier de signature (`data.json.sig`)
* la clé publique (`key.pub`)
* un script shell pour vérifier la signature (`verify.sh`)

Le script shell utilise `minisign` pour vérifier les données et la signature, permettant à quiconque de vérifier indépendamment une signature faite par eLabFTW sans avoir besoin d'outils externes autres que `minisign`.

Ceci est stocké dans un fichier `.zip` immuable et un commentaire immuable est ajouté à l'entité pour rendre l'action plus visible.

`signify` d'OpenBSD a également été considéré et utilise à peu près le même format, mais ne prend pas en charge les commentaires approuvés.

## Suivi des changements

Dans eLabFTW, les modifications sont suivies avec une granularité différente selon la configuration de l'instance et le type de modification.

Pour une expérience ou une ressource, il existe deux concepts : le Changelog et les révisions. Les révisions ne suivent que les modifications du texte principal (corps) de l'entrée : chaque version du texte principal qui est sauvegardée est conservée, sans limite. Le journal des modifications suit toutes les modifications, sauf le contenu du texte principal, car celui-ci est traité séparément par le système Revisions.

Vous pouvez accéder au journal des modifications ou aux révisions via le menu des points de suspension (trois points) en haut à droite de la page pour une entrée. La page Révisions vous permet de comparer deux versions ou de restaurer une version particulière de l'entrée.

Toutes les modifications administratives, telles que la création d'un nouvel utilisateur, la promotion d'un utilisateur auprès de l'administrateur, l'affectation d'un utilisateur dans une équipe et la modification d'un paramètre d'instance sont enregistrées dans la table de base de données des journaux d'audit et visibles par l'administrateur système depuis l'onglet Journaux d'audit du panneau Sysconfig.


## Suppression logique

eLabFTW utilise un mécanisme de suppression douce pour les entrées. Lorsque vous supprimez une expérience, une ressource, un fichier joint ou un modèle, il est simplement marqué comme étant supprimé : son état passe de Normal à Supprimé (un autre état possible serait archivé). Cela signifie que l'entrée sera toujours accessible dans la base de données principale en tant qu'entité supprimée ou via la liste des entrées supprimées à l'aide de filtres avancés (State).

Les entrées peuvent être restaurées en y accédant directement.

## Journal des audits

Un journal d'audit enregistrant les actions sensibles de manière immuable est disponible sur le panneau Sysconfig. Il enregistre ces éléments :

- Connexion
- Déconnexion
- CompteCréé
- Compte validé
- CompteArchivé
- CompteSupprimé
- CompteModifié
- Mot de passeChangé
- Mot de passeRéinitialisationDemandée
- Users2TeamsModifié
- ApiKeyCreated
- ApiKeySupprimé
- ConfigModified
- Exportation
- Importation
- OnboardingEmailSent
- SignatureKeysCréé
- SignatureCréé
- ActionDemandée

## Nomenclature logicielle (SBOM)

Un SBOM au format SPDX est produit pour chaque version. Il peut être récupéré comme ceci :

~~~bash
 docker buildx imagetools inspect docker.io/elabftw/elabimg:5.6.10 --format '{{ json (index .SBOM "linux/amd64").SPDX }}' > elabftw-5.6.10-amd64.spdx.json
~~~
