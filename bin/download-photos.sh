#!/usr/bin/env bash
#
# Downloads the photo set listed in data/photos.json into data/photos/
# and verifies every file against its SHA-256 checksum.
#
# Usage: bin/download-photos.sh
# Requires: curl, jq, and shasum or sha256sum.

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MANIFEST="$ROOT_DIR/data/photos.json"
TARGET_DIR="$ROOT_DIR/data/photos"
USER_AGENT="Mozilla/5.0 (compatible; photo-set-downloader)"

for tool in curl jq; do
	if ! command -v "$tool" > /dev/null; then
		echo "Missing required tool: $tool" >&2
		exit 1
	fi
done

checksum() {
	if command -v sha256sum > /dev/null; then
		sha256sum "$1" | cut -d ' ' -f 1
	else
		shasum -a 256 "$1" | cut -d ' ' -f 1
	fi
}

# Read in full before the first download: an error in a process substitution would go unnoticed.
if ! list="$(jq -r '.photos[] | [.file, .download_url, .sha256] | @tsv' "$MANIFEST")" || [ -z "$list" ]; then
	echo "The photo list $MANIFEST is wrong or empty." >&2
	exit 1
fi

mkdir -p "$TARGET_DIR"

downloaded=0
skipped=0
failed=0

while IFS=$'\t' read -r file url expected; do
	# The name becomes a path. "read" drops an empty first field, so the URL, which has slashes, takes its place.
	case "$file" in
		'' | . | .. | */*)
			echo "FAIL      $file (wrong file name: a name without a directory is expected)" >&2
			failed=$((failed + 1))
			continue
			;;
	esac

	case "$url" in
		https://*) ;;
		*)
			echo "FAIL      $file (wrong address: https:// is expected)" >&2
			failed=$((failed + 1))
			continue
			;;
	esac

	path="$TARGET_DIR/$file"

	# "mv" would put the file inside.
	if [ -d "$path" ] || [ -d "$path.part" ]; then
		echo "FAIL      $file (a directory has this name)" >&2
		failed=$((failed + 1))
		continue
	fi

	if [ -f "$path" ] && [ "$(checksum "$path")" = "$expected" ]; then
		skipped=$((skipped + 1))
		continue
	fi

	# Nothing in the list may become an option, a pattern for the output name or a config that curl reads from the input.
	if ! curl --globoff --proto '=https' --proto-redir '=https' -fsSL -A "$USER_AGENT" --max-time 120 \
		-o "$path.part" --url "$url" < /dev/null; then
		echo "FAIL      $file (download error)" >&2
		rm -f "$path.part"
		failed=$((failed + 1))
		continue
	fi

	if [ "$(checksum "$path.part")" != "$expected" ]; then
		echo "FAIL      $file (checksum mismatch, the source file has changed)" >&2
		rm -f "$path.part"
		failed=$((failed + 1))
		continue
	fi

	mv "$path.part" "$path"
	echo "OK        $file"
	downloaded=$((downloaded + 1))
done <<< "$list"

echo "Downloaded: $downloaded, already present: $skipped, failed: $failed"

if [ "$failed" -gt 0 ]; then
	exit 1
fi
