<?php

namespace app\espai\wordpress;

final class GradeFilters {

  const PARAMETER = 'f_gradeLevel_s';

  private const MINIMUM_PREFIX = 'ab ';

  private const OPTIONS = [
    'Vorschule' => 'Vorschule',
    1 => '1. Klasse',
    2 => '2. Klasse',
    3 => '3. Klasse',
    4 => '4. Klasse',
    5 => '5. Klasse',
    6 => '6. Klasse',
    7 => '7. Klasse',
    8 => '8. Klasse',
    9 => '9. Klasse',
    10 => '10. Klasse',
    11 => '11. Klasse',
    12 => '12. Klasse',
  ];

  public static function options() {
    return self::OPTIONS;
  }

  public static function selection($values) {
    $keysByLabel = array_flip(self::OPTIONS);
    foreach (self::OPTIONS as $key => $label) {
      $keysByLabel[self::MINIMUM_PREFIX . $label] = $key;
    }

    $selected = [];
    foreach ($values as $value) {
      $key = $keysByLabel[$value] ?? $value;
      if (isset(self::OPTIONS[$key])) {
        $selected[] = (string) $key;
      }
    }
    return array_values(array_unique($selected));
  }

  public static function minimumValues($selected) {
    if (!$selected) {
      return [];
    }
    // The highest selected class covers the union of the selected classes.
    $highest = 0;
    foreach ($selected as $grade) {
      $highest = max($highest, $grade === 'Vorschule' ? 0 : (int) $grade);
    }
    $minimums = ['Vorschule', self::MINIMUM_PREFIX . 'Vorschule'];
    for ($grade = 1; $grade <= $highest; ++$grade) {
      $minimums[] = self::OPTIONS[$grade];
      // Older records can use the grade number in place of its label.
      $minimums[] = (string) $grade;
      $minimums[] = self::MINIMUM_PREFIX . self::OPTIONS[$grade];
    }
    return $minimums;
  }
}
