<?php
use app\espai\wordpress\ReservationSelection;
require_once __DIR__ . '/../model/ReservationSelection.php';

if (!empty($_SESSION['reservation']->submissionPending)) {
  nocache_headers();
  wp_safe_redirect(trailingslashit(get_home_url()) . 'buchen/zusammenfassung', 303);
  exit;
}

$eventId = get_query_var('espai_event_id');
[$event, $production, $problem] = \app\espai\wordpress\CheckoutEvent::load($eventId);
$espai = \app\espai\wordpress\Espai::getInstance();
$espai_title = 'Tickets auswählen';

if ($problem !== '') {
  // A failed new selection for this event invalidates a previous checkout, also in other tabs.
  $draft = $_SESSION['reservation'] ?? null;
  if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $draft instanceof \app\espai\wordpress\Reservation
      && (string) ($draft->event->id ?? '') === (string) $eventId) {
    $draft->requireAddressReview();
    $draft->selectionNeedsReview = true;
  }
  \app\espai\wordpress\EspaiPlugin::preventPageCache();
  get_header();
  echo '<div class="espai-content espai-checkout-event">';
  if ($event !== null) {
    echo '<h1>' . esc_html($event->title) . '</h1>';
    foreach ($event->availableTickets as $category => $amount) {
      echo '<p>' . esc_html($category) . ': ' . esc_html($amount) . '</p>';
    }
  }
  echo '<p role="status" class="espai-api-error validation-error">' . esc_html($problem) . '</p>';
  echo '<p><a href="' . esc_attr(trailingslashit(get_home_url()) . 'filme/') . '">Zurück zur Filmauswahl</a></p></div>';
  get_footer();
  return;
}

if (!isset($_SESSION['reservation'])) {
  $_SESSION['reservation'] = new \app\espai\wordpress\Reservation();
}
$reservation = $_SESSION['reservation'];
$errors = [];

if (isset($_POST['tickets']) || ($_POST['action'] ?? '') === 'selectTickets') {

  // Each selection replaces the old one, including an omitted/empty optional
  // childEvents field when the last optional offer has been deselected.
  $ticketSelection = ReservationSelection::tickets($event, $_POST['tickets'] ?? []);
  $childSelection = ReservationSelection::children($event, $_POST['childEvents'] ?? []);
  if (!ReservationSelection::sameEvent($reservation->event, $event)) {
    $reservation->extras = [];
    $reservation->addressFormFields = [];
  }
  $reservation->requireAddressReview();
  $reservation->event = $event;
  $reservation->tickets = $ticketSelection['tickets'];
  $reservation->childEvents = $childSelection['ids'];
  $errors = array_merge($ticketSelection['errors'], $childSelection['errors']);

  // Invalid IDs, quantities or incomplete/ambiguous tariff data must not be
  // forwarded to the capacity API. The user must correct the selection first.
  if (empty($errors)) {
    $errors = \app\espai\wordpress\Reservation::checkTicketAvailability($reservation);
  }
  $reservation->selectionNeedsReview = !empty($errors);
  $_SESSION['reservation'] = $reservation;

  if (empty($errors)) {
    wp_safe_redirect(trailingslashit(get_home_url()) . 'buchen/adresse', 303);
    exit;
  }
}

// A draft from another event must not preselect tickets or optional offers.
$sameEvent = ReservationSelection::sameEvent($reservation->event ?? null, $event);
$displayTickets = ReservationSelection::tickets($event, $sameEvent ? ($reservation->tickets ?? []) : [])['tickets'];
$childDisplay = ReservationSelection::children($event, $sameEvent ? ($reservation->childEvents ?? []) : []);
$displayChildIds = $childDisplay['ids'];
$priceOptions = ReservationSelection::prices($event);

?>

<?php get_header(); ?>

<div class="espai-content espai-checkout-event">

<h1><?= esc_html($event->title) ?></h1>
<?php $versionName = ReservationSelection::versionLabel($event); ?>
<?php if ($versionName !== '') { ?>
  <p class="espai-event-version"><strong>Fassung:</strong> <?= esc_html($versionName) ?></p>
<?php } ?>

<div class="grid">
  <div class="lg:col-4 md:col-3 col-12">
    <?php if (!empty($production->attachments['Poster'])) { ?>
      <img class="img-responsive" src="<?= trailingslashit($espai->baseUrl) ?>webservice/attachments/thumbnail/<?= $production->attachments['Poster'][0]->id ?>/datastream" alt="<?= esc_attr($production->attachments['Poster'][0]->caption ?? '') ?>" />
    <?php } ?>
  </div>
  <div class="lg:col-8 md:col-9 col-12">
    <?= wp_kses_post($production->description ?? '') ?>
   
    <div class="mt-5">
      Zeit: <?= \app\espai\wordpress\EspaiPlugin::formatDate($event->date) ?>, <?= \app\espai\wordpress\EspaiPlugin::formatTime($event->time) ?><br />
      Ort: <?= esc_html($event->venue->name) ?>, <?= esc_html($event->venue->city) ?><br />
      Laufzeit: <?= $event->production->durationInMinutes ?> min.
    </div>
    
    <form method="POST" class="espai-form">

      <h3>Tickets reservieren</h3>

      <p>Verfügbare Plätze:
      <?php foreach ($event->availableTickets as $key => $value) { ?>
        <br /><?= esc_html($key) ?>: <?= esc_html($value) ?>
      <?php } ?>
      </p>

      <?php if (isset($errors)) { ?>
        <?php foreach ($errors as $error) { ?>
          <p class="validation-error" role="alert"><?= esc_html($error) ?></p>
        <?php } ?>
      <?php } ?>

      <?php if (empty($priceOptions)) { ?>
        <p class="validation-error" role="alert">Für diese Veranstaltung sind keine gültigen Tarife hinterlegt.</p>
      <?php } else { ?>
      <table class="espai-event-table espai-ticket-table">
        <thead>
          <tr>
            <th>Anz.</th>
            <th>Platz</th>
            <th>Tarif</th>
            <th>Preis</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($priceOptions as $price) { ?>
            <tr>
              <td data-title="Anzahl"><input type="number" name="tickets[<?= $price['id'] ?>]" value="<?= (int) ($displayTickets[$price['id']] ?? 0) ?>" min="0" step="1" aria-label="<?= esc_attr($price['tariff'] . ', ' . $price['seat']) ?>" /></td>
              <td data-title="Platz"><?= esc_html($price['seat']) ?></td>
              <td data-title="Tarif"><?= esc_html($price['tariff']) ?></td>
              <td data-title="Preis"><?= esc_html(ReservationSelection::formatPrice($price['priceCents'])) ?></td>
            </tr>
          <?php } ?>
        </tbody>
      </table>
      <?php } ?>

      <p>Der Eintritt ist direkt im Kino zu bezahlen. Bitte sammeln Sie das Geld vorher ein um Verzögerungen beim Einlass zu vermeiden.</p>

      <?php if (!empty($childDisplay['options'])) { ?>
        <h3>Zusatzangebote</h3>
        <p>Zu dieser Veranstaltung bieten wir folgende Zusatzangebote an.</p>

        <ul class="espai-event-child-events">
          <?php foreach ($childDisplay['options'] as $childId => $child) { ?>
            <?php if (ReservationSelection::canSelectChild($child)) { ?>
            <li>
              <?php if (!empty($child->mandatory)) { ?>
                <input type="hidden" name="childEvents[]" value="<?= $childId ?>" />
                <h3><?= esc_html($child->title ?? 'Zusatzangebot') ?></h3>
              <?php } else { ?>
                <h3><label><input type="checkbox" name="childEvents[]" value="<?= $childId ?>" <?= in_array($childId, $displayChildIds, true) ? 'checked' : '' ?> /> <?= esc_html($child->title ?? 'Zusatzangebot') ?></label></h3>
              <?php } ?>
              <div><?= wp_kses_post($child->production->description ?? '') ?></div>
              <?php if (isset($child->production->durationInMinutes)) { ?><p>Dauer: <?= esc_html($child->production->durationInMinutes) ?> min.</p><?php } ?>
              <p>Verfügbare Plätze:
              <?php foreach ($child->availableTickets as $category => $amount) { ?>
                <br /><?= esc_html($category) ?>: <?= esc_html($amount) ?>
              <?php } ?>
              </p>
              <?php if (!empty($child->mandatory)) { ?><p class="hint-danger">Dieses Zusatzangebot ist fester Bestandteil der Veranstaltung und kann nicht abgewählt werden.</p><?php } ?>
            </li>
            <?php } ?>
          <?php } ?>
        </ul>
        <p class="hint-danger">Bitte beachten Sie, dass sich Ihr Kinobesuch um die angegebene Zeit verlängert.</p>
      <?php } ?>

      <div>
        <button type="submit" name="action" value="selectTickets">weiter ›</button>
      </div>
    </form>
  </div>


</div>

    

</div>

<?php get_footer(); ?>
