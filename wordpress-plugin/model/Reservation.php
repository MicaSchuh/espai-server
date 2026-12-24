<?php

namespace app\espai\wordpress;

class Reservation {

  public $id;
  public $company;
  public $givenName;
  public $surname;
  public $address;
  public $postcode;
  public $city;
  public $phone;
  public $email;

  public $message;

  public $event;
  public $childEvents = [];
  public $tickets = [];

  public $extras = [];
  public $addressFormFields = [];
  public $addressVerified = false;
  public $acceptTos;
  public $submissionPending = false;
  public $selectionNeedsReview = false;
  private $checkoutFormKey = null;

  public const SUBMISSION_ACCEPTED = 'accepted';
  public const SUBMISSION_REJECTED = 'rejected';
  public const SUBMISSION_NOT_SENT = 'not_sent';
  public const SUBMISSION_UNCONFIRMED = 'unconfirmed';

  public function requireAddressReview() {
    $this->addressVerified = false;
    $this->checkoutFormKey = null;
  }

  public function addressFormAction() {
    return 'espai_checkout_address_' . $this->checkoutFormToken();
  }

  public function checkoutFormToken() {
    if ($this->checkoutFormKey === null) {
      $this->checkoutFormKey = bin2hex(random_bytes(32));
    }

    // Bind the form to both the data sent to espai and the event shown in
    // the summary. Another tab can change this session's reservation.
    $snapshot = [self::toPayload($this), $this->event, $this->submissionPending, $this->selectionNeedsReview];
    return hash_hmac('sha256', serialize($snapshot), $this->checkoutFormKey);
  }

  public function consumeCheckoutFormToken($token) {
    if (!is_string($token) || $this->checkoutFormKey === null
        || !hash_equals($this->checkoutFormToken(), $token)) {
      return false;
    }

    // The form authorizes a single attempt.
    $this->checkoutFormKey = null;
    return true;
  }

  // Persist the consumed form BEFORE the remote write. A worker can die
  // after the manager has saved the booking. Never send without reading
  // the exact pending draft back under the session lock.
  public function beginSubmission($consumedToken) {
    if ($this->submissionPending || session_status() !== PHP_SESSION_ACTIVE
        || ($_SESSION['reservation'] ?? null) !== $this) {
      return false;
    }
    $this->submissionPending = true;
    $marker = hash('sha256', $consumedToken);
    $_SESSION['espai_pending_attempt'] = $marker;
    if (!self::saveAndReload() || ($_SESSION['espai_pending_attempt'] ?? null) !== $marker
        || serialize($_SESSION['reservation'] ?? null) !== serialize($this)) {
      return false;
    }
    unset($_SESSION['espai_pending_attempt']);
    $_SESSION['reservation'] = $this;
    return true;
  }

  public static function saveAndReload() {
    $warning = false;
    set_error_handler(static function () use (&$warning) {
      $warning = true;
      return true;
    }, E_WARNING | E_USER_WARNING);
    try {
      return session_status() === PHP_SESSION_ACTIVE && session_write_close()
          && !$warning && session_start() && !$warning;
    } catch (\Throwable $e) {
      return false;
    } finally {
      restore_error_handler();
    }
  }

  public static function checkTicketAvailability($reservation) {
    return self::validationErrors('/webservice/reservations/checkTicketAvailability', $reservation);
  }

  public static function validate($reservation) {
    return self::validationErrors('/webservice/reservations/validate', $reservation);
  }

  private static function validationErrors($path, $reservation) {
    $espai = Espai::getInstance();
    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $result = $httpClient->POSTWithStatus($path, self::toPayload($reservation));
    // Both validation endpoints return a JSON list of error strings. Only a
    // verified HTTP 200 with an empty list authorizes the next booking step.
    $failure = ['Die Verfügbarkeit Ihrer Buchung konnte nicht geprüft werden. Bitte versuchen Sie es später erneut.'];
    if (!$result['transportOk'] || $result['httpStatus'] !== 200 || !$result['jsonValid'] || !is_array($result['data'])) {
      return $failure;
    }
    foreach ($result['data'] as $message) {
      if (!is_string($message) || trim($message) === '') {
        return $failure;
      }
    }
    return $result['data'];
  }

  public static function send($reservation) {
    $espai = Espai::getInstance();
    $httpClient = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
    $result = $httpClient->POSTWithStatus('/webservice/reservations/submit', self::toPayload($reservation));
    if (!$result['attempted']) {
      return self::SUBMISSION_NOT_SENT;
    }
    // ReservationWebservice.submit returns Java Boolean: true on success,
    // false on rejection before saving. All other outcomes are unconfirmed.
    if ($result['transportOk'] && $result['httpStatus'] === 200 && $result['jsonValid']) {
      if ($result['data'] === true) {
        return self::SUBMISSION_ACCEPTED;
      }
      if ($result['data'] === false) {
        return self::SUBMISSION_REJECTED;
      }
    }
    return self::SUBMISSION_UNCONFIRMED;
  }

  public static function toPayload(Reservation $reservation) {
    $payload = [];
    $payload['company'] = $reservation->company;
    $payload['givenName'] = $reservation->givenName;
    $payload['surname'] = $reservation->surname;
    $payload['address'] = $reservation->address;
    $payload['postcode'] = $reservation->postcode;
    $payload['city'] = $reservation->city;
    $payload['phone'] = $reservation->phone;
    $payload['email'] = $reservation->email;

    $payload['message'] = $reservation->message;
    $payload['event'] = $reservation->event->id;
    // Older session drafts can still contain add-ons from another event.
    $eventChildIds = array_column($reservation->event->childEvents ?? [], 'id');
    $selectedChildIds = array_intersect(
        array_filter((array) $reservation->childEvents, 'is_scalar'),
        $eventChildIds
    );
    if ($selectedChildIds) {
      $payload['childEvents'] = array_values(array_map('intval', $selectedChildIds));
    }

    if (!empty($reservation->tickets)) {
      $payload['tickets'] = [];
      foreach ($reservation->tickets as $key => $value) {
        $payload['tickets'][$key] = (int) $value;
      }
    }
    $payload['extras'] = $reservation->extras;
    $payload['acceptTos'] = isset($reservation->acceptTos)
            ? $reservation->acceptTos : false;

    return $payload;
  }

}
