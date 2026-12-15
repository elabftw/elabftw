---
sidebar_position: 30
title: Intégrations
---

# Intégrations avec des services externes

## PubChem

La base de données [PubChem](https://pubchem.ncbi.nlm.nih.gov/) est directement intégrée dans eLabFTW sur la page Composés. Il permet aux utilisateurs d'importer des composés chimiques dans eLabFTW avec des informations telles que :

- Numéro CAS
- Formule moléculaire
- Poids moléculaire
- InChI
- SMART
- Informations sur les dangers
- et beaucoup plus de propriétés

## Bloxberg

La blockchain [Bloxberg](https://bloxberg.org/) est intégrée dans eLabFTW. Cliquez sur le bouton blockchain dans la barre d'outils principale d'une entrée pour ajouter son hachage à la blockchain et obtenir un certificat d'objet de recherche.

## Keeex

eLabFTW fournit un moyen d'utiliser un service [Keeex](https://keeex.me/) pendant l'action d'horodatage. C’est une technologie qui permet de garantir l’intégrité et l’authenticité des fichiers de manière autonome et sans dépendre d’un tiers.

Lorsque cette option est activée, le fichier PDF généré pour l'horodatage sera envoyé à un service Keeex Fusion fonctionnant sur votre réseau en mode http pour l'horodatage du fichier PDF.

Si vous souhaitez utiliser ce service, veuillez [contactez nous](https://www.deltablot.com/contact).

## InvenioRDM

Les entrées peuvent être exportées sous forme de [Archive des domaines .eln](import-export.md) vers un enregistrement brouillon sur un référentiel [InvenioRDM](https://inveniordm.docs.cern.ch/).

### Configuration par un administrateur système

Dans le panneau Sysadmin, section "Configuration du référentiel InvenioRDM" :

- **Hôte** : URL de base de l'instance InvenioRDM, par exemple `https://data.example.org` (une URL se terminant par `/api` fonctionne aussi). L'exportation est désactivée pour tout le monde tant que celle-ci est vide.
- **Nom du dépôt** : étiquette affichée dans le menu export et modal. Par défaut : "InvenioRDM".

### Jeton personnel

Chaque utilisateur doit créer un jeton d'accès personnel dans InvenioRDM : connectez-vous, ouvrez les paramètres du compte depuis le menu utilisateur en haut à droite, accédez à **Demandes** et dans la section **Jetons d'accès personnels** cliquez sur **Nouveau jeton**. Donnez-lui un nom et créez-le, puis copiez le jeton immédiatement. Collez-le dans Paramètres, onglet "Intégrations", section InvenioRDM et cliquez sur "Enregistrer". Le jeton est stocké crypté, n'est jamais retourné par l’API et peut être supprimé avec le bouton "Effacer".

### Exportation

Ouvrez le menu d'exportation d'une expérience ou d'une ressource et choisissez "Exporter vers InvenioRDM" (le nom défini par l'administrateur système). Le titre, l'auteur et la date proviennent de l'entrée. Remplissez la description, le type de ressource et la licence, sélectionnez éventuellement une des communautés dont vous êtes membre et soumettez. eLabFTW crée un enregistrement de brouillon, télécharge l'archive .eln de l'entrée et ajoute un lien vers le brouillon dans les champs supplémentaires de l'entrée. Si une étape échoue, le brouillon est supprimé afin qu'un nouvel essai commence. Le projet n'est pas publié : passez en revue et publiez-le dans InvenioRDM. Le brouillon est créé avec un accès public pour le document et ses fichiers : modifiez les paramètres d'accès dans InvenioRDM avant de publier si l'entrée doit rester restreinte. Le créateur du disque est le propriétaire du contenu, avec son ORCID si celui-ci est défini dans son profil. L'exportation n'est pas disponible lorsque vous vous faites passer pour un utilisateur.
