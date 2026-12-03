#!/bin/sh
# Copies Koma's design system, packages/ui in github.com/vipertecpro/koma, into this app.
# The web app owns it: change it there, then run `npm run ui:sync` here and commit the copy.
#
#   KOMA_DIR=/path/to/koma npm run ui:sync    when koma isn't checked out next to this folder
set -eu

koma=${KOMA_DIR:-../koma}
source=$koma/packages/ui

if [ ! -f "$source/package.json" ]; then
    echo "No Koma checkout at $koma. Clone https://github.com/vipertecpro/koma next to this folder, or set KOMA_DIR." >&2
    exit 1
fi

rsync -a --delete --exclude node_modules --exclude SYNCED_FROM "$source/" packages/ui/

commit=$(git -C "$koma" rev-parse --short HEAD 2>/dev/null || echo unknown)
if [ -n "$(git -C "$koma" status --porcelain -- packages/ui 2>/dev/null)" ]; then
    commit="$commit plus uncommitted changes"
fi
printf 'vipertecpro/koma@%s\n' "$commit" > packages/ui/SYNCED_FROM
echo "Copied @koma/ui from vipertecpro/koma@$commit"
