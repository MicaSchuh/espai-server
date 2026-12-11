<?php

namespace app\espai\wordpress;

class SearchFacetValue {
  
  public $name;
  public $count;
  
  public static function convertList($list) {
    $result = [];
    foreach ($list as $e) {
      $result[] = self::of($e);
    }

    return $result;
  }
  
  public static function of($facetValue) {
    $result = new SearchFacetValue();

    foreach ($facetValue as $key => $value) {
      if (property_exists($result, $key)) {
        $result->$key = $value;
      }
    }

    return $result;
  }
  
}
