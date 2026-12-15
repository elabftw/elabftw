---
sidebar_position: 20
title: API
---

# À quoi sert l’API ?

L’API permet de lire ou d’écrire des données dans eLabFTW depuis un programme externe, par exemple un script Python.

Pour créer une expérience, votre programme envoie une requête à l’API. Il reçoit en réponse l’identifiant de la nouvelle expérience. Vous pouvez aussi envoyer directement à eLabFTW les données produites par un instrument de laboratoire.

# Premiers pas

## Générer une clé

Dans les paramètres de votre compte, créez une clé API en lui donnant un nom et un niveau d’accès.

![Création d’une clé API](/img/api-keygen.webp)

Protégez cette clé comme un mot de passe, car elle donne accès à votre compte !

## Première requête

Tout outil capable d’envoyer des requêtes HTTP peut utiliser l’API publique d’eLabFTW.

Commençons avec `curl`, généralement déjà installé sous GNU/Linux. La commande suivante récupère les données de l’expérience portant l’identifiant 42.

~~~bash
export KEY=3-cb2314b00d2845a...
curl -H "Authorization: $KEY" https://eln.example.org/api/v2/experiments/42
~~~

Ce que nous avons fait est d'utiliser `curl` pour faire une demande `GET` au point final eLabFTW api v2. Envoi de la clé dans l'en-tête `Authorization` et spécification que nous voulons que l'expérience avec l'id 42 dans l'URL. La réponse est un objet JSON.

Principalement, l’API utilise des verbes HTTP pour différentes actions. `GET` pour lire les choses (ne rien modifier), `POST` pour créer des choses, `PATCH` pour modifier les choses, `DELETE` pour, vous l'avez deviné, supprimer des choses.

Par exemple, pour créer une expérience :


~~~
curl -I -H "Content-Type: application/json" -H "Authorization: $KEY" -X POST https://eln.example.org/api/v2/experiments
~~~

Les en-têtes de réponse contiennent l'URL de la ressource créée dans l'en-tête `location` :

~~~http
HTTP/2 201
content-type: text/html; charset=UTF-8
location: https://eln.example.org/api/v2/experiments/321
...other headers...
~~~

Vous pouvez alors `PATCH` cette entrée nouvellement créée avec les attributs que vous souhaitez modifier (titre, date, texte principal, balises, etc.) :

~~~bash
curl -H "Content-Type: application/json" \
    -H "Authorization: $KEY" \
    -X PATCH \
    -d '{"title": "created from api", "date": "2024-02-15", "body": "main text content"}' \
    https://eln.example.org/api/v2/experiments/321
~~~

La [documentation de référence](https://doc.elabftw.net/api/v2/) est générée à partir de la spécification de l’API.

Pour écrire des scripts plus élaborés en Python, en Go ou en shell, consultez la [bibliothèque Python](https://github.com/elabftw/elabapi-python) et la [bibliothèque Go](https://github.com/elabftw/elabapi-go). Chacune contient un répertoire `examples`.

## Documentation de référence

La [documentation de l’API d’eLabFTW](https://doc.elabftw.net/api/) décrit tous les points d’accès et fournit des exemples de code.

## Model Context Protocol (MCP)

[eLabFTW MCP Adapter](https://bitbucket.org/grahampheath/elabftw-mcp) est un serveur MCP non officiel pour l’API v2 d’eLabFTW. Il fonctionne en local et permet de gérer les expériences et les pièces jointes.

[elabmcp](https://github.com/tum-research-data-hub/elabmcp) est un autre serveur MCP non officiel pour l’API v2. Il gère également les ressources, les modèles, les étapes, les liens et les tags. Vous pouvez l’utiliser en local ou l’héberger pour plusieurs utilisateurs.
