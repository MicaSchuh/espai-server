<?php

namespace app\espai\wordpress;

/**
 * Newsletter opt-in for a confirmed booking. No registration from the
 * summary's GET, thank-you page, failed booking or ambiguous booking response.
 */
class CheckoutNewsletter {

  const SESSION_KEY = 'espai_booking_newsletter';
  const REQUESTED = 'requested';
  const NOT_SENT = 'not_sent';
  const UNCONFIRMED = 'unconfirmed';

  /**
   * Only called after Reservation::send() returned SUBMISSION_ACCEPTED.
   * Return false when the booking confirmation must be shown in this request
   * because the session could not be verified before sending to CiviCRM.
   */
  public static function afterAccepted($reservation, $requested, $consumedToken) {
    if (!$requested || empty($_SESSION['espai_booking_success'])
        || isset($_SESSION['reservation']) || isset($_SESSION[self::SESSION_KEY])) {
      return true;
    }

    // The form token was already consumed by the booking flow. This opaque
    // fingerprint associates a result with its booking, even across tabs.
    $attempt = hash('sha256', $consumedToken);
    $_SESSION[self::SESSION_KEY] = ['attempt' => $attempt, 'status' => self::UNCONFIRMED];

    if (!self::verifySavedAttempt($attempt)) {
      self::logWarning('espai checkout: Booking session could not be verified after a confirmed booking.');
      return false;
    }

    try {
      $status = self::subscribe($reservation);
    } catch (\Throwable $exception) {
      // Even an unexpected WordPress filter or malformed subscriber value
      // must not turn a confirmed booking into a failed response.
      $status = self::UNCONFIRMED;
    }
    if ($status !== self::REQUESTED) {
      self::logWarning('espai checkout: Newsletter registration failed after a confirmed booking.');
    }
    // Another tab may already have started a new draft. Never restore an old
    // booking or overwrite the status of a more recent booking.
    try {
      if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
        return true;
      }
      if (self::isCurrentAttempt($attempt)) {
        $_SESSION[self::SESSION_KEY]['status'] = $status;
      }
    } catch (\Throwable $exception) {
      // The saved result remains unconfirmed. Never repeat the API request.
    }
    return true;
  }

  private static function verifySavedAttempt($attempt) {
    $warning = false;
    // PHP can emit a write warning while session_write_close() returns true.
    set_error_handler(static function () use (&$warning) {
      $warning = true;
      return true;
    }, E_WARNING | E_USER_WARNING);
    try {
      if (session_status() !== PHP_SESSION_ACTIVE || !session_write_close() || $warning) {
        return false;
      }

      // Check the persisted state and release the lock before the CRM call.
      return session_start(['read_and_close' => true]) && !$warning && self::isCurrentAttempt($attempt);
    } catch (\Throwable $exception) {
      return false;
    } finally {
      restore_error_handler();
    }
  }

  private static function isCurrentAttempt($attempt) {
    return !empty($_SESSION['espai_booking_success']) && !isset($_SESSION['reservation'])
        && ($_SESSION[self::SESSION_KEY]['attempt'] ?? null) === $attempt;
  }

  private static function logWarning($message) {
    try {
      error_log($message);
    } catch (\Throwable $exception) {
      // Logging cannot invalidate the booking.
    }
  }

  private static function subscribe($reservation) {
    $schooltypeToCode = [
      'Grundschule' => 22,
      'Mittelschule/Realschule' => 23,
      'Gesamtschule' => 24,
      'Gymnasium' => 25,
      'Berufsschule' => 26,
      'Förderschule' => 27,
      'Kita/Vorschule' => 29,
      'Hort' => 30
    ];
    $schoolType = $reservation->extras['Schultyp'] ?? null;
    $email = $reservation->email ?? '';
    if (!is_string($email) || !is_email($email)) {
      return self::NOT_SENT;
    }
    $subscriber = [
      'geschlecht' => '3',
      'vorname' => $reservation->givenName,
      'nachname' => $reservation->surname,
      'e_mail' => $email,
      'schulform' => is_string($schoolType) ? ($schooltypeToCode[$schoolType] ?? 28) : 28,
      'telefon' => $reservation->phone,
      'ort' => $reservation->city,
      'newsletter' => '3'
    ];

    try {
      $client = CiviCrmClient::fromConfig();
      if (is_wp_error($client) || !($client instanceof CiviCrmClient)) {
        return self::NOT_SENT;
      }
    } catch (\Throwable $exception) {
      return self::NOT_SENT;
    }

    try {
      // Single call without HTTP redirects/retries. A lost response is not a
      // reason to automatically send a second opt-in.
      $result = $client->subscribeNewsletter($subscriber, true);
      if (!is_wp_error($result) && is_array($result)
          && array_key_exists('is_error', $result)
          && in_array($result['is_error'], [0, '0', false], true)) {
        return self::REQUESTED;
      }
    } catch (\Throwable $exception) {
      // CiviCRM is independent from the booking; never revoke its success.
    }
    return self::UNCONFIRMED;
  }

}
