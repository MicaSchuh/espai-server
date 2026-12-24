<?php

namespace app\espai\wordpress;

class GroupedProductionResult {

  // Leave time for WordPress to render the error message when the search stalls.
  private const SEARCH_TIMEOUT_SECONDS = 5;
  
  public $production;
  public $venues = [];
  public $cities = [];
  
  // Per PHP request only. Match all actual search parameters, including
  // shortcode restrictions and the season, before reusing a result.
  private static $prepared;

  private static function payload($query) {
    return array_filter((array) $query, fn($value) => $value !== null);
  }

  private static function searchUrl($espai) {
    return '/webservice/season/' . $espai->seasonId . '/productions/search';
  }

  private static function searchKey($espai, $payload) {
    return serialize([$espai->baseUrl, self::searchUrl($espai), $payload]);
  }

  public static function beginSearch($query) {
    if (self::$prepared !== null) {
      return null;
    }
    $espai = Espai::getInstance();
    $payload = self::payload($query);
    $client = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $read = $client->beginSearchPost(self::searchUrl($espai), $payload, self::SEARCH_TIMEOUT_SECONDS);
    if ($read !== null) {
      self::$prepared = ['key' => self::searchKey($espai, $payload), 'read' => $read];
    }
    return $read;
  }

  public static function search($searchQuery) {
    $payload = self::payload($searchQuery);
    $espai = Espai::getInstance();
    if (self::$prepared !== null && self::$prepared['key'] === self::searchKey($espai, $payload)) {
      $searchResult = (self::$prepared['read'])(true);
    } else {
      $client = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
      $searchResult = $client->postJson(self::searchUrl($espai), $payload, self::SEARCH_TIMEOUT_SECONDS);
    }

    if (!is_object($searchResult->searchQuery ?? null) || !is_array($searchResult->items ?? null)
        || !is_int($searchResult->total ?? null) || $searchResult->total < 0) {
      return null;
    }
    foreach ($searchResult->items as $item) {
      if (!is_numeric($item->production->id ?? null) || !is_string($item->production->title ?? null)) {
        return null;
      }
    }

    $result = new SearchResult();
    $result->searchQuery = EventSearchQuery::of($searchResult->searchQuery);
    $result->items = self::convertList($searchResult->items);
    $result->total = $searchResult->total;
    
    return $result;
  }
  
  public static function getFacets() {
    $espai = Espai::getInstance();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    
    $result = $httpClient->getJson('/webservice/season/' . $espai->seasonId . '/productions/search/facets');
    return is_array($result) ? SearchFacet::convertList($result) : null;
  }

  public static function getPublicFacets() {
    $query = new EventSearchQuery();
    $query->season = Espai::getInstance()->seasonId;
    $query->limit = 1;
    return self::search($query)?->searchQuery->facets;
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
            $result->venues = Venue::convertList(is_array($value) ? $value : []);
            break;
          case "cities":
            $result->cities = is_array($value) ? array_filter($value, 'is_string') : [];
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
