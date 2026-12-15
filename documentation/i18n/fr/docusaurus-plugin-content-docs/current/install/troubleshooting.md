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

## Nettoyer tout

Si vous ne savez pas quoi faire pour résoudre les problèmes ou si vous avez une erreur qui semble insoluble. Vous pouvez essayer ceci :

```bash
# stop everything
sudo elabctl stop
# check nothing is running
sudo docker ps -a
# cleanup everything
sudo docker system prune -a
# start again
sudo elabctl start
```

Notez que cette procédure est sûre et n'aura pas d'impact sur vos données. Au démarrage, il va télécharger à nouveau les images Docker et commencer des conteneurs frais.

## Réinitialisation d'un mot de passe directement depuis MySQL

Si vous ne pouvez pas réinitialiser un mot de passe parce que le système de messagerie ne fonctionne pas et que vous avez accès à la base de données MySQL, vous pouvez le réinitialiser manuellement.

Première connexion à une invite MySQL :

```bash
# docker users
sudo elabctl mysql
```

Découvrez le nom d'utilisateur de l'utilisateur que vous souhaitez réinitialiser le mot de passe :

```sql
SELECT userid FROM users WHERE firstname = 'XXX';
```

Remplacez `XXX` par le prénom. Vous pouvez également effectuer une recherche avec `email` ou `lastname`. Maintenant que vous avez le userrid, nous devons changer la colonne `password_hash`. La colonne `password_hash` sera :

```txt
$2y$10$KXkB/w1NhLnl1mHbK0yTsuAbgJ8st4qQ2i36KyTk7kwo.G6Oq6LXa
```

```sql
UPDATE users SET password_hash = "$2y$10$KXk..." WHERE userid = X;
```

Remplacez `X` par le bon userid.

Une fois cela fait, vous pouvez vous connecter avec le mot de passe: `totototo`. Assurez-vous de le changer à nouveau depuis la page Paramètres une fois connecté!
