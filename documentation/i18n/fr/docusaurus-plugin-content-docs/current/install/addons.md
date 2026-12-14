---
sidebar_position: 10
title: Extensions
---

# À quoi servent les extensions ?

Les addons sont des services qui peuvent être déployés pour fournir des fonctionnalités étendues pour eLabFTW. Ils ne sont pas une exigence stricte mais sont certainement recommandés.

# Extension OpenCloning

## Description

[OpenCloning](https://opencloning.org/) est une application utilisée pour planifier et documenter le clonage. Les données ADN peuvent être chargées à partir de diverses sources et l'application est étroitement intégrée avec eLabFTW. Cela signifie que vous pouvez facilement utiliser les entrées de ressource dans eLabFTW et leurs fichiers joints pour effectuer des opérations de clonage. Voir [documentation d'utilisation](../tutorials/opencloning.md).

## Comment installer

Pour activer OpenCloning dans eLabFTW, déployez un conteneur OpenCloning. Voir cette [exemple docker-compose.yml](https://github.com/elabftw/elabftw/blob/master/containers/elabimg/docker-compose.yml-EXAMPLE).

Activez-le ensuite dans la configuration du conteneur `elabftw` :

~~~yaml
# This is for the integration of the DNA Cloning tool
- USE_OPENCLONING=true
- OPENCLONING_URL=http://opencloning-plugin:8000/
~~~

Redémarrer le conteneur `elabftw` pour tenir compte de ces changements (`elabctl refresh`).
