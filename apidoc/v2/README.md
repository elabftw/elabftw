# eLabFTW API v2 Openapi specification

## Description

This folder contains the specification of the REST API v2 for eLabFTW, using [Openapi v3 specification](https://swagger.io/specification/).

## Layout

The specification is split in several files so it is easier to navigate:

~~~
openapi.yaml                  entry point: info, servers, security, and the list of components and paths
components/parameters/*.yaml  one file per parameter
components/requestBodies/*.yaml
components/responses/*.yaml
components/schemas/*.yaml     one file per schema
paths/*.yaml                  one file per path, named after it: /teams/{id}/tags/{subid} => teams-id-tags-subid.yaml
~~~

Rules to follow when editing:

- A new path or component gets its own file, and must be listed in `openapi.yaml`, under `paths` or `components`. The file is named after the component.
- In `openapi.yaml`, a file is referenced as the only key of its block:

  ~~~yaml
  /experiments:
    $ref: './paths/experiments.yaml'
  ~~~

- In the other files, refer to a component with a relative path to its file, not with `#/components/...`:

  ~~~yaml
  $ref: '../components/schemas/experiment.yaml'
  ~~~

- YAML anchors and aliases (`&foo`, `*foo`) don't work across files, so repeat the content instead.

## Building a single file

Tools that need one file (code generators, the release asset) get it from the bundle script. It has no dependencies:

~~~bash
yarn apidocv2:bundle
# or: node apidoc/bundle.mjs apidoc/v2/openapi.yaml apidoc/v2/dist/openapi.yaml
~~~

The result is written to `apidoc/v2/dist/openapi.yaml` (ignored by git). In the bundle, references to component files become the usual `#/components/...` references. The script fails if a file is not referenced from `openapi.yaml`, or if a reference points to something that isn't a declared component.

The release workflow runs it and attaches the bundled file to the release.

## Validating

To see if the specification has errors, bundle it and use the validator in debug mode:

~~~bash
yarn apidocv2:bundle
curl --data-binary @apidoc/v2/dist/openapi.yaml -H 'Content-Type:application/yaml' https://validator.swagger.io/validator/debug
~~~

## Building the documentation

To generate the documentation, we can run [swagger-ui](https://github.com/swagger-api/swagger-ui) in a container. It reads the split files directly, as long as the whole folder is served (so don't use `SWAGGER_JSON`, which only exposes one file):

~~~bash
docker run --restart always --name swagger -e API_URL=swagger/openapi.yaml -v $(pwd)/apidoc/v2/:/usr/share/nginx/html/swagger:ro -p 8085:8080 -d swaggerapi/swagger-ui
~~~

This is what `yarn apidocv2` does, and the `swagger` service of the dev stack (`containers/elabdev/docker-compose.yml`) is configured the same way.

Access it on http://localhost:8085. Reload the page to see recent changes to the file.

## Using the UI to test things

In order to test the API through the documentation's web UI, you will need to allow CORS requests to the local dev server (assuming elab.localhost:3148). Edit your local configuration file to allow CORS (see https://github.com/elabftw/elabapi-javascript-example#readme), click the Authorize button on the top right of the documentation and enter a valid API key (`apiKey4Test` will work for userid:1 if you generated the users with the populate script).

That's it, now you can use the web UI to perform requests!
