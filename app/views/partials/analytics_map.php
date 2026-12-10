<?php
/**
 * Where cases are reported, on OpenStreetMap.
 *
 * Leaflet and OSM tiles: no account, no API key, nothing to expire. The
 * previous version needed a MapTiler key, and when the key was missing or
 * wrong the map simply did not appear with no way to tell why — a class of
 * failure this removes rather than fixes.
 *
 * Each barangay is drawn in the colour of the category most reported there,
 * sized by how many cases it has. The popup lists every category with its
 * own colour, because one circle cannot honestly show nine numbers.
 *
 * Only barangays with coordinates are plotted. One without them is left off
 * rather than placed somewhere plausible: a map asserts a location far more
 * strongly than a table does, and a guess there is a lie about a real place.
 */
$cfg = (new Configuration())->group('map');

// No switch.
//
// It was an on/off setting for something nobody would want off, and its only
// real effect was to hide the map silently when it was left at its default —
// which is exactly the confusion it caused. OpenStreetMap costs nothing and
// needs no account, so there is nothing to protect by hiding it.
//
// The section still steps aside when there is genuinely nothing to draw, and
// says why rather than showing an empty frame.

$points = array_values(array_filter($mapPoints ?? [], static fn ($p) =>
    $p['latitude'] !== null && $p['longitude'] !== null));

$legend = Analytics::categoryColors();
$tiles  = trim((string) ($cfg['tile_url'] ?? '')) ?: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
$attrib = trim((string) ($cfg['tile_attribution'] ?? '')) ?: '&copy; OpenStreetMap contributors';
$max    = $points ? max(array_map(static fn ($p) => (int) $p['cases'], $points)) : 0;
?>
<section class="box">
  <div class="section-head">
    <h6 style="margin:0"><?= e(t('Where cases are reported')) ?></h6>
    <span class="row-meta">
      <?= count($points) ?> <?= e(t('barangays plotted')) ?>
    </span>
  </div>

  <?php if (!$points): ?>
    <?php // Said plainly, rather than showing an empty map. The reader needs
          // to know it is missing data, not that there is nothing to report. ?>
    <div class="empty">
      <p class="empty-title"><?= e(t('No barangay has coordinates yet.')) ?></p>
      <p class="empty-note">
        <?= e(t('Add them in Barangays, or file a case and pick a location suggestion. Only barangays with coordinates appear on the map.')) ?>
      </p>
    </div>
  <?php else: ?>
    <div id="an-map" class="an-map" role="img"
         aria-label="<?= e(t('Map of where cases are reported, by barangay')) ?>"></div>

    <div class="map-legend">
      <?php foreach ($legend as $l): ?>
        <span class="map-legend-item">
          <span class="map-legend-dot" style="background:<?= e($l['color']) ?>"></span>
          <?= e($l['name']) ?>
        </span>
      <?php endforeach; ?>
    </div>

    <p class="row-note" style="margin:0">
      <?= e(t('Each barangay is shown in the colour of the category most reported there, sized by the number of cases. A higher count does not mean a place is more dangerous — it may mean people there report more readily.')) ?>
    </p>

    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script>
    (function () {
      var el = document.getElementById('an-map');
      /* No Leaflet — offline, or the CDN is blocked. The section removes
         itself rather than leaving an empty grey box on the page. */
      if (!el || typeof L === 'undefined') {
        if (el) { el.closest('section').remove(); }
        return;
      }

      var points = <?= json_encode($points, JSON_UNESCAPED_UNICODE) ?>;
      var max    = <?= (int) $max ?>;

      try {
        var map = L.map(el, { scrollWheelZoom: false });

        L.tileLayer(<?= json_encode($tiles) ?>, {
          maxZoom: 18,
          attribution: <?= json_encode($attrib) ?>
        }).addTo(map);

        var bounds = [];

        points.forEach(function (p) {
          var n     = Number(p.cases) || 0;
          var share = max > 0 ? n / max : 0;
          /* Radius in metres, so the circle keeps its real size as the map is
             zoomed — a barangay's share of reports is a fact about an area,
             not about how close the reader has zoomed in. */
          var radius = 220 + Math.round(share * 700);

          var circle = L.circle([p.latitude, p.longitude], {
            radius: radius,
            color: '#333',          /* an outline, so white still reads */
            weight: 1,
            fillColor: p.color,
            fillOpacity: 0.65
          }).addTo(map);

          var rows = (p.categories || []).map(function (c) {
            return '<span style="display:flex;align-items:center;gap:6px">'
                 + '<span style="width:10px;height:10px;border:1px solid #333;'
                 + 'background:' + c.color + ';display:inline-block"></span>'
                 + c.category + ' — ' + c.n + '</span>';
          }).join('');

          circle.bindPopup(
            '<strong>' + p.name + '</strong><br>' + n + (n === 1 ? ' case' : ' cases')
            + (rows ? '<div style="margin-top:6px;display:flex;flex-direction:column;gap:3px">'
                      + rows + '</div>' : ''));

          bounds.push([p.latitude, p.longitude]);
        });

        if (bounds.length > 1) {
          map.fitBounds(bounds, { padding: [40, 40], maxZoom: 14 });
        } else if (bounds.length === 1) {
          map.setView(bounds[0], 14);
        }

        /* Scroll-wheel zoom is off so the page still scrolls past the map;
           clicking turns it on for anyone who wants it. */
        map.on('click', function () { map.scrollWheelZoom.enable(); });
      } catch (e) {
        el.closest('section').remove();
      }
    })();
    </script>
  <?php endif; ?>
</section>
