---
sidebar_position: 10
title: Utiliser l’API depuis un navigateur
---

# Utiliser l’API d’eLabFTW depuis JavaScript

Il est possible d'utiliser une application web pour interagir avec API d’eLabFTW, mais eLabFTW doit être configuré pour accepter les connexions de cette application externe. Voir [documentation sur le partage des ressources entre les origines](https://developer.mozilla.org/en-US/docs/Web/HTTP/Guides/CORS).

## Configuration du serveur

Côté serveur, il y a quelques variables `ENV` qui doivent être définies :

~~~yaml
- environment:
    # the value must be the origin of the page making the request
    - ALLOW_ORIGIN=https://app.example.com
    # comma separated list of methods (use GET, POST, PATCH, DELETE for full api access)
    - ALLOW_METHODS=GET,POST,PATCH
    - ALLOW_HEADERS=Content-Type, Authorization
~~~

Cela doit être configuré par une instance Sysadmin avec accès à la configuration de déploiement du conteneur et le conteneur doit être redémarré pour que les modifications prennent effet.

## Effectuer une requête depuis un navigateur

Cet exemple montre comment utiliser l’API depuis un navigateur. Il stocke la clé API dans `localStorage`. Tout script exécuté sur la même origine peut lire cette clé, y compris un script malveillant injecté dans la page.

~~~html
<!doctype html>
<html lang='en'>
<head>
  <meta charset='utf-8'>
  <title>eLabFTW API demo</title>
</head>

<body>
  <h1>Accessing the eLabFTW API through JavaScript</h1>

  <h2>Experiments</h2>

  <button id='getExp' type='button'>Read experiments</button>
  <button id='forgetKey' type='button'>Forget API key</button>

  <pre id='output'></pre>

  <script>
    const elabftwServerUrl = 'https://elab.example.org/api/v2';
    const apiKeyStorageKey = 'elabftwApiKey';

    const output = document.getElementById('output');

    function getApiKey() {
      let apiKey = localStorage.getItem(apiKeyStorageKey);

      if (!apiKey) {
        apiKey = prompt('Enter your eLabFTW API key:');

        if (!apiKey) {
          throw new Error('An API key is required.');
        }

        apiKey = apiKey.trim();
        localStorage.setItem(apiKeyStorageKey, apiKey);
      }

      return apiKey;
    }

    async function getExperiments() {
      output.textContent = 'Loading...';

      try {
        const response = await fetch(`${elabftwServerUrl}/experiments`, {
          method: 'GET',
          headers: {
            'Accept': 'application/json',
            'Authorization': getApiKey(),
          },
        });

        if (!response.ok) {
          if (response.status === 401) {
            localStorage.removeItem(apiKeyStorageKey);
          }

          throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }

        const experiments = await response.json();

        output.textContent = JSON.stringify(experiments, null, 2);
      } catch (error) {
        output.textContent = `Request failed: ${error.message}`;
      }
    }

    document.getElementById('getExp').addEventListener('click', getExperiments);

    document.getElementById('forgetKey').addEventListener('click', () => {
      localStorage.removeItem(apiKeyStorageKey);
      output.textContent = 'API key removed.';
    });
  </script>
</body>
</html>
~~~

Cela devrait suffire pour vous aider à démarrer!
