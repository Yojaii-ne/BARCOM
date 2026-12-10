<?php
/**
 * The incident location, with coordinates found from what was typed.
 *
 * Uses OpenStreetMap's Nominatim, which needs no key and no account. As the
 * location is typed the page offers matching places; choosing one fills the
 * two hidden coordinate fields, and those are what the heat map plots.
 *
 * Typing an address and choosing nothing is allowed. A complaint must never
 * be blocked because a street could not be found — the case is filed with the
 * text alone and simply does not appear as a point on the map.
 *
 * Expects $locValue, $locLat, $locLng.
 */
$locValue = $locValue ?? '';
$locLat   = $locLat ?? '';
$locLng   = $locLng ?? '';
?>
<div class="field field-wide" data-geo>
  <label for="incident_location"><?= e(t('Incident location')) ?></label>

  <input class="input" type="text" id="incident_location" name="incident_location"
         value="<?= e($locValue) ?>" autocomplete="off" data-geo-input
         placeholder="<?= e(t('Street, landmark or sitio')) ?>">

  <input type="hidden" name="incident_lat" value="<?= e($locLat) ?>" data-geo-lat>
  <input type="hidden" name="incident_lng" value="<?= e($locLng) ?>" data-geo-lng>

  <div class="geo-results" data-geo-results hidden></div>

  <span class="row-note" data-geo-status>
    <?= $locLat !== '' && $locLng !== ''
          ? e(t('Pinned on the map.'))
          : e(t('Optional: pick a suggestion to pin this on the map.')) ?>
  </span>
</div>

<script>
(function () {
  var wrap = document.currentScript.previousElementSibling;
  while (wrap && !wrap.hasAttribute('data-geo')) { wrap = wrap.previousElementSibling; }
  if (!wrap) { return; }

  var input   = wrap.querySelector('[data-geo-input]');
  var lat     = wrap.querySelector('[data-geo-lat]');
  var lng     = wrap.querySelector('[data-geo-lng]');
  var results = wrap.querySelector('[data-geo-results]');
  var status  = wrap.querySelector('[data-geo-status]');
  if (!input || !lat || !lng || !results) { return; }

  var timer = null;

  /* Editing the text clears the pin: coordinates that no longer match what is
     written are worse than none, because the map would place the case
     somewhere the complaint never mentions. */
  input.addEventListener('input', function () {
    lat.value = ''; lng.value = '';
    if (status) { status.textContent = <?= json_encode(t('Optional: pick a suggestion to pin this on the map.')) ?>; }

    clearTimeout(timer);
    var q = input.value.trim();
    if (q.length < 4) { results.hidden = true; return; }

    /* Nominatim asks for no more than one request a second, so the typing is
       allowed to settle first. This is somebody else's free service. */
    timer = setTimeout(function () { search(q); }, 700);
  });

  function search(q) {
    var url = 'https://nominatim.openstreetmap.org/search'
            + '?format=json&limit=5&countrycodes=ph'
            + '&q=' + encodeURIComponent(q + ', Dasmariñas, Cavite');

    fetch(url, { headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : []; })
      .then(render)
      .catch(function () {
        /* Offline, or the service is down. The field keeps working as plain
           text; only the pin is lost. */
        results.hidden = true;
      });
  }

  function render(list) {
    results.innerHTML = '';
    if (!list || !list.length) { results.hidden = true; return; }

    list.forEach(function (p) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'geo-result';
      b.textContent = p.display_name;
      b.addEventListener('click', function () {
        input.value = p.display_name.split(',').slice(0, 3).join(',').trim();
        lat.value = p.lat;
        lng.value = p.lon;
        results.hidden = true;
        if (status) { status.textContent = <?= json_encode(t('Pinned on the map.')) ?>; }
      });
      results.appendChild(b);
    });
    results.hidden = false;
  }

  document.addEventListener('click', function (e) {
    if (!wrap.contains(e.target)) { results.hidden = true; }
  });
})();
</script>
