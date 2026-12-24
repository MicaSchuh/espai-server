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
    foreach (is_array($list) ? $list : [] as $e) {
      if (is_string($e->name ?? null)) {
        $result[] = self::of($e);
      }
    }

    return $result;
  }
  
  public static function of($facet) {
    $result = new SearchFacet();
    $result->available = [];
    $result->selected = [];

    foreach ($facet as $key => $value) {
      if (property_exists($result, $key)) {
        switch ($key) {
          case "available":
            $result->available = SearchFacetValue::convertList($value);
            break;
          case "selected":
            $result->selected = is_array($value) ? array_values(array_filter($value, 'is_string')) : [];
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

