#!/usr/bin/env bash
set -euo pipefail

exports="/var/lib/elabftw/exports"

usage() {
    echo "Usage:"
    echo "  $0 team <source_team> <destination_team> [source_container] [destination_container]"
    echo "  $0 file <path_to_file.eln> <destination_team> [destination_container]"
    exit 1
}

if (( $# < 3 || $# > 5)); then
    usage
fi

mode="$1"
source="$2"
destination="$3"

case "$mode" in
    team)
        source_container="${4:-${ELN_SOURCE:-elabftw}}"
        destination_container="${5:-${ELN_DESTINATION:?Missing destination container}}"
        if [[ "$source_container" == "$destination_container" ]]; then
            echo "Source and destination containers must be different." >&2
            exit 1
        fi
        echo "Exporting team $source from $source_container..."
        docker exec "$source_container" bin/console export:eln "$source"

        # Find the latest export for this team.
        file=$(docker exec "$source_container" find "$exports" \
            -maxdepth 1 -type f \
            -name "export-elabftw-*-team-${source}.eln" |
            sort | tail -n 1)

        if [[ -z "$file" ]]; then
            echo "No export found for team $source." >&2
            exit 1
        fi
        file=$(basename "$file")
        # Transfer the export if the containers are different.
        tmpdir=$(mktemp -d)
        trap 'rm -rf -- "$tmpdir"' EXIT
        docker cp "$source_container:$exports/$file" "$tmpdir/$file"
        docker cp "$tmpdir/$file" "$destination_container:$exports/$file"
        ;;

    file)
        if (( $# > 4 )); then
            usage
        fi
        destination_container="${4:-${ELN_DESTINATION:?Missing destination container}}"
        if [[ ! -f "$source" ]]; then
            echo "File not found: $source" >&2
            exit 1
        fi

        file=$(basename "$source")
        docker cp "$source" "$destination_container:$exports/$file"
        ;;

    *)
        usage
        ;;
esac

echo "Importing $file into team $destination on $destination_container..."
docker exec -it "$destination_container" bin/console import:eln -vvv \
    "$file" "$destination"
