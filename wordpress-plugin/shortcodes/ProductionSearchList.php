<?php

namespace app\espai\wordpress;

require_once __DIR__ . '/ScreeningFilters.php';
require_once __DIR__ . '/SubjectFilters.php';
require_once __DIR__ . '/GradeFilters.php';
require_once __DIR__ . '/SchoolFilters.php';

class ProductionSearchList {

  public static function init() {
    add_shortcode('espaiproductionsearch', array(get_called_class(), 'do_shortcode'));
    // Start the public search before the expensive page-builder hooks.
    add_action('init', [self::class, 'startPublicSearch'], -1000);
  }

  /** Before the main query, accept only the exact public page linked by the front page filter. */
  public static function startPublicSearch() {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || is_admin() || wp_doing_ajax()
        || wp_doing_cron() || wp_is_json_request() || is_user_logged_in() || (is_multisite() && ms_is_switched())
        || (defined('REST_REQUEST') && REST_REQUEST) || (defined('WP_CLI') && WP_CLI)) {
      return;
    }
    $path = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
    if (!preg_match('~^/[a-z0-9]+(?:-[a-z0-9]+)*/$~D', $path)) {
      return;
    }
    foreach (array_keys($_GET) as $key) {
      if (!preg_match('/^(?:q_keyword|venue|[fs]_[a-zA-Z0-9_]+)$/D', $key)) {
        return;
      }
    }
    $frontId = (int) get_option('page_on_front');
    if (!$frontId || get_option('show_on_front') !== 'page') {
      return;
    }
    $front = get_post($frontId);
    $filter = 'espaiinitialproductionfilter';
    if (!$front || $front->post_status !== 'publish' || $front->post_password !== ''
        || substr_count($front->post_content, '[' . $filter) !== 1
        || !preg_match('/' . get_shortcode_regex([$filter]) . '/', $front->post_content, $match)
        || $match[1] !== '' || $match[6] !== '') {
      return;
    }
    $attrs = shortcode_parse_atts($match[3]);
    $target = $attrs['resultpage'] ?? null;
    if ($target !== $path && $target !== rtrim($path, '/')) {
      return;
    }
    $page = get_page_by_path(trim($path, '/'), OBJECT, ['page']);
    $current = (is_ssl() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . $path;
    if (!$page || $page->post_parent || get_permalink($page) !== $current || home_url($path) !== $current) {
      return;
    }
    self::preparePage($page);
  }

  private static function preparePage($page) {
    if (!($page instanceof \WP_Post) || $page->post_status !== 'publish' || $page->post_password !== '') {
      return;
    }

    // Do not execute arbitrary shortcodes while looking up the search. Skip
    // escaped tags, multiple listings and stale Elementor text projections.
    $tag = 'espaiproductionsearch';
    $content = $page->post_content;
    if (substr_count($content, '[' . $tag) !== 1
        || !preg_match('/' . get_shortcode_regex([$tag]) . '/', $content, $match)
        || $match[1] !== '' || $match[6] !== '' || !empty($match[5])) {
      return;
    }
    if (get_post_meta($page->ID, '_elementor_edit_mode', true) === 'builder') {
      $data = get_post_meta($page->ID, '_elementor_data', true);
      if (!is_string($data) || substr_count($data, '[' . $tag) !== 1
          || !self::hasSearchWidget(json_decode($data, true), $match[0])) {
        return;
      }
    } elseif (trim($content) !== $match[0]) {
      return;
    }
    $args = shortcode_parse_atts($match[3]);
    if (!is_array($args)) {
      return;
    }
    [$query] = self::prepareSearch($args);
    $read = GroupedProductionResult::beginSearch($query);
    if ($read !== null) {
      add_action('wp_loaded', $read, 10, 0);
    }

    // Waiting for the optional reader and the synchronous fallback can both
    // delay the first byte. Without an early reader the shortcode itself waits.
    $pageId = (int) $page->ID;
    add_action('wp_head', static function () use ($read, $pageId) {
      self::sendSearchHead($pageId);
      if ($read !== null) {
        $read(true);
      }
    }, PHP_INT_MAX, 0);
  }

  /**
   * Send existing HTML only when PHP itself is holding the entire page.
   * Committing headers is irreversible. Leave plugin buffers, compression,
   * cookies, redirects and all other responses under their owner's control.
   */
  private static function sendSearchHead(int $pageId): void {
    if (PHP_SAPI !== 'fpm-fcgi' || !doing_action('wp_head') || headers_sent()
        || http_response_code() !== 200 || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
        || !is_main_query() || !is_page($pageId) || get_query_var('espai_page')
        || is_admin() || is_user_logged_in() || is_preview() || is_feed() || is_embed()
        || wp_doing_ajax() || wp_doing_cron() || wp_is_json_request()
        || (defined('REST_REQUEST') && REST_REQUEST)
        || (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE)
        || !function_exists('ob_flush') || !function_exists('flush')
        || ini_get('zlib.output_compression') || ob_get_level() !== 1) {
      return;
    }

    $buffer = ob_get_status();
    if (($buffer['name'] ?? '') !== 'default output handler'
        || $buffer['type'] !== 0 // PHP's internal output handler.
        || !($buffer['flags'] & PHP_OUTPUT_HANDLER_FLUSHABLE)
        || $buffer['chunk_size'] <= 0 || $buffer['chunk_size'] !== (int) ini_get('output_buffering')
        || !$buffer['buffer_used']) {
      return;
    }

    $html = $noStore = false;
    foreach (headers_list() as $header) {
      if (preg_match('/^(Location|Refresh|Set-Cookie|Content-Encoding|Content-Length|Content-Disposition|Transfer-Encoding):/i', $header)) {
        return;
      }
      if (stripos($header, 'Content-Type:') === 0) {
        $html = (bool) preg_match('~^Content-Type:\s*text/html(?:\s*;|$)~i', $header);
        if (!$html) {
          return;
        }
      }
      if (stripos($header, 'Cache-Control:') === 0) {
        $noStore = (bool) preg_match('/(?:^Cache-Control:|,)\s*no-store\s*(?:,|$)/i', $header);
        if (!$noStore) {
          return;
        }
      }
    }

    if ($html && $noStore && ob_flush()) {
      flush();
    }
  }

  private static function hasSearchWidget($nodes, $shortcode) {
    if (!is_array($nodes)) {
      return false;
    }
    foreach ($nodes as $node) {
      $settings = $node['settings'] ?? [];
      if (!empty($settings['_elementor_conditions']) || !empty($settings['__dynamic__']['shortcode'])) {
        continue;
      }
      if (($node['widgetType'] ?? '') === 'shortcode' && ($settings['shortcode'] ?? null) === $shortcode) {
        return true;
      }
      if (!empty($node['elements']) && self::hasSearchWidget($node['elements'], $shortcode)) {
        return true;
      }
    }
    return false;
  }

  private static function prepareSearch($args) {
    $espai = Espai::getInstance();
    $searchQuery = new EventSearchQuery();
    
    $args = (array) $args;
    if (isset($args['f_venuename_s'])) {
      $args['f_venueName_s'] = $args['f_venuename_s'];
      unset($args['f_venuename_s']);
    }
    $filter_params = wp_unslash($_GET);
    // Keep an editorially fixed shortcode restriction. Hide the public topic filter.
    unset($filter_params['f_topics_ss']);
    
    // shortcode args are lowercase, properties are camel case
    foreach ($args as $akey => $avalue) {
      foreach ($searchQuery as $qkey => $qvalue) {
        if (strcasecmp($qkey, $akey) == 0) {
          if (is_numeric($avalue)) {
            $searchQuery->$qkey = (int) $avalue;
          } else {
            $searchQuery->$qkey = $avalue;
          }
          
          break;
        }
      }
      
      if (str_starts_with($akey, "f_")) {
        $filter_params[$akey] = $avalue;
      }
    }
    
    $clauses = [];
    $fixedCity = isset($args['f_city_s']);
    $cities = ScreeningFilters::values($filter_params['f_city_s'] ?? []);
    $multipleCities = count($cities) > 1;
    if ($multipleCities) {
      // espai joins individual facet selections with AND.
      unset($filter_params['f_city_s']);
      $clauses[] = self::anyOf('city_s', $cities);
    } else {
      $filter_params['f_city_s'] = $cities;
    }

    if (isset($args['f_venueName_s'])) {
      // An editorial cinema restriction also takes precedence over a legacy URL slug.
      unset($filter_params['venue']);
    }
    $venueSelection = ScreeningFilters::venueSelection($filter_params);
    $venues = $venueSelection['f_venueName_s'] ?? [];
    unset($filter_params['f_venueName_s']);
    if (isset($venueSelection['venue'])) {
      $clauses[] = self::anyOf('venueSlug_s', [$venueSelection['venue']]);
    } elseif (count($venues) > 1) {
      $clauses[] = self::anyOf('venueName_s', $venues);
    } elseif ($venues) {
      $filter_params['f_venueName_s'] = $venues;
    }

    $schools = SchoolFilters::selection(ScreeningFilters::values($filter_params[SchoolFilters::PARAMETER] ?? []));
    $filter_params[SchoolFilters::PARAMETER] = $schools;
    if (count($schools) > 1) {
      unset($filter_params[SchoolFilters::PARAMETER]);
      $clauses[] = self::anyOf(SchoolFilters::FACET, $schools);
    }

    $subjects = ScreeningFilters::values($filter_params[SubjectFilters::PARAMETER] ?? []);
    $subjectGroups = SubjectFilters::selectedGroups($subjects);
    $filter_params[SubjectFilters::PARAMETER] = array_values(array_diff($subjects, array_keys($subjectGroups)));
    foreach ($subjectGroups as $originals) {
      $clauses[] = self::anyOf('subjects_ss', $originals);
    }

    $gradeAttribute = strtolower(GradeFilters::PARAMETER);
    $gradeInput = $args[$gradeAttribute] ?? $filter_params[GradeFilters::PARAMETER] ?? [];
    $grades = GradeFilters::selection(ScreeningFilters::values($gradeInput));
    unset($filter_params[GradeFilters::PARAMETER], $filter_params[$gradeAttribute]);
    $minimumGrades = GradeFilters::minimumValues($grades);
    if ($minimumGrades) {
      $clauses[] = self::anyOf('gradeLevel_s', $minimumGrades);
    }

    if ($clauses) {
      $existingQuery = trim((string) $searchQuery->query);
      if ($existingQuery !== '') {
        array_unshift($clauses, '(' . $existingQuery . ')');
      }
      $searchQuery->query = implode(' AND ', $clauses);
    }

    $searchQuery->season = $espai->seasonId;
    foreach ($filter_params as $name => $value) {
      if (str_starts_with($name, "f_")) {
        $values = ScreeningFilters::values($value);
        if ($values) {
          $facet = new SearchFacet();
          $facet->name = substr($name, 2);
          $facet->selected = $values;
          $searchQuery->facets[] = $facet;
        }
      } else if (str_starts_with($name, "s_") && is_array($value)) {
        $minimum = $value['selectedMin'] ?? null;
        $maximum = $value['selectedMax'] ?? null;
        if (is_numeric($minimum) || is_numeric($maximum)) {
          $stat = new SearchStat();
          $stat->name = substr($name, 2);
          $stat->selectedMin = is_numeric($minimum) ? intval($minimum) : null;
          $stat->selectedMax = is_numeric($maximum) ? intval($maximum) : null;
          $searchQuery->stats[] = $stat;
        }
        
      } else if ($name === "q_keyword" && is_string($value)) {
         $searchQuery->keyword = $value;
      }
    }

    return [$searchQuery, $cities, $fixedCity, $subjects, $grades, $schools, $venueSelection];
  }

  public static function do_shortcode($args) {
    if (is_admin()) {
      return;
    }
    [$searchQuery, $cities, $fixedCity, $subjects, $grades, $schools, $venueSelection] = self::prepareSearch($args);
    $groupedResult = GroupedProductionResult::search($searchQuery);
    if ($groupedResult === null) {
      EspaiPlugin::preventPageCache();
      return '<div class="espai-content espai-production-search"><span id="searchResult"></span>'
          . '<p role="status" class="espai-api-error">Die Filmsuche ist derzeit nicht verfügbar. '
          . 'Bitte lade die Seite in Kürze erneut.</p></div>';
    }
    if ($cities) {
      self::keepSelectedCities($groupedResult->searchQuery, $cities);
    }
    
    EspaiPlugin::enqueueSearchFeedback();
    ob_start();
    self::render($groupedResult, $fixedCity, $subjects, $grades, $schools, $venueSelection);
    return ob_get_clean();
  }

  private static function anyOf($field, $values) {
    $terms = array_map(
      static fn($value) => $field . ':"' . strtr($value, ['\\' => '\\\\', '"' => '\\"']) . '"',
      $values
    );
    return '(' . implode(' OR ', $terms) . ')';
  }

  private static function keepSelectedCities($searchQuery, $cities) {
    $facets = array_column($searchQuery->facets, null, 'name');
    $cityFacet = $facets['city_s'] ?? null;
    if ($cityFacet === null) {
      // espai can omit the city facet when no screenings match.
      $cityFacet = new SearchFacet();
      $cityFacet->name = 'city_s';
      $cityFacet->label = 'Ort';
      $cityFacet->fieldType = 'TEXT';
      $searchQuery->facets[] = $cityFacet;
    }
    $cityFacet->selected = $cities;
    $cityFacet->available = $cityFacet->available ?? [];
    foreach (array_diff($cities, array_column($cityFacet->available, 'name')) as $city) {
      $choice = new SearchFacetValue();
      $choice->name = $city;
      $choice->count = 0;
      $cityFacet->available[] = $choice;
    }
  }
  
  private static function cityNames($facets) {
    foreach ($facets as $facet) {
      if ($facet->name === 'city_s') {
        return array_column($facet->available ?? [], 'name');
      }
    }
    return [];
  }

  private static function renderCityMenu($groupedResult, $cities, $versions, $productionFilters, $venueSelection) {
    // The result facets can contain only the current town. Reuse the initial search list.
    $options = array_merge($cities, self::cityNames($groupedResult->searchQuery->facets));
    if (!$cities || !array_diff($options, $cities)) {
      $options = array_merge($options, self::cityNames(GroupedProductionResult::getPublicFacets() ?? []));
    }

    $venues = [];
    if ($venueSelection) {
      $venues = Venue::list(true) ?? array_merge(...array_column($groupedResult->items, 'venues'));
    }
    $params = $productionFilters + $venueSelection + self::filterParams();
    $params['f_city_s'] = $cities;
    $params['f_version_s'] = $versions;
    ScreeningFilters::cityMenu($options, $params, '#searchResult', $venues);
  }

  private static function filterParams() {
    $params = [];
    foreach ($_GET as $key => $value) {
      if (is_string($key) && !in_array($key, ['f_topics_ss', 'f_venueName_s'], true)
          && preg_match('/^(?:q_keyword|[fs]_[a-zA-Z0-9_]+)$/D', $key)) {
        $params[$key] = wp_unslash($value);
      }
    }
    return $params;
  }

  private static function renderChoices($facet, $label, $options, $selected) {
    if (!$options) {
      return;
    }
    ?>
    <fieldset class="espai-filter-facet">
      <legend><?= esc_html($label) ?></legend>
      <ul>
        <?php foreach (array_keys($options) as $index => $value) {
          $id = $facet . '_' . $index; ?>
          <li>
            <input type="checkbox" id="<?= esc_attr($id) ?>"
                   name="f_<?= esc_attr($facet) ?>[]" value="<?= esc_attr((string) $value) ?>"
                   <?= in_array((string) $value, $selected, true) ? 'checked' : '' ?> />
            <label for="<?= esc_attr($id) ?>"><?= esc_html($options[$value]) ?></label>
          </li>
        <?php } ?>
      </ul>
    </fieldset>
    <?php
  }

  public static function render($groupedResult, $fixedCity = false, $subjects = null, $grades = null, $schools = null, $venueSelection = null) {
    
    $espai = Espai::getInstance();

    $facets = $groupedResult->searchQuery->facets;
    $cities = ScreeningFilters::values(wp_unslash($_GET['f_city_s'] ?? []));
    $venueSelection ??= ScreeningFilters::venueSelection(wp_unslash($_GET));
    $versions = ScreeningFilters::values(wp_unslash($_GET['f_version_s'] ?? []));
    $subjects = $subjects ?? ScreeningFilters::values(wp_unslash($_GET[SubjectFilters::PARAMETER] ?? []));
    $grades = $grades ?? GradeFilters::selection(ScreeningFilters::values(wp_unslash($_GET[GradeFilters::PARAMETER] ?? [])));
    $schools = $schools ?? SchoolFilters::selection(ScreeningFilters::values(wp_unslash($_GET[SchoolFilters::PARAMETER] ?? [])));
    $productionFilters = [
        SubjectFilters::PARAMETER => $subjects,
        GradeFilters::PARAMETER => $grades,
        SchoolFilters::PARAMETER => $schools,
    ];
    $availableSchools = [];
    $availableSubjects = [];
    foreach ($facets as $facet) {
      if ($facet->name === 'city_s') {
        $cities = ScreeningFilters::values($facet->selected ?? []) ?: $cities;
      } elseif ($facet->name === 'version_s') {
        $versions = ScreeningFilters::values($facet->selected ?? []) ?: $versions;
      } elseif ($facet->name === 'subjects_ss') {
        $availableSubjects = array_column($facet->available ?? [], 'name');
      } elseif ($facet->name === SchoolFilters::FACET) {
        $availableSchools = array_column($facet->available ?? [], 'name');
      }
    }
    $schoolOptions = SchoolFilters::options($availableSchools, $schools);
    $subjectOptions = SubjectFilters::availableOptions($availableSubjects, $subjects);
    $legacySubjects = SubjectFilters::legacyValues($subjects);

    $selectedFilters = ['recommendedAge_i', 'gretastarks_b', 'seats_available_Sitzplatz_i',
        'city_s', 'version_s', 'seats_available_Rollstuhlplatz_i'];
    $filterId = wp_unique_id('espai-production-search-filters-');
    $keyword = wp_unslash($_GET['q_keyword'] ?? '');
    ?>

<div class="espai-content espai-production-search">
  <a id="searchResult"></a>
  <div class="grid">
    <div class="col-12 md:col-4 lg:col-3">
      <div class="text-right">
        <button type="button" class="espai-production-filter-button"
                aria-controls="<?= esc_attr($filterId) ?>" aria-expanded="false">filtern</button>
      </div>
      
      <form id="<?= esc_attr($filterId) ?>" method="GET" action="#searchResult" class="espai-production-search-filters">
        <?php if (isset($venueSelection['venue'])) { ?>
          <input type="hidden" name="venue" value="<?= esc_attr($venueSelection['venue']) ?>" />
        <?php } ?>
        <?php foreach ($venueSelection['f_venueName_s'] ?? [] as $venueName) { ?>
          <input type="hidden" name="f_venueName_s[]" value="<?= esc_attr($venueName) ?>" />
        <?php } ?>
        <div class="text-right">
          <button type="button" class="espai-production-filter-button">schließen</button>
        </div>
        
        <div class="field">
          <label for="keyword">Suchwort</label>
          <input type="text" id="keyword" name="q_keyword" value="<?= is_string($keyword) ? esc_attr($keyword) : '' ?>" />
        </div>

        <?php foreach ($groupedResult->searchQuery->stats as $stat) { ?>
          <?php if (in_array($stat->name, $selectedFilters)) { ?>
            <fieldset class="espai-filter-stat">
              <legend><?= esc_html($stat->label) ?></legend>
              <input type="number" 
                     name="s_<?= $stat->name ?>[selectedMin]"
                     value="<?= esc_attr($stat->selectedMin ?? '') ?>"
                     min="0"
                     max="<?= esc_attr($stat->max ?? '') ?>"
                     placeholder="0" />
              -
              <input type="number" 
                     name="s_<?= $stat->name ?>[selectedMax]"
                     value="<?= esc_attr($stat->selectedMax ?? '') ?>"
                     min="0"
                     max="<?= esc_attr($stat->max ?? '') ?>"
                     placeholder="<?= esc_attr($stat->max ?? '') ?>" />
            </fieldset>
          <?php } ?>
        <?php } ?>

        <?php foreach ($groupedResult->searchQuery->facets as $facet) { ?>
          <?php if (in_array($facet->name, $selectedFilters)) { ?>
            <?php if ($facet->fieldType === 'BOOLEAN') { ?>
              <div class="espai-filter-facet mb-4">
                <ul>              
                  <li>
                    <input type="checkbox"
                           id="<?= $facet->name ?>"
                           name="f_<?= $facet->name ?>[]"
                           value="true"
                           <?= in_array('true', $facet->selected, true) ? 'checked' : '' ?> />
                    <label for="<?= $facet->name ?>"><?= esc_html($facet->label ?? $facet->name) ?></label>
                  </li>
                </ul>
              </div>
            <?php } else {
              $names = ScreeningFilters::values(array_column($facet->available, 'name'));
              if ($facet->name === 'version_s') {
                $names = array_values(array_unique(array_merge($names, $versions)));
                $options = array_combine($names, array_map([ProductionVersion::class, 'label'], $names));
                $selected = $versions;
              } else {
                $options = array_combine($names, $names);
                $selected = $facet->selected;
              }
              self::renderChoices($facet->name, $facet->label ?? $facet->name, $options, $selected);
            } ?>
          <?php } ?>
        <?php } ?>

        <?php self::renderChoices(SchoolFilters::FACET, 'Schulform', $schoolOptions, $schools); ?>

        <fieldset class="espai-filter-facet">
          <legend>Klassenstufe</legend>
          <p>Die Auswahl umfasst auch Filme mit niedrigerer Mindestklasse.</p>
          <ul>
            <?php foreach (GradeFilters::options() as $key => $label) {
              $grade = (string) $key;
              ?>
              <li>
                <input type="checkbox" id="gradeLevel_s_<?= esc_attr($grade) ?>"
                       name="<?= GradeFilters::PARAMETER ?>[]" value="<?= esc_attr($grade) ?>"
                       <?= in_array($grade, $grades, true) ? 'checked' : '' ?> />
                <label for="gradeLevel_s_<?= esc_attr($grade) ?>"><?= esc_html($label) ?></label>
              </li>
            <?php } ?>
          </ul>
        </fieldset>

        <?php if ($subjectOptions || $legacySubjects) { ?>
          <fieldset class="espai-filter-facet">
            <legend>Fächer</legend>
            <?php if ($subjectOptions) { ?>
              <ul>
                <?php foreach (array_keys($subjectOptions) as $index => $key) { ?>
                  <li>
                    <input type="checkbox" id="subjects_ss_<?= $index ?>"
                           name="<?= SubjectFilters::PARAMETER ?>[]" value="<?= esc_attr($key) ?>"
                           <?= in_array($key, $subjects, true) ? 'checked' : '' ?> />
                    <label for="subjects_ss_<?= $index ?>"><?= esc_html($subjectOptions[$key]) ?></label>
                  </li>
                <?php } ?>
              </ul>
            <?php } ?>
            <?php if ($legacySubjects) {
              $clearParams = $productionFilters + $venueSelection + self::filterParams();
              $clearParams[SubjectFilters::PARAMETER] = array_values(array_diff($subjects, $legacySubjects));
              ?>
              <?php foreach ($legacySubjects as $raw) { ?>
                <input type="hidden" name="<?= SubjectFilters::PARAMETER ?>[]" value="<?= esc_attr($raw) ?>" />
              <?php } ?>
              <p>Bisherige Fächerfilter <?= esc_html(implode(' · ', $legacySubjects)) ?></p>
              <p><a href="<?= esc_url(ScreeningFilters::url('', $clearParams, '#searchResult')) ?>">Bisherige Fächerfilter entfernen</a></p>
            <?php } ?>
          </fieldset>
        <?php } ?>

        <button type="submit">filtern</button>
        <span class="espai-search-status" role="status" aria-atomic="true"></span>
      </form>
    </div>
    <div class="col-12 md:col-8 lg:col-9">
      <?php if (($cities || $venueSelection) && !$fixedCity) { ?>
        <?php if ($cities) { ?>
          <p><strong><?= esc_html(implode(' · ', $cities)) ?></strong></p>
        <?php } ?>
        <?php self::renderCityMenu($groupedResult, $cities, $versions, $productionFilters, $venueSelection); ?>
      <?php } ?>
      <?php if (empty($groupedResult->items)) { ?>
        <p class="empty">Keine Veranstaltungen gefunden.</p>
      <?php } else { ?>
        <?php foreach ($groupedResult->items as $g) { ?>
          <?php
            $film = trailingslashit(get_home_url()) . 'filme/' . EspaiPlugin::slugify($g->production->title) . '-' . $g->production->id;
            $params = ['f_version_s' => $versions] + $productionFilters;
            $filmUrl = ScreeningFilters::url($film, $params + ['f_city_s' => $cities] + $venueSelection);
          ?>
          <div class="espai-production-search-result">
            <div class="grid">
              <div class="col-3 md:col-2">
                <a href="<?= esc_url($filmUrl) ?>">
                  <img src="<?= trailingslashit($espai->baseUrl) . 'webservice/attachments/first/fit/production/' . $g->production->id . '/poster/480/640' ?>"
                       alt="Poster <?= esc_attr($g->production->title) ?>" />
                </a>
              </div>
              <div class="col-9 md:col-10">
                <h2>
                  <a href="<?= esc_url($filmUrl) ?>">
                    <?= esc_html($g->production->title) ?>
                  </a>
                </h2>

                <p><?= esc_html(self::get_short_description($g->production)) ?></p>

                <div>
                  <strong>läuft hier:</strong>
                  <?php if ($cities) { ?>
                    <?php foreach ($g->venues as $venue) { ?>
                      <a href="<?= esc_url(ScreeningFilters::url($film, $params + ['venue' => $venue->slug])) ?>"
                         class="espai-production-city">
                        <?= esc_html($venue->name) ?>
                      </a>
                    <?php } ?>
                  <?php } else { ?>
                    <?php foreach ($g->cities as $city) { ?>
                      <a href="<?= esc_url(ScreeningFilters::url($film, $params + ['city' => $city] + $venueSelection)) ?>"
                         class="espai-production-city">
                        <?= esc_html($city) ?>
                      </a>
                    <?php } ?>
                  <?php } ?>
                </div> 
              </div>
            </div>
          </div>
        <?php } ?>
      <?php } ?>
    </div>
  </div>
</div>
<script type="text/javascript">
  (() => {
    const search = document.currentScript.previousElementSibling;
    const form = search.querySelector('.espai-production-search-filters');
    const open = search.querySelector('button[aria-controls]');
    const close = form.querySelector('.espai-production-filter-button');
    search.classList.add('espai-production-search-interactive');
    const toggle = (show) => {
      form.classList.toggle('espai-production-search-filters-open', show);
      open.setAttribute('aria-expanded', String(show));
      (show ? close : open).focus();
    };
    open.addEventListener('click', () => toggle(true));
    close.addEventListener('click', () => toggle(false));
    form.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && open.getAttribute('aria-expanded') === 'true') {
        event.preventDefault();
        toggle(false);
      }
    });
  })();
</script>
    
  <?php }
  
  static function get_short_description($production) {
    
    $templates = [
        1 => "{productionCountry}, {productionYear}, Altersempfehlung: {recommendedAge} Jahre",
        2 => "{subtitle}"
    ];
    
    $result = $templates[$production->productionType->id ?? 0] ?? (string) ($production->subtitle ?? '');
    
    foreach ($production->metadata as $key => $value) {
      
      $metaValue = $value['value'];
      if (is_array($metaValue)) {
        $metaValue = implode(', ', array_filter($metaValue, 'is_scalar'));
      }
      $replacement = is_scalar($metaValue) ? (string) $metaValue : '';
      
      $result = str_replace('{' . $key . '}', $replacement, $result);
    }
    
    foreach ($production as $key => $value) {
      if (is_string($value) || is_numeric($value)) {
        $result = str_replace('{' . $key . '}', $value, $result);
      } 
    }
    
    return $result;
  }

}
