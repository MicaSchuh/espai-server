<?php

namespace app\espai\wordpress;

class SearchStat {
  
  public $name;
  public $label;
  public $min;
  public $max;
  public $selectedMin;
  public $selectedMax;
  
  public static function convertList($list) {
    $result = [];
    foreach ($list as $e) {
      $result[] = self::of($e);
    }

    return $result;
  }
  
  public static function of($stat) {
    $stat = new SearchStat();

    foreach ($stat as $key => $value) {
      if (property_exists($result, $key)) {
        $result->$key = $value;
      }
    }

    return $result;
  }
  
}