#!/bin/sh
# Fill Composer's download cache from git, for networks where GitHub zipballs can't be downloaded
# (api.github.com or codeload.github.com refused, e.g. a sandbox that only allows git reads of github.com).
# For each package of composer.lock whose dist is a GitHub zipball, fetch the locked commit with a shallow
# git fetch and store a zip of it where Composer looks for that download. composer install then installs
# from the cache. Packages that have no git source in the lock (phpstan/phpstan) are covered too.
# Runs inside the elabdev image, from the repository root (needs php, git and sha1sum).
set -eu

cache=$(composer config cache-files-dir)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

# shellcheck disable=SC2016 # PHP code, not shell
php -r '
$lock = json_decode(file_get_contents("composer.lock"), true);
foreach (array_merge($lock["packages"], $lock["packages-dev"] ?? array()) as $p) {
    $url = $p["dist"]["url"] ?? "";
    if (($p["dist"]["type"] ?? "") === "zip" && preg_match("#^https://api\.github\.com/repos/([^/]+/[^/]+)/zipball/([0-9a-f]{40})$#", $url, $m)) {
        echo $p["name"], " ", $url, " ", $m[1], " ", $m[2], "\n";
    }
}' | while read -r name url repo ref; do
    # same key as Composer's FileDownloader: <name>/<sha1 of the url>.zip
    dest="$cache/$name/$(printf '%s' "$url" | sha1sum | cut -d' ' -f1).zip"
    if [ -s "$dest" ]; then
        continue
    fi
    echo "  - $name from https://github.com/$repo"
    rm -rf "$tmp/repo"
    git init -q "$tmp/repo"
    # no background gc: it would race with the rm -rf of the next package
    git -C "$tmp/repo" -c gc.autoDetach=false -c maintenance.autoDetach=false fetch -q --depth 1 "https://github.com/$repo" "$ref"
    mkdir -p "$(dirname "$dest")"
    # git archive applies export-ignore from .gitattributes, as GitHub does for its zipballs
    git -C "$tmp/repo" archive --format=zip --prefix=package/ -o "$dest.tmp" FETCH_HEAD
    mv "$dest.tmp" "$dest"
done
