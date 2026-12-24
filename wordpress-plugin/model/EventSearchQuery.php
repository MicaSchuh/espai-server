<?php

namespace app\espai\wordpress;

class EventSearchQuery extends SearchQuery {
  
  public $season;
  public $minDateTime;
  public $maxDateTime;
  public $serial;
  public $productionType;
  public $hidden = false;
  public $reservable;
  public $status;
  public $childEvents;
}
