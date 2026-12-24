<?php
use app\espai\wordpress\Espai;
use app\espai\wordpress\Event;
use app\espai\wordpress\HttpClient;
use app\espai\wordpress\Reservation;

nocache_headers();
if (!empty($_SESSION['reservation']->submissionPending)) {
  wp_safe_redirect(home_url('/buchen/zusammenfassung'), 303);
  exit;
}

$stopWish = static function ($notice) {
  get_header();
  echo '<div class="espai-content"><p role="alert">' . esc_html($notice) . '</p>'
      . '<p><a href="' . esc_url(home_url('/kontakt/')) . '">Projektbüro kontaktieren</a></p></div>';
  get_footer();
};

$readDate = static function ($text) {
  if (!is_string($text) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $text, $m)
      || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
    return null;
  }
  return DateTimeImmutable::createFromFormat('!Y-m-d', $text, new DateTimeZone('UTC')) ?: null;
};
$findId = static function ($list, $id) {
  if (!is_array($list) || !is_string($id) || !preg_match('/^[1-9][0-9]*$/D', $id)) {
    return null;
  }
  foreach ($list as $item) {
    if (isset($item->id) && (string) $item->id === $id) {
      return $item;
    }
  }
  return null;
};

$espai = Espai::getInstance();
$client = HttpClient::getInstance($espai->baseUrl, $espai->apiKey);
$root = '/webservice/season/' . $espai->seasonId;
$venueSlug = (string) get_query_var('espai_venue_id');
$productionId = (string) get_query_var('espai_production_id');
$venuePath = $root . '/venues/' . rawurlencode($venueSlug);
$venue = $client->getJson($venuePath);
$unavailable = 'Bitte fragen Sie einen anderen Termin direkt beim Projektbüro an.';
$posted = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$allowed = ($venue->allowFreeBooking ?? null) === true;
if (($venue->slug ?? null) !== $venueSlug || empty($venue->id)
    || (!$allowed && ($posted || isset($venue->allowFreeBooking)))
    || ($allowed && !$findId($client->getJson($venuePath . '/productions'), $productionId))) {
  $stopWish($unavailable);
  return;
}
$season = $client->getJson($root);
$seasonStartDate = $readDate($season->start ?? null);
$seasonEndDate = $readDate($season->end ?? null);
$startTime = '08:00';
$endTime = '12:00';
$hallList = $client->getJson($venuePath . '/halls');
$production = $client->getJson($root . '/productions/' . $productionId);
if (!$seasonStartDate || !$seasonEndDate || $seasonEndDate < $seasonStartDate
    || (isset($season->id) && (string) $season->id !== (string) $espai->seasonId)
    || !is_array($hallList) || !$hallList || (string) ($production->id ?? '') !== $productionId
    || !is_string($production->title ?? null) || !is_array($production->versions ?? null) || !$production->versions) {
  $stopWish($unavailable);
  return;
}
foreach (array_merge($hallList, $production->versions) as $option) {
  if (!isset($option->id) || !is_int($option->id) || $option->id < 1) {
    $stopWish($unavailable);
    return;
  }
}
$espai_title = 'Terminwunsch: ' . $production->title;
$event = new Event();
$event->production = $production;
$event->venue = $venue;
$event->status = 'REQUESTED';
$errors = [];
$action = $espai->seasonId . '/' . $venueSlug . '/' . $productionId;
if (!$posted && $allowed) {
  $_SESSION['espai_wish_key'] = bin2hex(random_bytes(32));
}
if ($allowed && empty($_SESSION['espai_wish_key'])) {
  $stopWish('Das Formular ist abgelaufen oder wurde bereits verwendet. Bitte stellen Sie die Anfrage nicht doppelt.');
  return;
}
$token = $allowed ? hash_hmac('sha256', $action, $_SESSION['espai_wish_key']) : '';
if ($posted) {
  if (!is_string($_POST['wishToken'] ?? null) || !hash_equals($token, $_POST['wishToken'])) {
    $stopWish('Der Terminwunsch ist nicht mehr aktuell. Bitte klären Sie den Stand mit dem Projektbüro.');
    return;
  }
  $date = is_string($_POST['date'] ?? null) ? wp_unslash($_POST['date']) : '';
  $time = is_string($_POST['time'] ?? null) ? wp_unslash($_POST['time']) : '';
  $day = $readDate($date);
  if (!$day) {
    $errors['date'] = 'Bitte geben Sie ein gültiges Datum ein.';
  } else {
    $event->date = $date;
    if ($day < $seasonStartDate || $day > $seasonEndDate) {
      $errors['date'] = 'Das Datum liegt außerhalb der Spielzeit.';
    } elseif ((int) $day->format('N') > 5) {
      $errors['date'] = 'Bitte wählen Sie einen Wochentag von Montag bis Freitag.';
    }
  }
  if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $time)) {
    $errors['time'] = 'Bitte geben Sie eine gültige Uhrzeit in Stunden und Minuten ein.';
  } else {
    $event->time = $time;
    if ($time < $startTime || $time > $endTime) {
      $errors['time'] = 'Der Beginn muss zwischen 08:00 und 12:00 Uhr liegen.';
    }
  }
  $event->hall = $findId($hallList, $_POST['hallId'] ?? null);
  $event->version = $findId($production->versions, $_POST['versionId'] ?? null);
  if (!$event->hall) {
    $errors['hallId'] = 'Bitte wählen Sie einen gültigen Saal.';
  }
  if (!$event->version) {
    $errors['versionId'] = 'Bitte wählen Sie eine gültige Fassung.';
  }
  if (!$errors) {
    $attempt = bin2hex(random_bytes(24));
    $_SESSION['espai_wish_attempt'] = $attempt;
    unset($_SESSION['espai_wish_key']);
    if (!Reservation::saveAndReload() || ($_SESSION['espai_wish_attempt'] ?? null) !== $attempt
        || isset($_SESSION['espai_wish_key']) || !empty($_SESSION['reservation']->submissionPending)) {
      $stopWish('Die Sitzung konnte nicht sicher gespeichert werden. Es wurde kein Termin angefragt.');
      return;
    }
    // Preserve the existing EventDTO endpoint and local wall time.
    $event->time = $time . ':00';
    unset($_SESSION['espai_wish_attempt']);
    $reply = $client->POSTWithStatus($root . '/events/', [
      'status' => 'REQUESTED', 'date' => $event->date, 'time' => $event->time,
      'hall' => ['id' => $event->hall->id], 'version' => ['id' => $event->version->id],
      'production' => ['id' => $production->id], 'venue' => ['id' => $venue->id],
    ]);
    $created = $reply['data'];
    if (!$reply['transportOk'] || !$reply['jsonValid'] || $reply['httpStatus'] !== 200
        || !is_int($created->id ?? null) || $created->id <= 0
        || ($created->status ?? '') !== 'REQUESTED' || ($created->date ?? '') !== $date
        || !in_array($created->time ?? '', [$time, $event->time], true)
        || ($created->production->id ?? null) !== $production->id || ($created->venue->id ?? null) !== $venue->id
        || ($created->hall->id ?? null) !== $event->hall->id || ($created->version->id ?? null) !== $event->version->id) {
      $stopWish('Der Eingang des Terminwunsches ist unklar. Bitte fragen Sie diesen Termin nicht erneut an.');
      return;
    }
    $reservation = clone ($_SESSION['reservation'] ?? new Reservation());
    $reservation->event = Event::of(array_filter((array) $created, static fn($value) => $value !== null));
    $reservation->tickets = $reservation->childEvents = $reservation->extras = $reservation->addressFormFields = [];
    $reservation->selectionNeedsReview = false;
    $reservation->acceptTos = false;
    $reservation->requireAddressReview();
    $_SESSION['reservation'] = $reservation;
    wp_safe_redirect(home_url('/buchen/adresse'), 303);
    exit;
  }
}
?>
<?php get_header(); ?>
<div class="espai-content">
<h1><?= esc_html($espai_title) ?></h1>
<form method="POST" class="espai-form">
  <?php if ($allowed) { ?>
    <input type="hidden" name="wishToken" value="<?= esc_attr($token) ?>" />
  <?php } else { ?>
    <a href="<?= esc_url(home_url('/kontakt/')) ?>">Termin beim Projektbüro anfragen</a>
  <?php } ?>
  <fieldset<?= $allowed ? '' : ' disabled' ?>>
  <div class="field">
    <label for="date">Datum*</label>
    <input type="date" name="date" id="date" value="<?= esc_attr($event->date ?? '') ?>"
           min="<?= esc_attr($season->start) ?>" max="<?= esc_attr($season->end) ?>"
           required aria-describedby="date-range date-error" />
    <p id="date-range">Montag bis Freitag vom <?= $seasonStartDate->format('d.m.Y') ?> bis <?= $seasonEndDate->format('d.m.Y') ?>.</p>
    <p id="date-error" class="validation-error" role="alert"><?= esc_html($errors['date'] ?? '') ?></p>
  </div>
  <div class="field">
    <label for="time">Zeit*</label>
    <input type="time" name="time" id="time" value="<?= esc_attr($event->time ?? '') ?>"
           min="<?= $startTime ?>" max="<?= $endTime ?>" step="60" required aria-describedby="time-range time-error" />
    <p id="time-range">Vorstellungsbeginn zwischen 08:00 und 12:00 Uhr.</p>
    <p id="time-error" class="validation-error" role="alert"><?= esc_html($errors['time'] ?? '') ?></p>
  </div>
    <?php foreach (['hallId', 'versionId'] as $name) {
      if (isset($errors[$name])) { ?><p class="validation-error" role="alert"><?= esc_html($errors[$name]) ?></p><?php }
    } ?>
    <?php if (count($production->versions) === 1) {?>
      <?php $versionLabel = \app\espai\wordpress\ProductionVersion::displayName($production->versions[0]); ?>
      <div class="field">
        <label for="presentation">Vorstellung</label>
        <input type="text"
               name="presentation"
               id="presentation"
               value="<?= esc_attr($production->title . ($versionLabel !== '' ? ' (' . $versionLabel . ')' : '')) ?>"
               readonly />
        <input type="hidden" name="versionId" value="<?= $production->versions[0]->id ?>" />
      </div>
    <?php } ?>

    <?php if (count($hallList) === 1) {?>
      <div class="field">
        <label for="venue">Ort</label>
        <input type="text"
               name="venue"
               id="venue"
               value="<?= esc_attr($event->venue->name . ', ' . $event->venue->city) ?>"
               readonly />
        <input type="hidden" name="hallId" value="<?= $hallList[0]->id ?>" />
      </div>
    <?php } ?>

    <?php if (count($hallList) > 1) {?>
      <div class="field">
        <div class="mt-2 mb-1"><b>Saalkapazität</b></div>

        <p>Bitte wählen Sie einen Saal, der zu Ihrem Terminwunsch passt.</p>


        <?php foreach ($hallList as $h) { ?>
          <div class="input-radio">
            <input type="radio" id="hallId-<?= $h->id ?>" name="hallId" value="<?= $h->id ?>" <?= $event->hall != null && $event->hall->id === $h->id ? 'checked' : '' ?> />
            <label for="hallId-<?= $h->id ?>"><?= esc_html($h->name) ?></label>
            <?php
              $capacities = [];
              foreach(($h->hallCapacities ?? []) as $c) {
                $capacities[] = $c->capacity  . ' × ' . $c->seatCategoryName;
              }
            ?>
            <p><?= esc_html(implode(", ", $capacities)) ?></p>
          </div>
        <?php } ?>
      </div>
    <?php } ?>

    <?php if (count($production->versions) > 1) {?>
      <div class="field">
        <div class="mt-2 mb-1"><b>Sprachfassung</b></div>

        <p>Bitte wählen Sie eine Sprachfassung.</p>


        <?php foreach ($production->versions as $v) { ?>
          <div class="input-radio">
            <input type="radio" id="versionId-<?= $v->id ?>" name="versionId" value="<?= $v->id ?>" <?= $event->version != null && $event->version->id === $v->id ? 'checked' : '' ?> />
            <label for="versionId-<?= $v->id ?>"><?= esc_html(\app\espai\wordpress\ProductionVersion::displayName($v) ?: 'Fassung ohne Sprachangabe') ?></label>
          </div>
        <?php } ?>
      </div>
    <?php } ?>
  </fieldset>
  <?php if ($allowed) { ?>
    <div class="mt-5">
      <button type="submit">weiter ›</button>
    </div>
  <?php } ?>
</form>
</div>

<?php get_footer(); ?>
