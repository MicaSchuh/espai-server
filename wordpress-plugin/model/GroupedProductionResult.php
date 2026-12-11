<?php

namespace app\espai\wordpress;

class GroupedProductionResult {
  
  public $production;
  public $venues;
  public $cities;
  
  public static function search($searchQuery) {
    $espai = Espai::getInstance();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $queryArray = array_filter((array) $searchQuery, fn($value) => $value !== null);
       
    $searchResult = $httpClient->POST('/webservice/season/' . $espai->seasonId . '/productions/search', $queryArray);
    
    $result = new SearchResult();
    $result->searchQuery = EventSearchQuery::of($searchResult->searchQuery);
    $result->items = self::convertList($searchResult->items);
    $result->total = $searchResult->total;
    
    return $result;
  }
  
  public static function getFacets() {
    $espai = Espai::getInstance();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
       
    $result = $httpClient->GET('/webservice/season/' . $espai->seasonId . '/productions/search/facets');
    
    return array_map(fn($f) => SearchFacet::of($f), $result);
  }
  
  public static function convertList($list) {
    $result = [];
    foreach ($list as $e) {
      $result[] = self::of($e);
    }

    return $result;
  }
  
  public static function of($searchResult) {
    $result = new GroupedProductionResult();
    
    foreach ($searchResult as $key => $value) {
      if (property_exists($result, $key)) {
        switch ($key) {
          case "production":
            $result->production = Production::of($value);
            break;
          case "venues":
            $result->venues = Venue::convertList($value);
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