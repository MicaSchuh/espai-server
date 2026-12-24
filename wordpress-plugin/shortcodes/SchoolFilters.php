<?php

namespace app\espai\wordpress;

final class SchoolFilters {

  public const FACET = 'schooltype_ss';
  public const PARAMETER = 'f_schooltype_ss';

  private const VALUES = ['Grundschule', 'Oberschule', 'Gymnasium', 'Berufsschule'];

  public static function selection($values) {
    return array_values(array_intersect($values, self::VALUES));
  }

  public static function options($available, $selected = []) {
    $values = array_intersect(self::VALUES, array_merge($available, $selected));
    return array_combine($values, $values);
  }
}
