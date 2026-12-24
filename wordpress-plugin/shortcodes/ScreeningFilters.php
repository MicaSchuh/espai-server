<?php

namespace app\espai\wordpress;

require_once __DIR__ . '/SubjectFilters.php';
require_once __DIR__ . '/GradeFilters.php';
require_once __DIR__ . '/SchoolFilters.php';

/** Only location and version describe individual screenings in the film search. */
final class ScreeningFilters {

  public static function values($input) {
    $values = [];
    foreach ((array) $input as $value) {
      if (is_string($value) && trim($value) !== '') {
        $values[] = trim($value);
      }
    }
    return array_values(array_unique($values));
  }

  public static function url($path, $params, $anchor = '') {
    $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    // A bare fragment would retain the old query when clearing the last filter.
    return $path . ($query !== '' || $path === '' ? '?' . $query : '') . $anchor;
  }

  public static function venueSelection($params) {
    $slug = $params['venue'] ?? null;
    if (is_string($slug) && trim($slug) !== '') {
      return ['venue' => trim($slug)];
    }
    $names = self::values($params['f_venueName_s'] ?? []);
    return $names ? ['f_venueName_s' => $names] : [];
  }

  private static function venuesByCity($selection, $currentCities, $venues) {
    if (!$selection) {
      return [];
    }

    $bySlug = isset($selection['venue']);
    $values = $bySlug ? [$selection['venue']] : $selection['f_venueName_s'];
    $citiesByValue = [];
    foreach ($venues as $venue) {
      $value = $bySlug ? ($venue->slug ?? null) : ($venue->name ?? null);
      $city = $venue->city ?? null;
      if (in_array($value, $values, true) && is_string($city) && trim($city) !== '') {
        $citiesByValue[$value][] = trim($city);
      }
    }

    $byCity = [];
    foreach ($values as $value) {
      $cities = self::values($citiesByValue[$value] ?? []);
      // When a name is shared, the current city selection identifies the venues.
      if (!$bySlug && count($cities) > 1 && $currentCities) {
        $cities = array_intersect($cities, $currentCities);
      }
      foreach ($cities as $city) {
        if ($bySlug) {
          $byCity[$city]['venue'] = $value;
        } else {
          $byCity[$city]['f_venueName_s'][] = $value;
        }
      }
    }
    return $byCity;
  }

  public static function cityMenu($cities, $params, $anchor, $venues) {
    $currentCities = self::values($params['city'] ?? $params['f_city_s'] ?? []);
    $venuesByCity = self::venuesByCity(self::venueSelection($params), $currentCities, $venues);
    unset($params['city'], $params['venue'], $params['f_city_s'], $params['f_venueName_s']);
    $cities = self::values($cities);
    natcasesort($cities);
    ?>
    <details class="espai-city-switch">
      <summary>Ort wechseln</summary>
      <p>
        <a href="<?= esc_url(self::url('', $params, $anchor)) ?>">Alle Orte</a>
        <?php foreach ($cities as $city) {
          $target = $params + ['f_city_s' => [$city]] + ($venuesByCity[$city] ?? []);
          ?>
          · <a href="<?= esc_url(self::url('', $target, $anchor)) ?>"><?= esc_html($city) ?></a>
        <?php } ?>
      </p>
    </details>
    <?php
  }

  /** Filter before grouping by date, including the zero-match case. */
  public static function forFilm($events) {
    if (!isset($_GET['city']) && !isset($_GET['venue']) && !isset($_GET['f_city_s'])
        && !isset($_GET['f_venueName_s']) && !isset($_GET['f_version_s'])) {
      return $events;
    }
    $cities = self::values(wp_unslash($_GET['city'] ?? $_GET['f_city_s'] ?? []));
    $venueSelection = self::venueSelection(wp_unslash($_GET));
    $venues = $venueSelection['f_venueName_s'] ?? [];
    $versions = self::values(wp_unslash($_GET['f_version_s'] ?? []));
    $venue = $venueSelection['venue'] ?? '';
    if (!$cities && !$venues && !$versions && $venue === '') {
      return $events;
    }

    $visible = [];
    $allCities = [];
    $unknown = 0;
    $venueName = $venue;
    foreach ($events as $event) {
      $city = trim((string) ($event->venue->city ?? ''));
      $allCities[] = $city;
      if ($venue !== '' && $venue !== ($event->venue->slug ?? '')) {
        continue;
      }
      if ($venue !== '') {
        $venueName = $event->venue->name ?? $venue;
      } elseif ($venues && !in_array($event->venue->name ?? '', $venues, true)) {
        continue;
      }
      if ($cities && !in_array($city, $cities, true)) {
        continue;
      }
      $versionValue = ProductionVersion::filterValue(ProductionVersion::forEvent($event));
      if ($versions && !in_array($versionValue, $versions, true)) {
        if ($versionValue === '') {
          ++$unknown;
        }
        continue;
      }
      $visible[] = $event;
    }

    $productionFilters = [
      SubjectFilters::PARAMETER => self::values(wp_unslash($_GET[SubjectFilters::PARAMETER] ?? [])),
      GradeFilters::PARAMETER => GradeFilters::selection(self::values(wp_unslash($_GET[GradeFilters::PARAMETER] ?? []))),
      SchoolFilters::PARAMETER => SchoolFilters::selection(self::values(wp_unslash($_GET[SchoolFilters::PARAMETER] ?? []))),
    ];
    $place = ['f_city_s' => $cities] + $venueSelection + $productionFilters;
    $labels = $cities;
    if ($venueName !== '') {
      $labels[] = $venueName;
    } elseif ($venues) {
      $labels = array_merge($labels, $venues);
    }
    foreach ($versions as $name) {
      $labels[] = ProductionVersion::label($name);
    }
    ?>
    <div class="espai-screening-filters">
      <p><strong><?= esc_html(implode(' · ', $labels)) ?></strong></p>
      <?php self::cityMenu($allCities, ['f_version_s' => $versions] + $place, '#espai-termine', array_column($events, 'venue')); ?>
      <?php if ($versions) { ?>
        <?php if ($unknown) { ?>
          <p><?= $unknown === 1 ? 'Ein Termin ohne Fassungsangabe ist ausgeblendet.' : $unknown . ' Termine ohne Fassungsangabe sind ausgeblendet.' ?></p>
        <?php } ?>
        <p><a href="<?= esc_url(self::url('', $place, '#espai-termine')) ?>">Alle Fassungen anzeigen</a></p>
      <?php } ?>
    </div>
    <?php
    return $visible;
  }
}
