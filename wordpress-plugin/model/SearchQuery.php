<?php

namespace app\espai\wordpress;

class SearchQuery {
  
  public $keyword = "";
  public $query;
  public $facets = [];
  public $stats = [];
  public $offset = 0;
  public $limit = 100;
  
  public static function of($query) {
    $result = new SearchQuery();

    foreach ($query as $key => $value) {
      if (property_exists($result, $key)) {
        switch ($key) {
          case "facets":
            $result->facets = SearchFacet::convertList($value);
            break;
          case "stats":
            $result->stats = SearchStat::convertList($value);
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
