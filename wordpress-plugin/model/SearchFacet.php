<?php

namespace app\espai\wordpress;

class SearchFacet {
  
  public $name;
  public $label;
  public $fieldType;
  public $available;
  public $selected;
  
  public static function convertList($list) {
    $result = [];
    foreach ($list as $e) {
      $result[] = self::of($e);
    }

    return $result;
  }
  
  public static function of($facet) {
    $result = new SearchFacet();

    foreach ($facet as $key => $value) {
      if (property_exists($result, $key)) {
        switch ($key) {
          case "available":
            $result->available = SearchFacetValue::convertList($value);
            break;
          default:
            $result->$key = $value;
            break;
        }
      }
    }

    return $result;
  }
  
}

