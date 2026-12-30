// Turns the state's town attributes into the ones this app uses.
// Usage: node describe-places.js <source.geojson> <out.geojson> <out-places.json>
const fs = require('fs');

const [, , sourceFile, geojsonFile, placesFile] = process.argv;

const EXPECTED_PLACES = 256;

// County FIPS codes, as in the source's CNTY field.
const COUNTIES = {
  1: 'Addison', 3: 'Bennington', 5: 'Caledonia', 7: 'Chittenden', 9: 'Essex',
  11: 'Franklin', 13: 'Grand Isle', 15: 'Lamoille', 17: 'Orange', 19: 'Orleans',
  21: 'Rutland', 23: 'Washington', 25: 'Windham', 27: 'Windsor',
};

// The source doesn't say what kind of place each one is. Every place not
// listed here is an organized town.
const KINDS = {
  'City': [
    'Barre City', 'Burlington', 'Essex Junction', 'Montpelier', 'Newport City',
    'Rutland City', 'Saint Albans City', 'South Burlington', 'Vergennes', 'Winooski',
  ],
  'Unorganized town': ['Averill', 'Ferdinand', 'Glastenbury', 'Lewis', 'Somerset'],
  'Gore': ["Avery's Gore", 'Buels Gore', "Warren's Gore"],
  'Grant': ["Warner's Grant"],
};

const kindByName = new Map(
  Object.entries(KINDS).flatMap(([kind, names]) => names.map((name) => [name, kind])),
);

const source = JSON.parse(fs.readFileSync(sourceFile, 'utf8'));
const places = {};

for (const feature of source.features) {
  const { TOWNGEOID: id, TOWNNAMEMC: name, CNTY: countyCode } = feature.properties;
  const county = COUNTIES[countyCode];
  if (!id || !name || !county || places[id]) {
    throw new Error(`Unexpected or duplicate place: ${JSON.stringify(feature.properties)}`);
  }
  places[id] = { name, kind: kindByName.get(name) ?? 'Town', county };
  feature.properties = { id, ...places[id] };
  delete feature.id;
}

const names = new Set(Object.values(places).map((place) => place.name));
const missing = [...kindByName.keys()].filter((name) => !names.has(name));
if (missing.length > 0) {
  throw new Error(`Not in the source under these names: ${missing.join(', ')}`);
}
if (names.size !== EXPECTED_PLACES) {
  throw new Error(`Expected ${EXPECTED_PLACES} distinct names, found ${names.size}`);
}

fs.writeFileSync(geojsonFile, JSON.stringify(source));
fs.writeFileSync(placesFile, JSON.stringify(places, null, 2) + '\n');
