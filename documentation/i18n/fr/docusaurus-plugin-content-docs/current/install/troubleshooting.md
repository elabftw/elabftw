---
sidebar_position: 15
title: Dépannage
---

# Dépannage

Vous avez un problème avec votre installation eLabFTW ? Voici les choses que vous devriez vérifier avant d'ouvrir un problème sur GitHub ;)

## Journaux Docker

Si le serveur ne répond pas du tout, vérifiez les journaux du conteneur Web. Si l'application ne peut pas se connecter à MySQL, vérifiez les journaux du conteneur mysql.

```bash
# to check if the containers are running
sudo elabctl status
# or
sudo docker ps
# for the web container
sudo docker logs elabftw
# for the mysql container
sudo docker logs mysql
```

## Journaux PHP

Si vous obtenez le message "Une erreur est survenue!", vérifiez les journaux PHP. Toutes les erreurs doivent y être consignées.

```bash
docker logs elabftw 1>/dev/null
```

## Accéder à la base de données MySQL

Parfois, il peut être nécessaire de regarder directement dans la base de données. Vous pouvez utiliser `elabctl mysql` pour obtenir une invite MySQL directement.

## Recréer les conteneurs eLabFTW

Vérifiez que vos données sont sur des volumes persistants et que vous disposez d’une sauvegarde récente. Cette commande recrée les conteneurs du projet et supprime les fichiers stockés uniquement dans leur couche inscriptible. Adaptez le chemin de votre fichier Compose si nécessaire.

```bash
sudo docker compose -f /etc/elabftw.yml up -d --force-recreate
```

## Réinitialisation d'un mot de passe directement depuis MySQL

Si vous ne pouvez pas réinitialiser un mot de passe parce que le système de messagerie ne fonctionne pas et que vous avez accès à la base de données MySQL, vous pouvez le réinitialiser manuellement.

Première connexion à une invite MySQL :

```bash
# docker users
sudo elabctl mysql
```

Identifiez le compte par son adresse e-mail en remplaçant `alice@example.org` par l’adresse recherchée :

```sql
SELECT userid, email FROM users WHERE email = 'alice@example.org';
```

Vérifiez le compte, puis remplacez `X` par son `userid` dans la commande suivante. Le mot de passe temporaire est public. Effectuez cette opération uniquement lorsque vous pouvez vous connecter immédiatement pour le changer.

```sql
UPDATE users SET password_hash = '$2y$10$KXkB/w1NhLnl1mHbK0yTsuAbgJ8st4qQ2i36KyTk7kwo.G6Oq6LXa' WHERE userid = X;
```

Connectez-vous avec le mot de passe temporaire `totototo` et remplacez-le immédiatement dans les paramètres du compte.
