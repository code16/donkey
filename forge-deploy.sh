# Forge deployment script for Donkey: paste into the site's "Deploy Script" in Forge (the site is only a reverse proxy, no git checkout).
# Triggered by the Release workflow (.github/workflows/images.yml) once the new images are on GHCR as `latest`.
set -euo pipefail
cd /services/donkey

# Pull the `latest` images and restart the stack; migrations run in the `migrate` service. Roll back with ./deploy.sh <older-sha>.
./deploy.sh latest
