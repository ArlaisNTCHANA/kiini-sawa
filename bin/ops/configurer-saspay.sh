#!/usr/bin/env bash
# À lancer SUR LE SERVEUR, à la racine du projet : enregistre les deux secrets de SasPay dans .env.prod.local
# (saisie sans affichage), recompile la configuration et vérifie que la clé est acceptée par SasPay.
# Usage : bash bin/ops/configurer-saspay.sh
#   1. Clé d'API : tableau de bord SasPay › Clés d'API (sk_test_… pour le mode essai, sk_live_… pour le mode réel).
#      Le mode se déduit de la clé. En mode essai, seuls les administrateurs voient le paiement en ligne.
#   2. Secret de signature : tableau de bord SasPay › Webhooks, à la création de l'adresse
#      https://kiinisawa.com/paiement/saspay/avis (événements transaction.success, transaction.failed, transaction.cancelled).
#      SasPay ne le montre qu'une fois.
# Pour fermer le paiement en ligne : bash bin/ops/configurer-saspay.sh --retirer
set -euo pipefail
cd "$(dirname "$0")/../.."

PHP="${PHP:-php}"
run() { "$PHP" -d disable_functions= "$@"; }
[[ -f .env.prod.local ]] || { echo "Fichier .env.prod.local manquant." >&2; exit 1; }

write_env() {
  local tmp
  tmp=$(mktemp)
  grep -v -E '^SASPAY_(SECRET_KEY|WEBHOOK_SECRET)=' .env.prod.local > "$tmp" || true
  if [[ -n "${1:-}" ]]; then
    printf 'SASPAY_SECRET_KEY="%s"\nSASPAY_WEBHOOK_SECRET="%s"\n' "$1" "$2" >> "$tmp"
  fi
  mv "$tmp" .env.prod.local
  chmod 600 .env.prod.local
  export APP_ENV=prod
  run "$(command -v composer)" dump-env prod >/dev/null
  chmod 600 .env.local.php
  run bin/console cache:clear >/dev/null 2>&1
}

if [[ "${1:-}" == "--retirer" ]]; then
  write_env ""
  echo "Paiement en ligne SasPay fermé (secrets retirés). Le paiement déclaré à la main reste ouvert."
  exit 0
fi

read -r -s -p "Clé d'API SasPay (rien ne s'affiche, c'est normal) : " KEY
echo
[[ "$KEY" =~ ^sk_(test|live)_[A-Za-z0-9_-]+$ ]] || { echo "La clé doit commencer par sk_test_ ou sk_live_." >&2; exit 1; }
read -r -s -p "Secret de signature des webhooks (rien ne s'affiche) : " SIGNING
echo
[[ -n "$SIGNING" && "$SIGNING" != *'"'* && "$SIGNING" != *'$'* ]] || { echo "Secret vide ou invalide." >&2; exit 1; }

write_env "$KEY" "$SIGNING"
unset KEY SIGNING

run bin/console app:saspay:verifier --connexion
