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
    $event = $httpClient->getJson(
            '/webservice/season/' . $espai->seasonId . '/events/' . $eventId);

    if (!is_numeric($event->id ?? null) || (int) $event->id !== (int) $eventId
        || !is_numeric($event->production->id ?? null) || !is_string($event->title ?? null)
        || !is_string($event->date ?? null) || !is_string($event->time ?? null)
        || !is_object($event->venue ?? null)) {
      return null;
    }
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
    
    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $events = $httpClient->getJson(
            '/webservice/season/' . $filter['seasonId'] . '/events',
            $filter);

    return self::checkedList($events);
  }

  private static function objectList($items) {
    if (!is_array($items)) {
      return false;
    }
    foreach ($items as $item) {
      if (!is_object($item)) {
        return false;
      }
    }
    return true;
  }

  // Check the whole response before converting or rendering any row. Nested
  // offers can be abbreviated, so only check fields used by the list there.
  private static function validRelations($row) {
    foreach (['hall', 'eventSerial', 'venue', 'production'] as $name) {
      if (isset($row->$name) && !is_object($row->$name)) {
        return false;
      }
    }
    if (!self::objectList($row->childEvents ?? []) || !self::objectList($row->prices ?? [])
        || !self::objectList($row->hall->hallCapacities ?? [])
        || !self::objectList($row->production->versions ?? [])
        || !self::objectList($row->production->attachments ?? [])
        || !CheckoutEvent::validVersion($row->version ?? null)
        || !is_string($row->eventSerial->name ?? '') || !is_string($row->title ?? '')
        || !is_bool($row->reservable ?? false) || !is_bool($row->mandatory ?? false)) {
      return false;
    }
    foreach (['name', 'city', 'slug'] as $key) {
      if (!is_string($row->venue->$key ?? '')) {
        return false;
      }
    }
    foreach ($row->production->attachments ?? [] as $attachment) {
      if (!Production::validAttachment($attachment)) {
        return false;
      }
    }
    foreach ($row->production->versions ?? [] as $version) {
      if (!CheckoutEvent::validVersion($version)) {
        return false;
      }
    }
    $places = $row->availableTickets ?? [];
    if (!is_object($places) && !is_array($places)) {
      return false;
    }
    foreach ($places as $amount) {
      if (!is_int($amount) || $amount < 0 || $amount > 2147483647) {
        return false;
      }
    }
    foreach ($row->childEvents ?? [] as $child) {
      if (!self::validRelations($child) || !self::listId($child->production->id ?? null)
          || trim($child->title ?? '') === '') {
        return false;
      }
    }
    return true;
  }

  private static function listId($id) {
    return (is_int($id) || is_string($id)) && (int) $id > 0 && (string) (int) $id === (string) $id;
  }

  private static function checkedList($events) {
    if (!self::objectList($events)) {
      return null;
    }
    foreach ($events as $event) {
      if (!self::listId($event->id ?? null)
          || !self::listId($event->production->id ?? null)
          || !is_object($event->venue ?? null) || !self::validRelations($event)
          || trim($event->title ?? '') === '' || !self::validSchedule($event)) {
        return null;
      }
    }
    return self::convertList($events);
  }

  public static function validSchedule($event) {
    return is_string($event->date ?? null) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $event->date, $d)
        && checkdate((int) $d[2], (int) $d[3], (int) $d[1])
        && is_string($event->time ?? null)
        && preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d(?:\.\d{1,9})?)?$/D', $event->time);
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
    $events = $httpClient->getJson(
            '/webservice/season/' . $espai->seasonId . '/events',
            ['productionId' => $productionId]);

    return self::checkedList($events);
  }

  public static function listForVenue($venueId) {
    $espai = Espai::getInstance();

    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $events = $httpClient->getJson(
            '/webservice/season/' . $espai->seasonId . '/events',
            ['venueId' => $venueId]);

    return self::checkedList($events);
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
      if ($value !== null && property_exists($result, $key)) {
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

/** Validate the checkout read before creating or replacing a session draft. */
final class CheckoutEvent {
  private const MISSING = 'Keine Platzangabe verfügbar. Bitte versuchen Sie es später erneut.';
  private const INVALID = 'Die Platzangaben sind ungültig. Bitte versuchen Sie es später erneut.';
  private const FULL = 'Keine freien Plätze für diese Vorstellung.';
  private const NO_PRICE = 'Für diese Veranstaltung sind keine gültigen Tarife hinterlegt.';
  private const LOCKED = 'Diese Vorstellung ist nicht zur Buchung freigegeben.';

  private static function label($s) {
    return is_string($s) && trim($s) !== '';
  }

  private static function validId($id) {
    return is_int($id) && $id > 0;
  }

  private static function slot($e, $id) {
    if (!is_object($e) || ($e->id ?? null) !== $id || !self::validId($e->production->id ?? null)
        || !self::label($e->title ?? null) || !self::label($e->venue->name ?? null)
        || !self::label($e->venue->city ?? null)
        || !is_int($e->production->durationInMinutes ?? null) || $e->production->durationInMinutes < 0
        || !Event::validSchedule($e)) {
      return false;
    }
    return is_array($e->childEvents ?? []) && is_array($e->prices ?? []);
  }

  /** Manager contract is Map<String,Integer>. Legacy [n] requires one unambiguous category. */
  private static function seats($raw, $labels, &$map) {
    $map = [];
    if ($raw === null || $raw === [] || (is_object($raw) && !(array) $raw)) {
      return self::MISSING;
    }
    if (is_array($raw) && array_keys($raw) === [0] && count($labels) <= 1) {
      $raw = (object) [($labels[0] ?? 'Plätze') => $raw[0]];
    }
    if (!is_object($raw)) {
      return self::INVALID;
    }
    foreach ($raw as $name => $amount) {
      if (!self::label($name) || !is_int($amount) || $amount < 0 || $amount > 2147483647) {
        $map = [];
        return self::INVALID;
      }
      $map[$name] = $amount;
    }
    return max($map) > 0 ? '' : self::FULL;
  }

  private static function selectable($event) {
    return ($event->reservable ?? null) === true
        && (!property_exists($event, 'status') || $event->status === 'NORMAL');
  }

  private static function rates($rates) {
    $result = $seen = [];
    foreach ($rates as $rate) {
      $id = $rate->id ?? null;
      if (!self::validId($id)) {
        continue;
      }
      if (isset($seen[$id])) {
        unset($result[$id]);
        continue;
      }
      $seen[$id] = true;
      if (is_int($rate->price ?? null) && $rate->price >= 0 && $rate->price <= 2147483647
          && self::label($rate->seatCategory ?? null) && self::label($rate->priceCategory ?? null)) {
        $result[$id] = $rate;
      }
    }
    return $result;
  }

  // Lists may omit rates. If supplied, use the same category and price
  // checks as ticket selection. Checkout always re-reads the current event.
  public static function canBookFromList($event) {
    if ($event->reservable !== true || ($event->status ?? 'NORMAL') !== 'NORMAL'
        || !self::label($event->venue->name ?? null) || !self::label($event->venue->city ?? null)) {
      return false;
    }
    $rates = self::rates($event->prices ?? []);
    $labels = array_values(array_unique(array_column($rates, 'seatCategory')));
    if (self::seats($event->availableTickets ?? null, $labels, $places) !== '') {
      return false;
    }
    foreach ($event->childEvents ?? [] as $child) {
      if ($child->mandatory && ($child->reservable !== true || ($child->status ?? 'NORMAL') !== 'NORMAL'
          || self::seats($child->availableTickets ?? null, [], $childPlaces) !== '')) {
        return false;
      }
    }
    $categories = isset($event->prices) ? $labels : ['Sitzplatz', 'Rollstuhlplatz'];
    foreach ($categories as $label) {
      if (($places[$label] ?? 0) > 0) {
        return true;
      }
    }
    return false;
  }

  private static function filter($e) {
    $rates = self::rates($e->prices ?? []);
    $labels = array_values(array_unique(array_column($rates, 'seatCategory')));
    $reason = self::seats($e->availableTickets ?? null, $labels, $e->availableTickets);
    $e->prices = array_values(array_filter($rates, static function ($price) use ($e) {
      return ($e->availableTickets[$price->seatCategory] ?? 0) > 0;
    }));
    if (!$reason && !$e->prices) {
      $reason = $rates ? self::MISSING : self::NO_PRICE;
    }
    if (!$reason && !self::selectable($e)) {
      $reason = self::LOCKED;
    }
    $offers = $seen = [];
    foreach ($e->childEvents ?? [] as $child) {
      $id = $child->id ?? null;
      if (!self::validId($id) || $id === $e->id || isset($seen[$id])
          || !self::validVersion($child->version ?? null) || !is_bool($child->mandatory ?? null) || !self::label($child->title ?? null)) {
        throw new \UnexpectedValueException();
      }
      $seen[$id] = true;
      $problem = self::seats($child->availableTickets ?? null, [], $child->availableTickets);
      if ($problem || !self::selectable($child)) {
        if ($child->mandatory && !$reason) {
          $reason = 'Das verbindliche Zusatzangebot ist nicht buchbar. '
              . ($problem === self::FULL ? 'Keine freien Plätze.' : ($problem ?: 'Die Buchung ist gesperrt.'));
        }
        continue;
      }
      if (!is_object($child->production ?? null) || !is_int($child->production->durationInMinutes ?? null)
          || $child->production->durationInMinutes < 0 || !is_string($child->production->description ?? '')) {
        throw new \UnexpectedValueException();
      }
      $offers[] = $child;
    }
    $e->childEvents = $offers;
    return $reason;
  }

  // The DTO may omit optional relations or send JSON null. Converters iterate supplied fields.
  private static function optionalFields($object) {
    foreach ($object as $key => $value) {
      if ($value === null && is_object($object)) {
        unset($object->$key);
      } elseif (is_object($value) || is_array($value)) {
        self::optionalFields($value);
      }
    }
  }

  public static function validVersion($version) {
    if (!isset($version)) {
      return true;
    }
    if (!is_object($version)) {
      return false;
    }
    if (isset($version->id) && !is_numeric($version->id)) {
      return false;
    }
    foreach (['versionName', 'subtitles', 'spokenLanguage', 'mediaFormat'] as $name) {
      if (isset($version->$name) && !is_string($version->$name)) {
        return false;
      }
    }
    return true;
  }

  public static function load($id) {
    $failure = [null, null, 'Die Vorstellung kann derzeit nicht geladen werden. Bitte versuchen Sie es später erneut.'];
    if ((!is_string($id) && !is_int($id)) || (int) $id <= 0 || (string) (int) $id !== (string) $id) {
      return $failure;
    }
    try {
      $cfg = Espai::getInstance();
      $client = HttpClient::getInstance($cfg->baseUrl, $cfg->apiKey);
      $base = '/webservice/season/' . $cfg->seasonId;
      $row = $client->getJson($base . '/events/' . $id);
      if (!self::slot($row, (int) $id) || !self::validVersion($row->version ?? null)
          || (isset($row->season->id) && $row->season->id !== (int) $cfg->seasonId)) {
        return $failure;
      }
      $reason = self::filter($row);
      $film = $client->getJson($base . '/productions/' . $row->production->id);
      if (($film->id ?? null) !== $row->production->id || !self::label($film->title ?? null)
          || !is_string($film->description ?? '')) {
        return $failure;
      }
      self::optionalFields($row);
      self::optionalFields($film);
      // Only guard the legacy model converters, never intercept WordPress notices.
      set_error_handler(static function ($level, $message) {
        throw new \UnexpectedValueException();
      }, E_WARNING | E_NOTICE);
      try {
        $event = Event::of($row);
        $production = Production::of($film);
      } finally {
        restore_error_handler();
      }
      $poster = $production->attachments['Poster'][0] ?? null;
      if ($poster !== null && (!self::validId($poster->id ?? null) || !is_string($poster->caption ?? ''))) {
        unset($production->attachments['Poster']);
      }
      return [$event, $production, $reason];
    } catch (\Throwable $e) {
      return $failure;
    }
  }
}
