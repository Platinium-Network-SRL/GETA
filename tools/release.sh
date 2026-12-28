#!/bin/bash
# Publică o versiune nouă: actualizează src/VERSION și CHANGELOG.md, creează tag-ul și Release-ul pe GitHub.
#   tools/release.sh patch | minor | major     1.2.3 → 1.2.4 | 1.3.0 | 2.0.0
#   tools/release.sh 1.0.0                      versiune exactă (ex. prima versiune)
#   -y                                          fără întrebarea de confirmare
# patch = corecturi; minor = funcții noi; major = schimbări care cer atenție la actualizare (ex. modificări în sql/).
set -euo pipefail
cd "$(dirname "$0")/.."
die() { echo "Oprit: $*" >&2; exit 1; }
KIND=""; YES=0
for a in "$@"; do case "$a" in -y|--yes) YES=1;; patch|minor|major) KIND=$a;; [0-9]*.[0-9]*.[0-9]*) KIND=$a;; *) die "argument necunoscut: $a";; esac; done
[ -n "$KIND" ] || { sed -n '2,6p' "$0" | sed 's/^# \{0,1\}//'; exit 1; }

[ "$(git branch --show-current)" = main ] || die "lucrează pe ramura main."
[ -z "$(git status --porcelain)" ] || die "ai modificări nesalvate în Git. Fă commit sau renunță la ele."
git fetch -q --tags origin
[ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ] || die "main nu e sincronizat cu GitHub. Rulează git pull și git push."

CUR=$(tr -d '[:space:]' < src/VERSION)
IFS=. read -r MA MI PA <<<"$CUR"
case "$KIND" in
  major) NEW="$((MA + 1)).0.0" ;;
  minor) NEW="$MA.$((MI + 1)).0" ;;
  patch) NEW="$MA.$MI.$((PA + 1))" ;;
  *) NEW=$KIND ;;
esac
[[ $NEW =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || die "versiune invalidă: $NEW"
git rev-parse -q --verify "refs/tags/v$NEW" >/dev/null && die "versiunea $NEW există deja."

LAST=$(git describe --tags --abbrev=0 --match 'v[0-9]*' 2>/dev/null || true)
NOTES=$(git log --no-merges --format='- %s' ${LAST:+"$LAST"..}HEAD | grep -v -E '^- Versiunea [0-9]+\.[0-9]+\.[0-9]+$' || true)
[ -n "$NOTES" ] || die "nimic nou de la ${LAST:-început}."
SQL=$( [ -n "$LAST" ] && git diff --quiet "$LAST" HEAD -- sql/ || echo "da")

echo "Versiunea: ${LAST:-(niciuna)} → v$NEW"
[ "$SQL" = da ] && [ -n "$LAST" ] && echo "ATENȚIE: sql/ s-a schimbat; pe servere migrarea se aplică manual înainte de publicare."
echo; echo "$NOTES"; echo
if [ $YES = 0 ]; then read -r -p "Public versiunea $NEW? [d/N] " r; [[ $r =~ ^[dDyY] ]] || die "anulat."; fi

DATE=$(date +%Y-%m-%d)
echo "$NEW" > src/VERSION
{ echo "# Istoricul versiunilor"; echo; echo "## $NEW ($DATE)"; echo; echo "$NOTES"; echo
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
