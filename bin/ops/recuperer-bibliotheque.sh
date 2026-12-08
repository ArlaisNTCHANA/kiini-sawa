#!/usr/bin/env bash
# À lancer DEPUIS VOTRE ORDINATEUR, dans le dossier web/ : rapatrie sur le Mac
# (../livre-et-ressources/bibliotheque/) les fichiers ajoutés depuis Admin › Bibliothèque.
#
# Rien n'est jamais effacé ni remplacé sur le Mac : seuls les fichiers absents y sont copiés.
# Réglages : bin/ops/hostinger.local (voir envoyer-hostinger.sh).
set -euo pipefail
cd "$(dirname "$0")/../.."

conf="bin/ops/hostinger.local"
[[ -f "$conf" ]] || { echo "Créez $conf (voir l'en-tête de envoyer-hostinger.sh)." >&2; exit 1; }
# shellcheck disable=SC1090
source "$conf"
: "${HOSTINGER_SSH:?}" "${HOSTINGER_DIR:?}"
HOSTINGER_PORT="${HOSTINGER_PORT:-65002}"

dest="../livre-et-ressources/bibliotheque"
mkdir -p "$dest"
rsync -rtv --ignore-existing -e "ssh -p $HOSTINGER_PORT" --exclude='.*' \
  "$HOSTINGER_SSH:$HOSTINGER_DIR/var/bibliotheque/" "$dest/"
echo "Bibliothèque rapatriée dans $dest"
