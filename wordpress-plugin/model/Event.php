<?php

namespace app\espai\wordpress;

class Event {

  public $id;
  public $date;
  public $time;
  public $title;
  public $production;
  public $version;
  public $venue;
  public $hall;
  public $availableTickets;
  public $ticketLimit;
  public $mandatory;
  public $reservable;
  public $status;
  public $eventSerial;
  public $attachments;
  public $childEvents;
  public $prices;

  public static function get($eventId) {
    $espai = Espai::getInstance();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $event = $httpClient->GET(
            '/webservice/season/' . $espai->seasonId . '/events/' . $eventId);

    return Event::of($event);
  }

  public static function create($event) {
    $espai = Espai::getInstance();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $eventResponse = $httpClient->POST(
            '/webservice/season/' . $espai->seasonId . '/events/',
            $event);

    return Event::of($eventResponse);
  }

  public static function list() {
    $espai = Espai::getInstance();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $events = $httpClient->GET(
            '/webservice/season/' . $espai->seasonId . '/events');

    return self::convertList($events);
  }

  public static function listFiltered($filter) {
    $espai = Espai::getInstance();
    
    var_dump($filter);
    die();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $events = $httpClient->GET(
            '/webservice/season/' . $filter['seasonId'] . '/events',
            $filter);

    return self::convertList($events);
  }

  public static function listForEventSerial($serialId) {
    $espai = Espai::getInstance();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $events = $httpClient->GET(
            '/webservice/season/' . $espai->seasonId . '/events',
            ['eventSerialId' => $serialId]);

    return self::convertList($events);
  }

  public static function listForProduction($productionId) {
    $espai = Espai::getInstance();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $events = $httpClient->GET(
            '/webservice/season/' . $espai->seasonId . '/events',
            ['productionId' => $productionId]);

    return self::convertList($events);
  }

  public static function listForVenue($venueId) {
    $espai = Espai::getInstance();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $events = $httpClient->GET(
            '/webservice/season/' . $espai->seasonId . '/events',
            ['venueId' => $venueId]);

    return self::convertList($events);
  }

  public static function listForDate($date) {
    $espai = Espai::getInstance();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $events = $httpClient->GET(
            '/webservice/season/' . $espai->seasonId . '/events',
            ['date' => $date]);

    return self::convertList($events);
  }

  public static function convertList($eventList) {
    $result = [];
    foreach ($eventList as $e) {
      $result[] = self::of($e);
    }

    return $result;
  }

  public static function of($event) {
    $result = new Event();

    foreach ($event as $key => $value) {
      if (property_exists($result, $key)) {
        switch ($key) {
          case "production":
            $result->$key = Production::of($value);
            break;
          case "version":
            $result->$key = ProductionVersion::of($value);
            break;
          case "venue":
            $result->$key = Venue::of($value);
            break;
          case "hall":
            $result->$key = Hall::of($value);
            break;
          case "eventSerial":
            $result->$key = EventSerial::of($value);
            break;
          case "childEvents":
            $result->$key = [];
            foreach ($value as $child) {
              $result->$key[] = Event::of($child);
            }
            break;
          case "prices":
            $result->$key = [];
            foreach ($value as $price) {
              $result->$key[] = EventTicketPrice::of($price);
            }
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
