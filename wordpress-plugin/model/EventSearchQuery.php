<?php

namespace app\espai\wordpress;

class EventSearchQuery extends SearchQuery {
  
  public $season;
  public $minDateTime;
  public $maxDateTime;
  public $serial;
  public $productionType;
  public $status;
  
  public static function of($query) {
    $result = new EventSearchQuery();

    foreach ($query as $key => $value) {
      $result->$key = $value;
    }

    return $result;
  }
}