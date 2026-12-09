<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Home sections (v3 Task 4): specialty tiles with icons and counts, the doctor carousel, the OPD band, scroll arrival, both languages.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

set_test_contact(db());
seed_sample_data(db());
$base = start_server();

function hs_x(string $html): DOMXPath
{
    $d = new DOMDocument();
    libxml_use_internal_errors(true);
    $d->loadHTML('<?xml encoding="utf-8"?>' . $html);
    libxml_clear_errors();
    return new DOMXPath($d);
}

function lang_as(?string $lang): void
{
    $_GET = $lang ? ['lang' => $lang] : [];
    $_COOKIE = [];
    i18n_reset();
}

function hs_c(string $c): string
{
    return 'contains(concat(" ", normalize-space(@class), " "), " ' . $c . ' ")';
}

test('every specialty in the database gets an icon that exists', function () {
    foreach (specialties() as $s) assert_true(isset(UI_ICONS[specialty_icon($s)]), $s['name'] . ' -> ' . specialty_icon($s));
    $map = ['Cardiologist' => 'heart', 'Paediatrician' => 'child', 'Dental Surgeon' => 'tooth', 'ENT Surgeon' => 'ear', 'Eye Surgeon' => 'eye',
        'Dermatologist' => 'skin', 'Obstetrician & Gynaecologist' => 'female', 'Radiologist' => 'scan', 'Neurologist' => 'brain',
        'Nephrologist' => 'kidney', 'Orthopaedic Surgeon' => 'bone', 'Chest Physician' => 'lungs', 'Gastroenterologist' => 'stomach',
        'Neonatologist' => 'baby', 'Resident Surgeon' => 'cross', 'Behavioural Clinic' => 'cross', 'General Physician' => 'stethoscope', 'Something Unheard Of' => 'cross'];
    foreach ($map as $name => $icon) assert_same($icon, specialty_icon(['name' => $name]), $name);
    foreach (['heart', 'stomach', 'brain', 'kidney', 'bone', 'baby', 'eye', 'ear', 'skin', 'lungs', 'tooth', 'female', 'child', 'scan', 'stethoscope', 'cross'] as $i) {
        assert_true(isset(UI_ICONS[$i]), "icon $i");
        assert_contains(icon($i), 'stroke-width="2"');
    }
});

foreach (['en', 'si'] as $lang) {
    test("home ($lang): a spec-tile per specialty in use (not the OPD), each with an icon badge, the name and the doctor count", function () use ($base, $lang) {
        $x = hs_x((new Client($base))->get("index.php?lang=$lang")->body);
        $opd = opd_specialty_id();
        $want = array_values(array_filter(specialties_in_use(), fn($s) => (int)$s['id'] !== $opd));
        assert_true(count($want) >= 3, 'sample data has specialties');
        $tiles = $x->query('//a[' . hs_c('spec-tile') . ']');
        assert_same(count($want), $tiles->length);
        lang_as($lang);
        foreach ($want as $i => $s) {
            $a = $tiles->item($i);
            assert_same('specialty.php?id=' . (int)$s['id'], $a->getAttribute('href'));
            assert_same(1, $x->query('.//span[' . hs_c('spec-tile__badge') . ']/svg[' . hs_c('icon') . ']', $a)->length, 'badge with an icon');
            assert_same(spec_name($s), trim($x->query('.//*[' . hs_c('spec-tile__name') . ']', $a)->item(0)->textContent));
            assert_same(tn('home.tile_doctors', (int)$s['doctor_count']), trim($x->query('.//*[' . hs_c('spec-tile__count') . ']', $a)->item(0)->textContent));
        }
        lang_as(null);
    });
}

test('doctor count wording: one doctor, several doctors, in both languages', function () {
    lang_as('en');
    assert_same('1 doctor', tn('home.tile_doctors', 1));
    assert_same('3 doctors', tn('home.tile_doctors', 3));
    lang_as('si');
    assert_true(str_contains(tn('home.tile_doctors', 3), '3') && tn('home.tile_doctors', 3) !== '3 doctors');
    lang_as(null);
});

test('home: the carousel has one doc-tile per active channelling doctor, with prev/next buttons that control the track', function () use ($base) {
    $x = hs_x((new Client($base))->get('index.php')->body);
    $car = $x->query('//*[' . hs_c('carousel') . '][@data-carousel]');
    assert_same(1, $car->length);
    $track = $x->query('.//*[' . hs_c('carousel__track') . ']', $car->item(0))->item(0);
    assert_true($track !== null && $track->getAttribute('id') !== '');
    $want = count(array_filter(doctors(), fn($d) => $d['booking_mode'] !== 'walkin'));
    $want = min($want, 12);
    assert_same($want, $x->query('./li[' . hs_c('doc-tile') . ']', $track)->length);
    foreach (['carousel__prev', 'carousel__next'] as $b) {
        $btn = $x->query('.//button[' . hs_c($b) . ']', $car->item(0))->item(0);
        assert_true($btn !== null, $b);
        assert_same($track->getAttribute('id'), $btn->getAttribute('aria-controls'));
        assert_same('button', $btn->getAttribute('type'));
        assert_true(trim($btn->getAttribute('aria-label')) !== '', "$b has a name");
    }
    assert_true($x->query('.//li[' . hs_c('doc-tile') . ']//*[' . hs_c('shield--lg') . ']', $car->item(0))->length === $want, 'large avatars');
    assert_true($x->query('//a[@href="doctors.php"][' . hs_c('home-head__link') . ']')->length >= 1, 'All doctors link');
});

test('home: carousel cards are keyboard reachable: one name link and one action each, in order', function () use ($base) {
    $x = hs_x((new Client($base))->get('index.php')->body);
    foreach ($x->query('//ul[' . hs_c('carousel__track') . ']/li') as $li) {
        assert_same(1, $x->query('.//*[' . hs_c('doc-tile__name') . ']/a', $li)->length);
        assert_same(1, $x->query('.//a[' . hs_c('doc-tile__action') . ']', $li)->length);
        assert_same(0, $x->query('.//*[@tabindex]', $li)->length, 'no stray tabindex');
    }
});

test('home: the OPD band is a light (sky) section with "OPD open 24 hours", the duty doctor and the walk-in note', function () use ($base) {
    foreach (['en', 'si'] as $lang) {
        $x = hs_x((new Client($base))->get("index.php?lang=$lang")->body);
        $band = $x->query('//section[' . hs_c('opd-band') . '][' . hs_c('section--sky') . ']');
        assert_same(1, $band->length, "$lang band");
        lang_as($lang);
        assert_contains($band->item(0)->textContent, t('home.opd_title'));
        assert_contains($band->item(0)->textContent, t('home.opd_walkin'));
        assert_same(1, $x->query('.//a[contains(@href,"opd.php")]', $band->item(0))->length);
        assert_contains($band->item(0)->textContent, t('home.opd_today'));
        lang_as(null);
    }
});

test('home: order is hero, board, tiles, doctors, OPD band, services, IHT, about, tips, find us', function () use ($base) {
    $b = (new Client($base))->get('index.php')->body;
    $last = -1;
    foreach (['home-hero', 'class="board"', 'id="specialties-title"', 'id="specialists-title"', 'opd-band', 'id="services-title"', 'id="iht-title"', 'id="about-title"', 'id="tips-title"', 'id="find-title"'] as $m) {
        $p = strpos($b, $m);
        assert_true($p !== false && $p > $last, "$m in order");
        $last = $p;
    }
});

test('home: only grouped items arrive; no heading, text block or button does', function () use ($base) {
    $x = hs_x((new Client($base))->get('index.php')->body);
    assert_same(0, $x->query('//*[' . hs_c('arrive') . '][self::h1 or self::h2 or self::h3 or self::p or self::a[' . hs_c('btn') . '] or self::section]')->length);
    assert_true($x->query('//li[' . hs_c('arrive') . ']/a[' . hs_c('spec-tile') . ']')->length > 0, 'tiles arrive');
    assert_same(0, $x->query('//li[' . hs_c('doc-tile') . '][' . hs_c('arrive') . ']')->length, 'carousel cards swipe sideways; they do not arrive on the vertical timeline');
    assert_true($x->query('//article[' . hs_c('post-card') . '][' . hs_c('arrive') . ']')->length > 0, 'post cards arrive');
});

test('CSS: arrival only inside @supports animation-timeline and no-preference; tiles invert on hover and focus-visible; no transform on .btn', function () {
    $css = file_get_contents(dirname(__DIR__) . '/assets/css/fc-pages.css') . file_get_contents(dirname(__DIR__) . '/assets/css/fc-components.css');
    assert_true((bool)preg_match('~@supports \(animation-timeline: view\(\)\) \{\s*@media \(prefers-reduced-motion: no-preference\) \{[^@]*?\.arrive \{[^}]*animation-timeline: view\(\)~s', $css), 'arrive guard');
    assert_true((bool)preg_match('~@keyframes fc-arrive \{ from \{ opacity: \.001; transform: translateY\(16px\); \} \}~', $css), 'keyframes');
    assert_same(1, substr_count($css, 'animation-timeline: view();'), 'one timeline use');
    assert_true((bool)preg_match('~\.spec-tile:hover[^{]*\{[^}]*background: var\(--ink\)~s', $css), 'hover fill');
    assert_true((bool)preg_match('~\.spec-tile:focus-visible[^{]*\{[^}]*background: var\(--ink\)~s', $css), 'focus fill');
    assert_true((bool)preg_match('~\.spec-tile:active[^{]*\{[^}]*inset~s', $css), 'inset press');
    assert_true((bool)preg_match('~\.carousel__track \{[^}]*scroll-snap-type: x mandatory~s', $css), 'snap');
    assert_not_contains($css, '.btn:hover { transform');
});

test('carousel markup: the buttons start disabled and site.js wires [data-carousel] (behaviour is in ui-check)', function () use ($base) {
    $src = file_get_contents(dirname(__DIR__) . '/index.php');
    assert_contains($src, 'carousel__prev');
    assert_true((bool)preg_match('~carousel__prev[^\n]* disabled>~', $src), 'prev starts disabled');
    $js = file_get_contents(dirname(__DIR__) . '/assets/js/site.js');
    assert_contains($js, 'data-carousel');
});

foreach (['en', 'si'] as $lang) {
    test("home ($lang): service tiles for Health checks and the lab report, each with an icon and a one-line sub-text", function () use ($base, $lang) {
        lang_as($lang);
        $x = hs_x((new Client($base))->get("index.php?lang=$lang")->body);
        // no packages yet, so Health checks says "Coming soon"
        foreach (['health-checks.php' => ['nav.health', health_packages() ? 'home.health_sub' : 'home.health_soon'], 'reports.php' => ['home.report', 'home.report_sub']] as $href => [$title, $sub]) {
            $a = $x->query('//*[' . hs_c('home-actions') . ']/a[' . hs_c('home-action') . '][@href="' . $href . '"]');
            assert_same(1, $a->length, $href);
            assert_same(1, $x->query('.//svg', $a->item(0))->length, "$href icon");
            assert_same(t($title), trim($x->query('.//*[' . hs_c('home-action__title') . ']', $a->item(0))->item(0)->textContent));
            assert_same(t($sub), trim($x->query('.//*[' . hs_c('home-action__sub') . ']', $a->item(0))->item(0)->textContent));
        }
    });
}

test('home: Emergency stays the third tile, before Health checks and the lab report', function () use ($base) {
    $x = hs_x((new Client($base))->get('index.php')->body);
    $hrefs = [];
    foreach ($x->query('//*[' . hs_c('home-actions') . ']/a') as $a) $hrefs[] = $a->getAttribute('href');
    assert_true(str_starts_with($hrefs[2] ?? '', 'tel:'), 'third tile is the emergency call: ' . implode(' ', $hrefs));
    assert_same(['doctors.php', 'health-checks.php', 'reports.php'], array_slice($hrefs, 3), 'then online channelling, health checks and reports');
});
