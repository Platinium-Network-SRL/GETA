#!/bin/bash
# Publică o versiune nouă, de forma AAAA.LL.ZZ.NN (data de azi + numărul de ordine al zilei: 01, 02, ...).
#   tools/release.sh        arată modificările și întreabă o dată înainte de publicare
#   tools/release.sh -y     fără întrebare
# Actualizează src/VERSION și CHANGELOG.md, creează tag-ul vAAAA.LL.ZZ.NN și Release-ul pe GitHub.
set -euo pipefail
cd "$(dirname "$0")/.."
die() { echo "Oprit: $*" >&2; exit 1; }
YES=0
for a in "$@"; do case "$a" in -y|--yes) YES=1;; -h|--help) sed -n '2,5p' "$0" | sed 's/^# \{0,1\}//'; exit 0;; *) die "argument necunoscut: $a";; esac; done

[ "$(git branch --show-current)" = main ] || die "lucrează pe ramura main."
[ -z "$(git status --porcelain)" ] || die "ai modificări nesalvate în Git. Fă commit sau renunță la ele."
git fetch -q --tags origin
[ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ] || die "main nu e sincronizat cu GitHub. Rulează git pull și git push."

TODAY=$(date +%Y.%m.%d)
N=$(git tag -l "v$TODAY.*" | sed -E 's/.*\.([0-9]+)$/\1/' | sort -n | tail -1)
N=$((10#${N:-0} + 1))
[ $N -le 99 ] || die "s-au publicat deja 99 de versiuni azi."
NEW=$(printf '%s.%02d' "$TODAY" $N)

LAST=$(git tag -l 'v[0-9][0-9][0-9][0-9].[0-9][0-9].[0-9][0-9].[0-9][0-9]' --sort=-creatordate | head -1)
NOTES=$(git log --no-merges --format='- %s' ${LAST:+"$LAST"..}HEAD | grep -v -E '^- Versiunea [0-9.]+$' || true)
[ -n "$NOTES" ] || die "nimic nou de la ${LAST:-început}."

echo "Versiune nouă: v$NEW${LAST:+ (anterioara: $LAST)}"
if [ -n "$LAST" ] && ! git diff --quiet "$LAST" HEAD -- sql/; then if git diff --quiet "$LAST" HEAD -- sql/ ":(exclude)sql/migrations"; then echo "ATENȚIE: versiunea are migrări noi; pe servere actualizarea se face cu: registratura-deploy --migrate"; else echo "ATENȚIE: sql/ s-a schimbat; pe servere migrarea se aplică manual."; fi; fi
echo; echo "$NOTES"; echo
if [ $YES = 0 ]; then read -r -p "Public versiunea $NEW? [d/N] " r; [[ $r =~ ^[dDyY] ]] || die "anulat."; fi

echo "$NEW" > src/VERSION
{ echo "# Istoricul versiunilor"; echo; echo "## $NEW"; echo; echo "$NOTES"; echo
  [ -f CHANGELOG.md ] && tail -n +3 CHANGELOG.md; } > CHANGELOG.md.new
mv CHANGELOG.md.new CHANGELOG.md
git add src/VERSION CHANGELOG.md
git commit -q -m "Versiunea $NEW"
git tag -a "v$NEW" -m "Versiunea $NEW"
git push -q origin main "v$NEW"
if command -v gh >/dev/null; then
  gh release create "v$NEW" --title "Versiunea $NEW" --notes "$NOTES" >/dev/null && echo "Release creat pe GitHub."
else echo "gh lipsește: tag-ul v$NEW e pe GitHub, dar Release-ul trebuie creat manual."; fi
echo "Gata: v$NEW. Serverele care urmăresc main o instalează în câteva minute."
