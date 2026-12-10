#!/usr/bin/env bash
# À lancer SUR LE SERVEUR, à la racine du projet : enregistre les secrets de SasPay dans .env.prod.local
# (saisie sans affichage), recompile la configuration et vérifie que la clé est acceptée par SasPay.
# Usage : bash bin/ops/configurer-saspay.sh
#   1. Clé d'API : tableau de bord SasPay › Clés d'API (sk_test_… pour le mode essai, sk_live_… pour le mode réel).
#      Le mode se déduit de la clé. En mode essai, seuls les administrateurs voient le paiement en ligne.
#   2. Secret de signature : tableau de bord SasPay › Webhooks, à la création de l'adresse
#      https://kiinisawa.com/paiement/saspay/avis (événements transaction.success, transaction.failed, transaction.cancelled).
#      SasPay ne le montre qu'une fois.
#   Chaque question accepte une réponse vide : la valeur déjà enregistrée est gardée. On peut donc poser la clé seule
#   d'abord (elle est vérifiée ; le paiement en ligne reste fermé), puis relancer le script pour ajouter le secret.
# Pour fermer le paiement en ligne : bash bin/ops/configurer-saspay.sh --retirer
set -euo pipefail
cd "$(dirname "$0")/../.."

PHP="${PHP:-php}"
run() { "$PHP" -d disable_functions= "$@"; }
[[ -f .env.prod.local ]] || { echo "Fichier .env.prod.local manquant." >&2; exit 1; }

# Valeur déjà enregistrée (sans l'afficher)
current() { grep -E "^$1=" .env.prod.local | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' || true; }

write_env() {
  local tmp
  tmp=$(mktemp)
  grep -v -E '^SASPAY_(SECRET_KEY|WEBHOOK_SECRET)=' .env.prod.local > "$tmp" || true
  [[ -n "${1:-}" ]] && printf 'SASPAY_SECRET_KEY="%s"\n' "$1" >> "$tmp"
  [[ -n "${2:-}" ]] && printf 'SASPAY_WEBHOOK_SECRET="%s"\n' "$2" >> "$tmp"
  mv "$tmp" .env.prod.local
  chmod 600 .env.prod.local
  export APP_ENV=prod
  run "$(command -v composer)" dump-env prod >/dev/null
  chmod 600 .env.local.php
  run bin/console cache:clear >/dev/null 2>&1
}

if [[ "${1:-}" == "--retirer" ]]; then
  write_env "" ""
  echo "Paiement en ligne SasPay fermé (secrets retirés). Le paiement déclaré à la main reste ouvert."
  exit 0
fi

OLD_KEY=$(current SASPAY_SECRET_KEY)
OLD_SIGNING=$(current SASPAY_WEBHOOK_SECRET)

hint() { [[ -n "$1" ]] && echo " (Entrée seule : garder celle déjà enregistrée)" || true; }
read -r -s -p "Clé d'API SasPay$(hint "$OLD_KEY") — rien ne s'affiche, c'est normal : " KEY
echo
KEY="${KEY:-$OLD_KEY}"
[[ "$KEY" =~ ^sk_(test|live)_[A-Za-z0-9_-]+$ ]] || { echo "La clé doit commencer par sk_test_ ou sk_live_. Rien n'a été changé." >&2; exit 1; }

read -r -s -p "Secret de signature du webhook$(hint "$OLD_SIGNING") — vide si vous ne l'avez pas encore : " SIGNING
echo
SIGNING="${SIGNING:-$OLD_SIGNING}"
if [[ "$SIGNING" == *'"'* || "$SIGNING" == *'$'* ]]; then echo "Secret invalide. Rien n'a été changé." >&2; exit 1; fi

write_env "$KEY" "$SIGNING"
unset KEY SIGNING OLD_KEY OLD_SIGNING

run bin/console app:saspay:verifier --connexion
