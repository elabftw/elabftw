---
sidebar_position: 50
title: Offline application
---

# Offline application

A desktop application working offline is available. It allows recording experimental data acquired in a context without Internet access, and later uploading this data to an eLabFTW instance when a connection becomes available.

The application works on Windows, Mac OS and GNU/Linux computers.

## Download

Go to the [Releases page](https://github.com/elabftw/desktop/releases/latest) and scroll down to the **Assets** section of the latest release. It contains one file per operating system and processor type: you only need to download **one** of them.

| Your computer | File to download |
| --- | --- |
| Windows (most PCs: Intel or AMD processor) | `elabftw-lite-windows-amd64.exe` |
| Windows on ARM (e.g. Snapdragon laptops, Surface Pro X) | `elabftw-lite-windows-arm64.exe` |
| Mac with Apple Silicon (M1, M2, M3, M4…) | `elabftw-lite-macos-arm64.zip` |
| Mac with an Intel processor | `elabftw-lite-macos-amd64.zip` |
| GNU/Linux (most PCs: Intel or AMD processor) | `elabftw-lite-linux-amd64` |
| GNU/Linux on ARM (e.g. Raspberry Pi) | `elabftw-lite-linux-arm64` |
| Android phone or tablet | `elabftw-lite-android.apk` |

You can ignore the other files:

- `elabftw-lite-ios-simulator.zip` is for developers only: it runs in the Xcode simulator, not on an iPhone or iPad.
- **Source code (zip)** and **Source code (tar.gz)** are added automatically by GitHub and are only useful if you want to build the application yourself.

:::tip[Not sure which processor you have?]

- **Windows**: open **Settings > System > About** and look at **System type**: "x64-based processor" means `amd64`, "ARM-based processor" means `arm64`.
- **Mac**: open the Apple menu > **About This Mac**. If it shows **Chip: Apple M…**, take `arm64`; if it shows **Processor: Intel…**, take `amd64`.
- **GNU/Linux**: run `uname -m` in a terminal: `x86_64` means `amd64`, `aarch64` means `arm64`.

:::

### Running the application for the first time

The application is distributed as a single file with no installer.

- **Windows**: double-click the `.exe` file. If Windows shows a "Windows protected your PC" message, click **More info** then **Run anyway**.
- **Mac**: double-click the `.zip` file to extract it, then move the extracted `elabftw-lite` application to your **Applications** folder. The first time, macOS may refuse to open it because it does not come from the App Store: right-click (or Ctrl-click) the application and choose **Open**, or go to **System Settings > Privacy & Security** and click **Open Anyway**. macOS 12 (Monterey) or newer is required.
- **GNU/Linux**: make the file executable, then run it:

  ```bash
  chmod +x elabftw-lite-linux-amd64
  ./elabftw-lite-linux-amd64
  ```

  The application needs GTK 4 and WebKitGTK 6.0, which are available on recent distributions (e.g. Ubuntu 24.04, Debian 13, Fedora 40 or newer). On Debian/Ubuntu, install them with `sudo apt install libgtk-4-1 libwebkitgtk-6.0-4` if they are missing.
- **Android**: open the `.apk` file on your device. You may need to allow your browser or file manager to install unknown apps when Android asks.

## Usage

Once the application is running, create your profile:

<figure>
  <img src="/img/desktop/desktop-create-profile.webp" alt="create profile" />
  <figcaption>Create a profile.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-create-profile-1.webp" alt="create profile 1" />
  <figcaption>Enter your name and passphrase.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-select-profile.webp" alt="select profile" />
  <figcaption>Select your profile.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-list.webp" alt="empty list" />
  <figcaption>View your local entries (empty for now).</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-add-instance.webp" alt="add instance" />
  <figcaption>Add your eLabFTW instance.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-add-instance-1.webp" alt="add instance 1" />
  <figcaption>Enter the instance URL and your API key.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-add-instance-2.webp" alt="add instance 2" />
  <figcaption>Save the instance configuration.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-create.webp" alt="create entry" />
  <figcaption>Create your first local entry.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-edit.webp" alt="edit entry" />
  <figcaption>Edit and save your entry locally.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-upload.webp" alt="add attachment" />
  <figcaption>Attach files to your entry.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-push-button.webp" alt="push entry to instance" />
  <figcaption>Click this button to push the entry to your eLabFTW instance.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-push.webp" alt="push entry to instance 2" />
  <figcaption>Select the type of entry and click Push.</figcaption>
</figure>

<figure>
  <img src="/img/desktop/desktop-entry-in-remote.webp" alt="entry in instance" />
  <figcaption>The entry has been successfully sent.</figcaption>
</figure>
