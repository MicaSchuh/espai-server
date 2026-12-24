<?php

namespace app\espai\wordpress;

/** Validate checkout selections against the event's server-provided data. */
class ReservationSelection {

  private const MAX_AMOUNT = 2147483647; // Java Integer in the reservation API.

  private static function readInt($value, $max = PHP_INT_MAX) {
    if (is_int($value)) {
      return $value >= 0 && $value <= $max ? $value : null;
    }
    if (!is_string($value) || !preg_match('/^[0-9]+$/D', $value)) {
      return null;
    }
    $digits = ltrim($value, '0');
    if ($digits === '') {
      return 0;
    }
    $limit = (string) $max;
    if (strlen($digits) > strlen($limit)
        || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
      return null;
    }
    return (int) $digits;
  }

  public static function sameEvent($left, $right) {
    $leftId = self::readInt($left->id ?? null);
    $rightId = self::readInt($right->id ?? null);
    return $leftId !== null && $leftId > 0 && $leftId === $rightId;
  }

  /** A price is valid only when the API provides the ID, both labels and cents. */
  public static function prices($event) {
    $prices = [];
    $seen = [];
    foreach ((array) ($event->prices ?? []) as $price) {
      $id = self::readInt($price->id ?? null);
      if ($id === null || $id === 0) {
        continue;
      }
      if (isset($seen[$id])) {
        // An ambiguous tariff ID cannot be safely selected.
        unset($prices[$id]);
        continue;
      }
      $seen[$id] = true;
      $cents = self::readInt($price->price ?? null, self::MAX_AMOUNT);
      $tariff = $price->priceCategory ?? null;
      $seat = $price->seatCategory ?? null;
      if ($cents === null || !is_string($tariff) || trim($tariff) === ''
          || !is_string($seat) || trim($seat) === '') {
        continue;
      }
      $prices[$id] = ['id' => $id, 'tariff' => $tariff, 'seat' => $seat, 'priceCents' => $cents];
    }
    return $prices;
  }

  /** Keep only selected positive quantities; calculate all totals in cents. */
  public static function tickets($event, $input) {
    $prices = self::prices($event);
    $chosen = [];
    $quantities = [];
    $seen = [];
    $errors = [];
    if (!$prices) {
      $errors[] = 'Für diese Veranstaltung sind keine gültigen Tarife hinterlegt.';
    }
    if (!is_array($input)) {
      $errors[] = 'Bitte überprüfen Sie Ihre Ticketauswahl.';
      $input = [];
    }
    foreach ($input as $rawId => $rawQuantity) {
      $id = self::readInt($rawId);
      $quantity = $rawQuantity === '' ? 0 : self::readInt($rawQuantity, self::MAX_AMOUNT);
      if ($id === null || !isset($prices[$id])) {
        $errors[] = 'Ein ausgewählter Tarif ist ungültig oder nicht mehr verfügbar. Bitte wählen Sie die Tickets erneut aus.';
        continue;
      }
      if (isset($seen[$id])) {
        $errors[] = 'Ein Tarif wurde mehrfach übermittelt. Bitte überprüfen Sie Ihre Ticketauswahl.';
        continue;
      }
      $seen[$id] = true;
      if ($quantity === null) {
        $errors[] = 'Bitte geben Sie für die Tickets eine nicht-negative ganze Anzahl ein.';
        continue;
      }
      if ($quantity > 0) {
        // Preserve the valid form value for the draft; the actual API payload
        // converts quantities to integers in Reservation::toPayload().
        $chosen[$id] = $rawQuantity;
        $quantities[$id] = $quantity;
      }
    }

    $rows = [];
    $count = 0;
    $totalCents = 0;
    foreach ($prices as $id => $price) {
      if (!isset($quantities[$id])) {
        continue;
      }
      $quantity = $quantities[$id];
      $cents = $price['priceCents'];
      if ($quantity > self::MAX_AMOUNT - $count
          || ($cents > 0 && $quantity > intdiv(PHP_INT_MAX - $totalCents, $cents))) {
        $errors[] = 'Die Ticketanzahl oder der Gesamtpreis ist zu hoch. Bitte überprüfen Sie Ihre Eingaben.';
        continue;
      }
      $lineCents = $quantity * $cents;
      $count += $quantity;
      $totalCents += $lineCents;
      $rows[] = $price + ['quantity' => $quantity, 'lineCents' => $lineCents];
    }
    if ($count === 0) {
      $errors[] = 'Bitte wählen Sie mindestens ein Ticket aus.';
    }
    return ['tickets' => $chosen, 'rows' => $rows, 'count' => $count,
        'totalCents' => $totalCents, 'errors' => array_values(array_unique($errors))];
  }

  /** Mandatory events are displayed even if capacity must be checked by the API. */
  public static function canSelectChild($child) {
    if (!empty($child->mandatory)) {
      return true;
    }
    if (empty($child->reservable)) {
      return false;
    }
    foreach ((array) ($child->availableTickets ?? []) as $amount) {
      $amount = self::readInt($amount, self::MAX_AMOUNT);
      if ($amount !== null && $amount > 0) {
        return true;
      }
    }
    return false;
  }

  /** IDs must belong to this event. Never retain deselected optional offers. */
  public static function children($event, $input) {
    $known = [];
    $errors = [];
    foreach ((array) ($event->childEvents ?? []) as $child) {
      $id = self::readInt($child->id ?? null);
      if ($id === null || $id === 0 || isset($known[$id])) {
        $errors[] = 'Ein Zusatzangebot konnte nicht eindeutig zugeordnet werden. Bitte prüfen Sie die Ticketauswahl erneut.';
        continue;
      }
      $known[$id] = $child;
    }
    if (!is_array($input)) {
      $errors[] = 'Bitte überprüfen Sie die ausgewählten Zusatzangebote.';
      $input = [];
    }
    $requested = [];
    foreach ($input as $rawId) {
      $id = self::readInt($rawId);
      if ($id === null || !isset($known[$id])) {
        $errors[] = 'Ein ausgewähltes Zusatzangebot gehört nicht zu dieser Vorstellung. Bitte wählen Sie die Zusatzangebote erneut aus.';
        continue;
      }
      $requested[$id] = true;
    }
    $ids = [];
    $rows = [];
    foreach ($known as $id => $child) {
      if (empty($child->mandatory) && !isset($requested[$id])) {
        continue;
      }
      if (!self::canSelectChild($child)) {
        $errors[] = 'Ein ausgewähltes Zusatzangebot ist nicht mehr verfügbar. Bitte wählen Sie die Zusatzangebote erneut aus.';
        continue;
      }
      $ids[] = $id;
      $rows[] = $child;
    }
    return ['ids' => $ids, 'rows' => $rows, 'options' => $known,
        'errors' => array_values(array_unique($errors))];
  }

  /** Exact cents, including zero-price tickets; avoid floating-point totals. */
  public static function formatPrice($cents) {
    $euros = (string) intdiv($cents, 100);
    $euros = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $euros);
    return $euros . ',' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT) . ' €';
  }

  public static function versionLabel($event) {
    if (class_exists(ProductionVersion::class) && method_exists(ProductionVersion::class, 'displayName')) {
      return ProductionVersion::displayName(ProductionVersion::forEvent($event));
    }
    return (string) ($event->version->versionName ?? '');
  }
}
