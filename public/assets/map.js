/* global L */

const LABEL_MIN_ZOOM = 10;

const mapElement = document.getElementById('map');
const panel = document.getElementById('panel');
const form = document.getElementById('visit-form');
const find = document.getElementById('find');
const { editable, csrfToken, visits: savedVisits } = JSON.parse(document.getElementById('page-data').textContent);

const visits = new Map(Object.entries(savedVisits)); // place ID => { visitedOn, notes }
const layers = new Map(); // place ID => Leaflet layer
let selectedId = null;

const map = L.map(mapElement, { zoomSnap: 0.25, minZoom: 6, maxZoom: 14 });
map.attributionControl.addAttribution('Boundaries: <a href="https://geodata.vermont.gov/">VCGI</a>');

function placeOf(id) {
  return layers.get(id).feature.properties;
}

function showOnMap(id) {
  const element = layers.get(id).getElement();
  element.classList.toggle('visited', visits.has(id));
  element.classList.toggle('selected', id === selectedId);
}

function formatDate(isoDate) {
  // Without a time zone, a bare date would be read as UTC and could show the day before.
  return new Date(`${isoDate}T00:00:00`).toLocaleDateString(undefined, { dateStyle: 'long' });
}

function hasUnsavedChanges() {
  if (!editable || selectedId === null) {
    return false;
  }
  const visit = visits.get(selectedId);
  return form.visitedOn.value !== (visit?.visitedOn ?? '') || form.notes.value.trim() !== (visit?.notes ?? '');
}

function showDetails() {
  const place = placeOf(selectedId);
  const visit = visits.get(selectedId);

  document.getElementById('place-name').textContent = place.name;
  document.getElementById('place-kind').textContent = `${place.kind} in ${place.county} County`;
  document.getElementById('place-status').textContent = visit
    ? `Visited${visit.visitedOn ? ` ${formatDate(visit.visitedOn)}` : ''}`
    : 'Not visited yet';

  if (editable) {
    form.visitedOn.value = visit?.visitedOn ?? '';
    form.notes.value = visit?.notes ?? '';
    document.getElementById('save').textContent = visit ? 'Save changes' : 'Mark as visited';
    document.getElementById('remove').hidden = !visit;
    showError(null);
  }
}

function select(id) {
  if (id === selectedId) {
    return;
  }
  if (hasUnsavedChanges() && !window.confirm(`Discard your unsaved changes to ${placeOf(selectedId).name}?`)) {
    find.value = selectedId;
    return;
  }

  const previousId = selectedId;
  selectedId = id;
  if (previousId !== null) {
    showOnMap(previousId);
  }

  find.value = id ?? '';
  panel.classList.toggle('open', id !== null);
  document.getElementById('hint').hidden = id !== null;
  document.getElementById('details').hidden = id === null;
  if (id !== null) {
    showOnMap(id);
    layers.get(id).bringToFront(); // so that neighbors don't cover its outline
    showDetails();
  }
}

function showError(message) {
  const error = document.getElementById('visit-error');
  error.textContent = message ?? '';
  error.hidden = message === null;
}

async function send(method, id, body) {
  let response;
  try {
    response = await fetch(`/visits/${id}`, {
      method,
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
      body: body && JSON.stringify(body),
      redirect: 'manual',
    });
  } catch {
    throw new Error('Couldn’t reach the server. Check your connection and try again.');
  }
  if (response.status === 422) {
    throw new Error((await response.json()).error);
  }
  if (response.type === 'opaqueredirect' || response.status === 403) {
    throw new Error('You’ve been signed out. Copy any notes you want to keep, then reload the page to sign in.');
  }
  if (!response.ok) {
    throw new Error('The server couldn’t save that. Try again in a moment.');
  }
  return response.status === 204 ? null : response.json();
}

/** Sends a change to the selected place, then shows the result. */
async function change(method, body) {
  const id = selectedId;
  const buttons = form.querySelectorAll('button');
  buttons.forEach((button) => { button.disabled = true; });
  showError(null);
  try {
    const visit = await send(method, id, body);
    if (visit) {
      visits.set(id, visit);
    } else {
      visits.delete(id);
    }
    showOnMap(id);
    document.querySelector('#progress strong').textContent = visits.size;
    if (id === selectedId) {
      showDetails();
    }
  } catch (error) {
    showError(error.message);
  } finally {
    buttons.forEach((button) => { button.disabled = false; });
  }
}

function addPlaces(geojson) {
  const labels = L.layerGroup();

  const places = L.geoJSON(geojson, {
    style: { className: 'place', weight: 1 },
    onEachFeature(feature, layer) {
      const { id, name } = feature.properties;
      layers.set(id, layer);
      layer.bindTooltip(() => name + (visits.has(id) ? ' (visited)' : ''), { sticky: true });
      layer.on('click', () => select(id));
    },
  });

  // Set the view before adding anything, so that the map opens there directly
  // instead of animating, which would make it ignore an early "find".
  map.fitBounds(places.getBounds());
  map.setMaxBounds(places.getBounds().pad(0.5));
  places.addTo(map);

  for (const [id, layer] of layers) {
    showOnMap(id);
    L.tooltip({ permanent: true, direction: 'center', className: 'place-label', interactive: false })
      .setLatLng(layer.getCenter())
      .setContent(placeOf(id).name)
      .addTo(labels);
  }

  const showLabelsWhenClose = () => {
    if (map.getZoom() >= LABEL_MIN_ZOOM) {
      labels.addTo(map);
    } else {
      labels.remove();
    }
  };
  map.on('zoomend', showLabelsWhenClose);
}

find.addEventListener('change', () => {
  const id = find.value || null;
  select(id);
  if (id !== null && id === selectedId) {
    map.fitBounds(layers.get(id).getBounds(), { maxZoom: 11, padding: [40, 40] });
  }
});
document.getElementById('close').addEventListener('click', () => select(null));
window.addEventListener('beforeunload', (event) => {
  if (hasUnsavedChanges()) {
    event.preventDefault();
  }
});
new ResizeObserver(() => map.invalidateSize()).observe(mapElement);

if (editable) {
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    change('PUT', { visitedOn: form.visitedOn.value, notes: form.notes.value });
  });
  document.getElementById('remove').addEventListener('click', () => {
    const { visitedOn, notes } = visits.get(selectedId);
    if (!(visitedOn || notes) || window.confirm('Remove this visit, with its date and notes?')) {
      change('DELETE');
    }
  });
}

try {
  const response = await fetch(mapElement.dataset.placesUrl);
  if (!response.ok) {
    throw new Error(`Places: HTTP ${response.status}`);
  }
  addPlaces(await response.json());
} catch (error) {
  document.getElementById('hint').textContent = 'The map couldn’t be loaded. Reload the page to try again.';
  panel.classList.add('open');
  find.disabled = true;
  throw error;
}
