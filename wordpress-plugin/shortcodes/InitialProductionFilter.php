<?php

namespace app\espai\wordpress;

require_once __DIR__ . '/GradeFilters.php';
require_once __DIR__ . '/SchoolFilters.php';
require_once __DIR__ . '/ScreeningFilters.php';
require_once __DIR__ . '/SubjectFilters.php';

class InitialProductionFilter {
  
  public static function init() {
    add_shortcode('espaiinitialproductionfilter', array(get_called_class(), 'do_shortcode'));
  }
  
  public static function do_shortcode($args) {

    if (is_admin() || !is_string($args['facets'] ?? null) || !is_string($args['resultpage'] ?? null)) {
      return;
    }

    $selectedFacets = array_diff(array_map('trim', explode(',', $args['facets'])), ['topics_ss']);
    $needsPublicLocations = array_intersect(['city_s', 'venueName_s'], $selectedFacets);
    $facets = $needsPublicLocations ? GroupedProductionResult::getPublicFacets() : GroupedProductionResult::getFacets();
    if ($facets === null) {
      EspaiPlugin::preventPageCache();
      return '<p role="status" class="espai-api-error">Die Filter können derzeit nicht geladen werden. '
          . '<a href="' . esc_url($args['resultpage']) . '">Zur Filmsuche</a></p>';
    }
    $facetsToRender = [];
    foreach ($facets as $f) {
      if (in_array($f->name, $selectedFacets, true)) {
        $facetsToRender[] = $f;
      }
    }
    EspaiPlugin::enqueueSearchFeedback();
    ob_start();
    self::render($args['resultpage'], $facetsToRender);
    return ob_get_clean();
  }
   
  public static function render($resultPage, $facets) {
    ?>
      <form action="<?= esc_url($resultPage) ?>" method="GET" class="espai-initial-production-filter">
        <?php foreach ($facets as $f) { ?>
          <?php
            $parameter = 'f_' . $f->name;
            $label = $f->label ?? $f->name;
            $available = ScreeningFilters::values(array_column($f->available, 'name'));
            [$options, $all] = match ($parameter) {
              GradeFilters::PARAMETER => [GradeFilters::options(), 'Alle Klassenstufen'],
              SchoolFilters::PARAMETER => [SchoolFilters::options($available), 'Alle Schulformen'],
              SubjectFilters::PARAMETER => [SubjectFilters::availableOptions($available, []), 'Alle Fächer'],
              'f_city_s' => [array_combine($available, $available), 'Alle Orte'],
              'f_venueName_s' => [array_combine($available, $available), 'Alle Kinos'],
              'f_version_s' => [array_map([ProductionVersion::class, 'label'], array_combine($available, $available)), 'Alle Fassungen'],
              default => [array_combine($available, $available), ''],
            };
            if (!$options) {
              continue;
            }
            if ($parameter === SchoolFilters::PARAMETER) {
              $label = 'Schulform';
            }
          ?>
          <label for="<?= esc_attr($f->name) ?>"><?= esc_html($label) ?></label>
          <select id="<?= esc_attr($f->name) ?>" name="<?= esc_attr($parameter) ?>[]">
            <?php if ($all !== '') { ?>
              <option value=""><?= esc_html($all) ?></option>
            <?php } ?>
            <?php foreach ($options as $value => $optionLabel) { ?>
              <option value="<?= esc_attr((string) $value) ?>"><?= esc_html($optionLabel) ?></option>
            <?php } ?>
          </select>
        <?php } ?>
        <div class="mt-5">
          <button type="submit">Passende Filme anzeigen</button>
          <span class="espai-search-status" role="status" aria-atomic="true"></span>
        </div>
      </form>
    <?php
  }
}

