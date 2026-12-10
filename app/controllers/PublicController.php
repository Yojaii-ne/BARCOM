<?php
/**
 * PublicController — the landing page and its anchor sections.
 * Nothing here requires a session.
 */
class PublicController extends Controller
{
    /**
     * The web app manifest, with every link written out in full
     * (https://your-domain/public/images/pwa/icon-192.png).
     *
     * public/manifest.json uses relative links. Browsers resolve those against
     * the manifest, but PWABuilder resolves them against the address typed
     * into it — so with "https://barcom.online/" it looked for the icons at
     * /images/pwa/... and reported "Fix the links to your icons". Full links
     * cannot be misread, wherever the site is installed.
     */
    public function manifest(): void
    {
        $data = json_decode((string) @file_get_contents(APP_ROOT . '/public/manifest.json'), true) ?: [];

        $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
               || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
               || (int) ($_SERVER['SERVER_PORT'] ?? 80) === 443;
        $host   = preg_replace('/[^A-Za-z0-9.:\-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $local  = preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host);
        $origin = ($https || !$local ? 'https' : 'http') . '://' . $host;
        $base   = $origin . rtrim(BASE_URL, '/') . '/';
        $abs    = fn(string $u) => preg_match('#^https?://#', $u) ? $u : $base . ltrim(preg_replace('#^\./#', '', $u), '/');

        foreach (['id', 'start_url', 'scope'] as $k) {
            if (isset($data[$k])) $data[$k] = $abs((string) $data[$k]);
        }
        // Only files that are really on the server are listed: an icon that
        // is missing (a folder not uploaded) answers 404, and PWABuilder then
        // fails the whole manifest. The app logo stands in if none are there.
        $exists = fn(string $u) => preg_match('#^https?://#', $u)
            || is_file(APP_ROOT . '/public/' . ltrim(preg_replace('#^\./#', '', strtok($u, '?')), '/'));

        foreach (['icons', 'screenshots'] as $list) {
            $data[$list] = array_values(array_filter($data[$list] ?? [], fn($img) => $exists((string) ($img['src'] ?? ''))));
        }
        if (!$data['icons']) {
            foreach ([['images/barcom-logo-512.png', '512x512'], ['images/apple-touch-icon.png', '180x180']] as [$src, $size]) {
                if ($exists($src)) {
                    $data['icons'][] = ['src' => $src, 'sizes' => $size, 'type' => 'image/png', 'purpose' => 'any'];
                }
            }
        }
        if (!$data['screenshots']) unset($data['screenshots']);
        $firstIcon = $data['icons'][0] ?? null;

        foreach (['icons', 'screenshots'] as $list) {
            foreach ($data[$list] ?? [] as $i => $img) {
                $data[$list][$i]['src'] = $abs((string) $img['src']);
            }
        }
        foreach ($data['shortcuts'] ?? [] as $i => $sc) {
            $data['shortcuts'][$i]['url'] = $abs((string) $sc['url']);
            $icons = array_values(array_filter($sc['icons'] ?? [], fn($img) => $exists((string) ($img['src'] ?? ''))));
            if (!$icons && $firstIcon) {
                $icons = [['src' => $firstIcon['src'], 'sizes' => $firstIcon['sizes'], 'type' => 'image/png']];
            }
            foreach ($icons as $j => $img) {
                $icons[$j]['src'] = $abs((string) $img['src']);
            }
            if ($icons) $data['shortcuts'][$i]['icons'] = $icons; else unset($data['shortcuts'][$i]['icons']);
        }

        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        header('Access-Control-Allow-Origin: *');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }

    public function landing(): void
    {
        // Everyone sees the landing page, signed in or not.
        //
        // It used to send a signed-in visitor straight to their dashboard,
        // which made the public face of the barangay — the announcements, the
        // guides, the analytics — unreachable the moment somebody logged in:
        // a resident who wanted to read a bulletin had to log out to see it.
        // The way onward is the profile menu in the header.

        $this->view('public/landing', [
            'title'      => 'BARCOM — Barangay Complaint Management',
            'stats'      => $this->publicStats(),
            'preview'    => $this->publicPreview(),
        ], 'public');
    }

    public function about(): void      { $this->section('about',     'About'); }
    public function mission(): void    { $this->section('mission',   'Mission'); }
    public function analytics(): void
    {
        // One model behind both pages, so Analytics and Reports can never
        // disagree about a number. The filters are read here and passed
        // straight through; nothing is computed in the controller.
        $period = in_array($_GET['period'] ?? '', Analytics::PERIODS, true)
                ? $_GET['period'] : 'Monthly';

        $opts = [
            'period'      => $period,
            'start'       => trim($_GET['start'] ?? ''),
            'end'         => trim($_GET['end'] ?? ''),
            'category'    => (int) ($_GET['category'] ?? 0) ?: '',
            'record_type' => in_array($_GET['record_type'] ?? '', ['complaint','incident'], true)
                           ? $_GET['record_type'] : 'both',
        ];

        $scopeId = (int) ($_GET['barangay'] ?? 0) ?: null;

        // The public layout, explicitly.
        //
        // view() defaults to the app layout, which is for signed-in users and
        // now redirects when there is nobody signed in — so this page, which
        // exists precisely for visitors who have not logged in, sent them to
        // the log-in screen instead.
        // Built once: this runs every analytics query, and it was being
        // called a second time just to feed the map.
        $analyticsData = Analytics::build($period, $scopeId, $opts);

        $this->view('public/analytics', [
            'title'      => 'Analytics — BARCOM',
            'tier'       => 'client',
            'period'     => $period,
            'opts'       => $opts,
            'scopeId'    => $scopeId,
            'barangays'  => (new Barangay())->active(),
            'categories' => (new Category())->active(),
            'analytics'  => $analyticsData,
            // Barangay figures with coordinates, for the map.
            'mapPoints'  => Analytics::mapPoints($analyticsData['geographic'] ?? [],
                Analytics::range($period, $opts['start'] ?? null, $opts['end'] ?? null)),
        ], 'public');
    }

    /**
     * Aggregate figures only — never anything that identifies a complainant.
     */
    /**
     * The figures on the landing page.
     *
     * Real counts from the database, never placeholders. The design brief
     * offered mock values; a public page quoting invented numbers for a
     * government service is exactly the thing that erodes the trust the page
     * exists to build, so what is shown here is what the system holds.
     *
     * The old version counted `status IN ('Resolved','Settled','Closed')` —
     * vocabulary the system stopped using at the eleven-stage rebuild — so
     * its "resolved" figure had been silently wrong.
     */
    /**
     * Change the language and return to where the person was.
     *
     * POST, because it changes something. Returning to the same page matters
     * more than it sounds: somebody halfway down the settings page who
     * switches to Filipino should still be looking at the settings page, not
     * be dropped on a dashboard.
     */
    public function setLanguage(): void
    {
        $this->requirePost();

        $code = (string) ($_POST['language'] ?? '');

        if (!Lang::set($code)) {
            Session::flash('error', 'Hindi kilalang wika.');
        }

        // Only a path from this site, never a full URL somebody supplied:
        // an open redirect is an easy thing to leave in a form like this.
        $back = (string) ($_POST['back'] ?? '');
        $safe = $back !== '' && str_starts_with($back, '/') && !str_starts_with($back, '//');

        if ($safe) {
            header('Location: ' . $back);
            exit;
        }

        $this->redirect(Auth::check() ? Auth::homeRoute() : 'landing');
    }

    private function publicStats(): array
    {
        try {
            return [
                'barangays' => (int) Database::scalar(
                    "SELECT COUNT(*) FROM barangays WHERE is_active = 1"),
                'total'     => (int) Database::scalar(
                    "SELECT COUNT(*) FROM complaints"),
                // Reached a decision: disposed of, or filed in the archive.
                'processed' => (int) Database::scalar(
                    "SELECT COUNT(*) FROM complaints WHERE phase IN ('Disposed','Archived')"),
                'resolved'  => (int) Database::scalar(
                    "SELECT COUNT(*) FROM complaints
                      WHERE phase IN ('Disposed','Archived') AND sub_status = 'Resolved'"),
            ];
        } catch (Throwable $e) {
            return ['barangays' => 0, 'total' => 0, 'processed' => 0, 'resolved' => 0];
        }
    }

    /**
     * A small public preview of the analytics, for the landing page.
     *
     * Only what the public analytics page already shows: counts by category
     * and by barangay, and the shape of the trend. Built through the same
     * model so the preview cannot disagree with the page it links to, and
     * reduced here to the public-safe parts — no operational figures leave
     * this method.
     */
    private function publicPreview(): array
    {
        try {
            $a = Analytics::build('Annually', null, [
                'start' => date('Y-m-d', strtotime('-11 months', strtotime(date('Y-m-01')))),
                'end'   => date('Y-m-t'),
            ]);
        } catch (Throwable $e) {
            return ['categories' => [], 'barangays' => [], 'trend' => [], 'range' => ''];
        }

        // Every month in the window, including the empty ones. The query only
        // returns months that had cases, so a quiet month simply vanished and
        // the chart closed the gap — twelve months drawn as nine, with nothing
        // to show that three were missing.
        $byMonth = [];
        foreach ($a['trend']['points'] as $pt) {
            $byMonth[$pt['bucket']] = (int) $pt['total_'];
        }
        $months = ['Ene','Peb','Mar','Abr','May','Hun','Hul','Ago','Set','Okt','Nob','Dis'];
        $trend  = [];
        $cursor = new DateTimeImmutable(date('Y-m-01', strtotime($a['range']['start'])));
        $last   = new DateTimeImmutable(date('Y-m-01', strtotime($a['range']['end'])));
        while ($cursor <= $last) {
            $key     = $cursor->format('Y-m');
            $trend[] = [
                'bucket' => $key,
                'label'  => $months[(int) $cursor->format('n') - 1],
                'total_' => $byMonth[$key] ?? 0,
            ];
            $cursor = $cursor->modify('+1 month');
        }

        return [
            'range'      => $a['range']['label'],
            'categories' => array_slice($a['categories']['rows'], 0, 5),
            'barangays'  => array_map(static fn ($g) => [
                'barangay'  => $g['barangay'],
                'validated' => (int) $g['validated'],
                'share'     => $g['share'],
            ], $a['geographic']),
            'trend'      => $trend,
        ];
    }
}
