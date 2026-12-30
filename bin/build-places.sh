#!/usr/bin/env bash
# Rebuilds the map data from the State of Vermont's official town boundaries:
#   public/data/places.geojson  simplified shapes for the map
#   data/places.json            id => name, kind and county, for the server
#
# Only needed when a boundary, name or municipality changes. Needs curl and Docker.
set -euo pipefail
cd "$(dirname "$0")/.."

source_url='https://services1.arcgis.com/BkFxaEFNwHqX3tAw/arcgis/rest/services/FS_VCGI_OPENDATA_Boundary_BNDHASH_poly_towns_SP_v1/FeatureServer/0/query?where=1%3D1&outFields=TOWNGEOID,TOWNNAMEMC,CNTY&outSR=4326&geometryPrecision=6&f=geojson'

work=var/build
mkdir -p "$work"
curl -fsSL "$source_url" -o "$work/towns.geojson"

# Neighbors' borders don't quite match in the source. Snapping and cleaning
# closes the gaps, which would otherwise show as doubled lines.
docker run --rm -v "$PWD/$work:/work" -v "$PWD/bin/describe-places.js:/describe-places.js:ro" -w /work node:22-alpine sh -c '
  node /describe-places.js towns.geojson described.geojson places.json &&
  npx --yes mapshaper@0.6.102 -i described.geojson snap-interval=0.0003 \
    -clean gap-fill-area=2km2 \
    -simplify 25% keep-shapes \
    -o places.geojson format=geojson precision=0.0001'

mv "$work/places.geojson" public/data/places.geojson
mv "$work/places.json" data/places.json
rm -r "$work"
