<?php
use app\espai\wordpress\ReservationSelection;
require_once __DIR__ . '/../model/ReservationSelection.php';
use app\espai\wordpress\CheckoutNewsletter;
require_once __DIR__ . '/../newsletter/checkout.php';

nocache_headers();
// Another POST may acquire the lock between saving and re-reading the pending
// draft. Hand the lock back and show its status via GET, never re-post.
// Once the original request has finished, its transient marker is gone.
if (!empty($_SESSION['reservation']->submissionPending)
    && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && is_string($_POST['checkoutFormToken'] ?? null)
    && hash('sha256', $_POST['checkoutFormToken']) === ($_SESSION['espai_pending_attempt'] ?? null)) {
  wp_safe_redirect(home_url('/buchen/zusammenfassung/'), 303);
  exit;
}
if (!isset($_SESSION['reservation'])) {
  // A second POST after a completed booking must not create another booking.
  $postedToken = $_POST['checkoutFormToken'] ?? null;
  if (!empty($_SESSION['espai_booking_success'])
      && (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
          || (is_string($postedToken) && hash('sha256', $postedToken) === ($_SESSION['espai_accepted_form'] ?? null)))) {
    wp_safe_redirect(trailingslashit(get_home_url()) . 'buchen/danke', 303);
  } else {
    wp_safe_redirect(home_url());
  }
  exit;
}

$reservation = $_SESSION['reservation'];
if (!$reservation instanceof \app\espai\wordpress\Reservation || !isset($reservation->event->id)) {
  wp_safe_redirect(home_url());
  exit;
}
if (empty($reservation->addressVerified) && empty($reservation->submissionPending)) {
  wp_safe_redirect(home_url('/buchen/adresse'), 303);
  exit;
}
unset($_SESSION['espai_booking_success'], $_SESSION['espai_accepted_form'], $_SESSION[CheckoutNewsletter::SESSION_KEY]);
$espai_title = 'Zusammenfassung der Reservierung';

$event = $reservation->event;

$totalMinutes = $event->production->durationInMinutes;

// Build the price overview from the selected tariff IDs and the same event
// snapshot used during ticket selection. An incomplete draft cannot be sent.
$ticketReview = ReservationSelection::tickets($event, $reservation->tickets ?? []);
$childReview = ReservationSelection::children($event, $reservation->childEvents ?? []);
$selectionErrors = array_merge($ticketReview['errors'], $childReview['errors']);
if (!empty($reservation->selectionNeedsReview)) {
  $selectionErrors[] = 'Bitte überprüfen und bestätigen Sie Ihre Ticketauswahl erneut.';
}
if (empty($selectionErrors) && empty($reservation->submissionPending)) {
  // Clean legacy zero rows, duplicates and missing mandatory offers. The
  // normalized IDs shown here are exactly those used in the API payload.
  $reservation->tickets = $ticketReview['tickets'];
  $reservation->childEvents = $childReview['ids'];
}
$errors = $selectionErrors;
$newsletterRequested = false;

$submit = empty($reservation->submissionPending) && ($_POST['action'] ?? '') === 'submit';
if ($submit && !$reservation->consumeCheckoutFormToken($_POST['checkoutFormToken'] ?? null)) {
  $errors['form'] = 'Das Buchungsformular ist nicht mehr aktuell. Bitte prüfen Sie die angezeigten Buchungsdaten und bestätigen Sie sie erneut.';
  $submit = false;
}

// A lost response cannot be reconciled by another form submission.
if ($submit && empty($selectionErrors)) {
  $acceptTos = ($_POST['tos'] ?? '') === 'true';
  if (!$acceptTos) {
    $errors['tos'] = 'Bitte akzeptieren Sie die AGB um fortzufahren.';
  }
  $reservation->acceptTos = $acceptTos;

  // The actual checkbox, not a stale or injected extra, is the source of
  // consent. A validated submission with the box unchecked clears old consent.
  $newsletterRequested = ($_POST['newsletter'] ?? '') === 'true';
  if (empty($errors)) {
    if ($reservation->extras === null) {
      $reservation->extras = [];
    }
    if (!is_array($reservation->extras)) {
      $errors['extras'] = 'Bitte überprüfen Sie Ihre Angaben und versuchen Sie es erneut.';
    } else {
      unset($reservation->extras['Newsletter']);
      if ($newsletterRequested) {
        // Store the stated intent with the booking, not a DOI confirmation.
        $reservation->extras['Newsletter'] = 'ja';
      }
    }
  }

  if (empty($errors)) {

    $errors = \app\espai\wordpress\Reservation::validate($reservation);

    if (empty($errors)) {
      if (!$reservation->beginSubmission($_POST['checkoutFormToken'])) {
        wp_die('Die Buchung wurde nicht übermittelt. Die Sitzung konnte nicht sicher gespeichert werden. Bitte wenden Sie sich an das <a href="' . esc_url(home_url('/kontakt/')) . '">Projektbüro</a>.', '', ['response' => 503]);
      }
      try {
        $status = \app\espai\wordpress\Reservation::send($reservation);
      } catch (\Throwable $exception) {
        $status = \app\espai\wordpress\Reservation::SUBMISSION_UNCONFIRMED;
      }

      if ($status === \app\espai\wordpress\Reservation::SUBMISSION_ACCEPTED) {
        $_SESSION['espai_booking_success'] = true;
        $_SESSION['espai_accepted_form'] = hash('sha256', $_POST['checkoutFormToken']);
        unset($_SESSION['reservation']);
        // Newsletter is a separate, optional operation. Booking success is
        // final even when CiviCRM fails or the registration is unconfirmed.
        if (!$newsletterRequested && (!\app\espai\wordpress\Reservation::saveAndReload()
            || empty($_SESSION['espai_booking_success']) || isset($_SESSION['reservation'])
            || ($_SESSION['espai_accepted_form'] ?? null) !== hash('sha256', $_POST['checkoutFormToken']))) {
          $bookingConfirmedInThisRequest = true;
          require __DIR__ . '/checkout_success.php';
          exit;
        }
        if (!CheckoutNewsletter::afterAccepted($reservation, $newsletterRequested, $_POST['checkoutFormToken'])) {
          $bookingConfirmedInThisRequest = true;
          require __DIR__ . '/checkout_success.php';
          exit;
        }
        wp_safe_redirect(trailingslashit(get_home_url()) . 'buchen/danke', 303);
        exit;
      }
      if ($status === \app\espai\wordpress\Reservation::SUBMISSION_REJECTED) {
        $reservation->submissionPending = false;
        $errors['submission'] = 'Ihre Buchung wurde nicht angenommen. Bitte prüfen Sie Ihre Angaben und die verfügbaren Plätze.';
      } elseif ($status === \app\espai\wordpress\Reservation::SUBMISSION_NOT_SENT) {
        $reservation->submissionPending = false;
        $errors['submission'] = 'Ihre Buchung konnte nicht übertragen werden. Bitte versuchen Sie es später erneut.';
      }
    }
  }
}

if (!empty($reservation->submissionPending)) {
  $errors['submission'] = 'Wir konnten den Eingang Ihrer Buchung nicht bestätigen. Bitte buchen Sie nicht erneut. Wenden Sie sich an das Projektbüro, damit wir den Eingang prüfen können.';
}
$generalErrors = $errors;
unset($generalErrors['tos']);

?>

<?php get_header(); ?>

<div class="espai-content">
<form method="POST" class="espai-form">
  <?php if (empty($reservation->submissionPending)) { ?>
  <input type="hidden" name="checkoutFormToken" value="<?= esc_attr($reservation->checkoutFormToken()) ?>" />
  <?php } ?>
  <h1 class="espai-checkout-summary-title">Zusammenfassung</h1>

  <?php if (empty($reservation->submissionPending)) { ?>
    <p>Bitte prüfen Sie Ihre Buchung noch einmal auf Vollständigkeit und Richtigkeit.</p>
  <?php } ?>

  <?php if (!empty($generalErrors)) { ?>
    <div role="alert" class="validation-error">
      <?php foreach ($generalErrors as $message) { ?>
        <p><?= esc_html($message) ?></p>
      <?php } ?>
      <?php if (!empty($reservation->submissionPending)) { ?>
        <a href="<?= esc_url(home_url('/kontakt/')) ?>">Projektbüro kontaktieren</a>
      <?php } ?>
    </div>
  <?php } ?>

  <h3>Ihre Vorstellung</h3>

  <div><?= esc_html($event->title) ?><?php $versionName = ReservationSelection::versionLabel($event); ?><?= $versionName !== '' ? ' (' . esc_html($versionName) . ')' : '' ?></div>
  <div>Beginn <?= esc_html(\app\espai\wordpress\EspaiPlugin::formatDate($event->date)) ?>, <?= esc_html(\app\espai\wordpress\EspaiPlugin::formatTime($event->time)) ?> Uhr</div>
  <div>Laufzeit Film <?= esc_html($event->production->durationInMinutes) ?> min.</div>
  <?php
    $venue = $event->venue ?? null;
    $postcode = trim((string) ($venue->postcode ?? ''));
    $city = trim((string) ($venue->city ?? ''));
    $venueParts = [
      trim((string) ($venue->name ?? '')),
      trim((string) ($venue->address ?? '')),
      trim($postcode . ' ' . $city),
    ];
    $venueAddress = implode(', ', array_filter($venueParts, static fn($part) => $part !== ''));
  ?>
  <?php if ($venueAddress !== '') { ?>
    <div><?= esc_html($venueAddress) ?></div>
  <?php } ?>

  <h3>Ihre Tickets</h3>
  <?php if (empty($ticketReview['errors'])) { ?>
    <ul class="espai-ticket-summary">
      <?php foreach ($ticketReview['rows'] as $row) { ?>
        <li class="mb-2">
          <strong><?= $row['quantity'] ?> × <?= esc_html($row['tariff']) ?> · <?= esc_html($row['seat']) ?></strong><br />
          Einzelpreis: <?= esc_html(ReservationSelection::formatPrice($row['priceCents'])) ?> · Zwischensumme: <?= esc_html(ReservationSelection::formatPrice($row['lineCents'])) ?>
        </li>
      <?php } ?>
    </ul>
    <p><strong><?= $ticketReview['count'] ?> <?= $ticketReview['count'] === 1 ? 'Ticket' : 'Tickets' ?> · Gesamtpreis: <?= esc_html(ReservationSelection::formatPrice($ticketReview['totalCents'])) ?></strong></p>
  <?php } else { ?>
    <p>Die Ticketübersicht ist unvollständig. Bitte korrigieren Sie Ihre Auswahl.</p>
  <?php } ?>

  <?php if (!empty($childReview['options']) || !empty($childReview['rows'])) { ?>
    <h3>Zusatzangebote</h3>
    <?php if (empty($childReview['rows'])) { ?>
      <p>Keine Zusatzangebote ausgewählt.</p>
    <?php } else { ?>
      <ul>
        <?php foreach ($childReview['rows'] as $child) { ?>
          <?php $childVersion = ReservationSelection::versionLabel($child); ?>
          <li><?= esc_html($child->title ?? 'Zusatzangebot') ?><?= $childVersion !== '' ? ' (' . esc_html($childVersion) . ')' : '' ?><?= !empty($child->mandatory) ? ' (fester Bestandteil)' : '' ?><?php if (isset($child->production->durationInMinutes)) { ?>, <?= esc_html($child->production->durationInMinutes) ?> min.<?php } ?></li>
        <?php } ?>
      </ul>
    <?php } ?>
  <?php } ?>

  <?php if (empty($reservation->submissionPending)) { ?>
    <div>
      <?php $eventPath = '/buchen/veranstaltung/' . \app\espai\wordpress\EspaiPlugin::slugify($event->title) . '-' . $event->id; ?>
      <a href="<?= esc_url(home_url($eventPath)) ?>">Tickets bearbeiten</a>
    </div>
  <?php } ?>

  <h3>Persönliche Daten</h3>

  <?= esc_html($reservation->company ?? '') ?><br />
  <?= esc_html($reservation->givenName ?? '') ?> <?= esc_html($reservation->surname ?? '') ?><br />
  <?= esc_html($reservation->address ?? '') ?><br />
  <?= esc_html($reservation->postcode ?? '') ?> <?= esc_html($reservation->city ?? '') ?><br /><br />

  Telefon: <?= esc_html($reservation->phone ?? '') ?><br />
  E-Mail: <?= esc_html($reservation->email ?? '') ?><br />

  <?php if (empty($reservation->submissionPending)) { ?>
    <div class="mt-1 mb-3">
      <a href="<?= esc_url(home_url('/buchen/adresse')) ?>">Adresse korrigieren</a>
    </div>
  <?php } ?>

  <?php if (empty($reservation->submissionPending)) { ?>
  <div>
    <label>
      <input type="checkbox" name="tos" value="true"<?= !empty($reservation->acceptTos) ? ' checked' : '' ?> /> Ich akzeptiere die <a href="<?= esc_attr(trailingslashit(get_home_url())) ?>agb" target="_blank">Allgemeinen Geschäftsbedingungen</a>.
    </label>

    <?php if (isset($errors['tos'])) { ?><p role="alert" class="validation-error"><?= esc_html($errors['tos']) ?></p><?php } ?>
  </div>

  <div>
    <label>
      <input type="checkbox" name="newsletter" value="true"<?= $newsletterRequested ? ' checked' : '' ?> /> Ich möchte den Newsletter des Objektiv e.V. mit Informationen zu medienpädagogischen Themen und Weiterbildungen erhalten.
    </label>
    <p>Falls Ihre E-Mail-Adresse noch nicht bestätigt ist, müssen Sie die Newsletter-Anmeldung per E-Mail bestätigen.</p>
  </div>

  <div class="mt-3">
    <button type="submit" name="action" value="submit"<?= !empty($selectionErrors) ? ' disabled' : '' ?>>zahlungspflichtig bestellen</button>
  </div>
  <?php } ?>
</form>
</div>

<?php get_footer(); ?>

