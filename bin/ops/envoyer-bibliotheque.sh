#!/usr/bin/env bash
# À lancer DEPUIS VOTRE ORDINATEUR, dans le dossier web/ : envoie la bibliothèque du Mac
# (../livre-et-ressources/bibliotheque/) vers celle du site (var/bibliotheque/ sur le serveur),
# visible dans Admin › Bibliothèque.
#
# Rien n'est jamais effacé ni remplacé sur le serveur : seuls les fichiers absents y sont copiés.
# Une nouvelle version porte une nouvelle date dans son nom, elle s'ajoute donc à côté de l'ancienne.
# Réglages : bin/ops/hostinger.local (voir envoyer-hostinger.sh).
set -euo pipefail
cd "$(dirname "$0")/../.."

conf="bin/ops/hostinger.local"
[[ -f "$conf" ]] || { echo "Créez $conf (voir l'en-tête de envoyer-hostinger.sh)." >&2; exit 1; }
# shellcheck disable=SC1090
source "$conf"
: "${HOSTINGER_SSH:?}" "${HOSTINGER_DIR:?}"
HOSTINGER_PORT="${HOSTINGER_PORT:-65002}"

source_dir="../livre-et-ressources/bibliotheque"
[[ -d "$source_dir" ]] || { echo "Dossier introuvable : $source_dir" >&2; exit 1; }

rsync -rtv --ignore-existing -e "ssh -p $HOSTINGER_PORT" \
  --exclude='.*' --exclude='LISEZ-MOI.md' --exclude='Thumbs.db' \
  --rsync-path="mkdir -p $HOSTINGER_DIR/var/bibliotheque && rsync" \
  "$source_dir/" "$HOSTINGER_SSH:$HOSTINGER_DIR/var/bibliotheque/"
echo "Bibliothèque envoyée : voir https://kiinisawa.com/admin/bibliotheque"
