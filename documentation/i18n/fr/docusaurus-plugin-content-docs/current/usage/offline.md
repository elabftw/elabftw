---
sidebar_position: 50
title: Application hors ligne
---

# Application hors ligne

Une application de bureau fonctionnant hors ligne est disponible. Il permet d'enregistrer des données expérimentales acquises dans un contexte sans accès Internet et de les télécharger ultérieurement sur une instance eLabFTW lorsqu'une connexion est disponible.

L'application fonctionne sur les ordinateurs Windows, Mac OS et GNU/Linux.

## Télécharger

Allez sur le [page des versions](https://github.com/elabftw/desktop/releases/latest) et faites défiler jusqu'à la section **Assets** de la dernière version. Il contient un fichier par système d'exploitation et type de processeur : téléchargez uniquement **le fichier qui correspond à votre appareil**.

| Votre ordinateur | Fichier à télécharger |
| --- | --- |
| Windows (la plupart des PC : processeur Intel ou AMD) | `elabftw-lite-windows-amd64.exe` |
| Windows sur ARM (p. ex. Ordinateurs portables Snapdragon, Surface Pro X) | `elabftw-lite-windows-arm64.exe` |
| Mac avec Apple Silicon (M1, M2, M3, M4...) | `elabftw-lite-macos-arm64.zip` |
| Mac avec un processeur Intel | `elabftw-lite-macos-amd64.zip` |
| GNU/Linux (la plupart des PC : processeur Intel ou AMD) | `elabftw-lite-linux-amd64` |
| GNU/Linux sur ARM (p. ex. Raspberry Pi) | `elabftw-lite-linux-arm64` |
| Téléphone ou tablette Android | `elabftw-lite-android.apk` |

Vous pouvez ignorer les autres fichiers :

- `elabftw-lite-ios-simulator.zip` est réservé aux développeurs : il fonctionne dans le simulateur Xcode et non sur un iPhone ou un iPad.
- **Code source (zip)** et **Code source (tar.gz)** sont ajoutés automatiquement par GitHub et ne sont utiles que si vous souhaitez construire l'application vous-même.

:::tip[Vous ne savez pas quel processeur vous utilisez ?]

- **Windows**: ouvrez **Paramètres > Système > À propos** et regardez **Type de système**: "processeur x64" signifie `amd64`, "processeur basé sur ARM" signifie `arm64`.
- **Mac** : ouvrez le menu Apple > **À propos de ce Mac**. Si elle montre **Chip: Pomme M...**, prenez `arm64` ; si elle montre **Processeur: Intel...**, prenez `amd64`.
- **GNU/Linux** : exécuter `uname -m` dans un terminal : `x86_64` signifie `amd64`, `aarch64` signifie `arm64`.

:::

### Premier lancement de l’application

L'application est distribuée comme un seul fichier sans programme d'installation.

- **Windows** : double-cliquez sur le fichier `.exe`. Si Windows affiche un message "Windows a protégé votre ordinateur", cliquez sur **Informations complémentaires** puis sur **Exécuter quand même**.
- **Mac** : double-cliquez sur le fichier `.zip` pour l'extraire, puis déplacez l'application `elabftw-lite` extraite dans votre dossier **Applications**. La première fois, macOS peut refuser de l’ouvrir car il ne provient pas de l’App Store : cliquez avec le bouton droit de la souris (ou cliquez avec la touche Ctrl) sur l’application et choisissez **Ouvrir**, ou allez à **Réglages Système > Confidentialité et sécurité** et cliquez sur **Ouvrir quand même**. macOS 12 (Monterey) ou supérieur est requis.
- **GNU/Linux** : rendre le fichier exécutable, puis l'exécuter :

  ```bash
  chmod +x elabftw-lite-linux-amd64
  ./elabftw-lite-linux-amd64
  ```

  L'application nécessite GTK 4 et WebKitGTK 6.0, disponibles sur les distributions récentes (par ex. Ubuntu 24.04, Debian 13, Fedora 40 ou plus récent). Sur Debian/Ubuntu, installez-les avec `sudo apt install libgtk-4-1 libwebkitgtk-6.0-4` si elles sont manquantes.
- **Android** : ouvrez le fichier `.apk` sur votre appareil. Vous devrez peut-être autoriser votre navigateur ou votre gestionnaire de fichiers à installer des applications inconnues lorsque Android vous le demande.

## Utilisation

Une fois l'application en cours d'exécution, créez votre profil :

<figure>
  <img src="/img/desktop/desktop-create-profile.webp" alt="créer un profil" />
  <figcaption>Créez un profil.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-create-profile-1.webp" alt="Créer un profil 1" />
  <figcaption>Entrez votre nom et votre mot de passe.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-select-profile.webp" alt="Sélectionner un profil" />
  <figcaption>Sélectionnez votre profil.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-list.webp" alt="liste vide" />
  <figcaption>Consultez vos entrées locales (vide pour le moment).</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-add-instance.webp" alt="ajouter une instance" />
  <figcaption>Ajoutez votre instance eLabFTW.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-add-instance-1.webp" alt="ajouter une instance 1" />
  <figcaption>Entrez l'URL de l'instance et votre clé API.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-add-instance-2.webp" alt="ajouter une instance 2" />
  <figcaption>Sauvegardez la configuration de l'instance.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-create.webp" alt="créer une entrée" />
  <figcaption>Créez votre première entrée locale.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-edit.webp" alt="Modifier entrée" />
  <figcaption>Modifiez et enregistrez votre entrée localement.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-upload.webp" alt="ajouter une pièce jointe" />
  <figcaption>Joindre des fichiers à votre entrée.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-push-button.webp" alt="Pousser l'entrée vers l'instance" />
  <figcaption>Cliquez sur ce bouton pour appuyer sur l'entrée de votre instance eLabFTW.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-push.webp" alt="Pousser l'entrée vers l'instance 2" />
  <figcaption>Sélectionnez le type d'entrée et cliquez sur Push.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-entry-in-remote.webp" alt="Entrée en instance" />
  <figcaption>L'entrée a été envoyée avec succès.</figcaption>
</figure>
