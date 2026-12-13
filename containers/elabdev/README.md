# elabdev container

This container is for development purposes. It builds upon the prod container elabimg.

Run the scripts from the repository root:

- `agent-setup.sh`: quickest way to a working instance, on top of the published `elabftw/elabimg:edge`. Also works as root, without `mkcert` and behind a proxy. Used by coding agents and CI.
- `init.sh`: first setup, building `elabimg` from source (needed when changing `containers/elabimg/`).
- `start.sh [--minimal]`, `stop.sh`: start or stop the stack. `--minimal` only starts the `elabftw` and `mysql` containers.
- `rebuild-and-watch.sh`, `clean.sh`

See `.agents/infrastructure.md` for details, including the hosts needed on a restricted network.
