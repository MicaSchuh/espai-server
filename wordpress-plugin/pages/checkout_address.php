<?php

use app\espai\wordpress\EspaiPlugin;
use app\espai\wordpress\ReservationForm;

EspaiPlugin::preventPageCache();
if (!empty($_SESSION['reservation']->submissionPending)) {
  wp_safe_redirect(home_url('/buchen/zusammenfassung'), 303);
  exit;
}

$reservation = $_SESSION['reservation'] ?? null;
if (!isset($reservation->event->id) || !empty($reservation->selectionNeedsReview)) {
  wp_safe_redirect(home_url());
  exit;
}
$espai_title = 'Adresse eingeben';

$errors = [];
$posted = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$nonce = $_POST['espaiAddressNonce'] ?? null;
$save = $posted && is_string($nonce) && wp_verify_nonce(wp_unslash($nonce), $reservation->addressFormAction());
$continue = $save && ($_POST['action'] ?? '') !== 'retryAddressForm';
if (!$posted || $save) {
  $reservation->requireAddressReview();
} else {
  $errors['form'] = 'Das Adressformular ist nicht mehr aktuell. Bitte prüfen Sie die angezeigten Daten.';
}

$form = ReservationForm::getReservationForm($reservation);
$fields = $form->fields ?? $reservation->addressFormFields;
if ($form !== null && (!$posted || $save)) {
  $reservation->addressFormFields = $fields;
}

$requiredFields = ['company', 'givenName', 'surname', 'address', 'postcode', 'city', 'email'];
if ($save) {
  foreach (array_merge($requiredFields, ['phone', 'message']) as $field) {
    $input = $_POST[$field] ?? '';
    $reservation->$field = is_string($input) ? wp_unslash($input) : '';
  }
  if ($continue) {
    foreach ($requiredFields as $field) {
      if (trim($reservation->$field) === '') {
        $errors[$field] = 'Dies ist ein Pflichtfeld.';
      }
    }
  }
}

$postedExtras = $save && is_array($_POST['extras'] ?? null) ? wp_unslash($_POST['extras']) : [];
$draftExtras = is_array($reservation->extras) ? $reservation->extras : [];
$answers = [];
foreach ($fields as $field) {
  $name = $field->name;
  $value = $postedExtras[$name] ?? $draftExtras[$name] ?? '';
  if (!is_string($value) || ($field->type === 'DROPDOWN' && $value !== '' && !in_array($value, $field->presets, true))) {
    if ($continue) {
      $errors[$name] = 'Bitte überprüfen Sie diese Angabe.';
    }
    continue;
  }
  if ($value !== '' || array_key_exists($name, $postedExtras) || array_key_exists($name, $draftExtras)) {
    $answers[$name] = $value;
  }
  if ($continue && $field->required && trim($value) === '') {
    $errors[$name] = 'Dies ist ein Pflichtfeld.';
  }
}
if ((!$posted || $save) && ($form !== null || $fields)) {
  $reservation->extras = $answers;
}

if ($continue && $form !== null && !$errors) {
  $reservation->addressVerified = true;
  wp_safe_redirect(home_url('/buchen/zusammenfassung'));
  exit;
}
?>

<?php get_header(); ?>
<div class="espai-content espai-checkout-address">
<form method="POST" class="espai-form">
  <h2>Adresse eingeben</h2>
  <?php wp_nonce_field($reservation->addressFormAction(), 'espaiAddressNonce', false); ?>

  <?php if (isset($errors['form'])) { ?>
    <p class="validation-error" role="alert"><?= esc_html($errors['form']) ?></p>
  <?php } ?>
  <?php if ($form === null) { ?>
    <p class="validation-error" role="alert">Die Zusatzangaben konnten nicht geladen werden. Ihre Eingaben bleiben erhalten. Bitte versuchen Sie es erneut.</p>
  <?php } ?>

  <div class="espai-fluid">
    <div class="field">
      <label for="company">Schule/Einrichtung*</label>
      <input type="text" name="company" id="company" value="<?= !empty($reservation->company) ? esc_attr($reservation->company) : '' ?>" maxlength="100" />
      <?php if (isset($errors['company'])) { ?><p class="validation-error"><?= $errors['company'] ?></p><?php } ?>
    </div>

    <div class="grid">
      <div class="field col-12 md:col-6">
        <label for="givenName">Vorname*</label>
        <input type="text" name="givenName" id="givenName" value="<?= !empty($reservation->givenName) ? esc_attr($reservation->givenName) : '' ?>" maxlength="100" />
        <?php if (isset($errors['givenName'])) { ?><p class="validation-error"><?= $errors['givenName'] ?></p><?php } ?>
      </div>

      <div class="field col-12 md:col-6">
        <label for="surname">Nachname*</label>
        <input type="text" name="surname" id="surname" value="<?= !empty($reservation->surname) ? esc_attr($reservation->surname) : '' ?>" maxlength="100" />
        <?php if (isset($errors['surname'])) { ?><p class="validation-error"><?= $errors['surname'] ?></p><?php } ?>
      </div>
    </div>

    <div class="field">
      <label for="address">Straße*</label>
      <input type="text" name="address" id="address" value="<?= !empty($reservation->address) ? esc_attr($reservation->address) : '' ?>" maxlength="100" />
      <?php if (isset($errors['address'])) { ?><p class="validation-error"><?= $errors['address'] ?></p><?php } ?>
    </div>

    <div class="grid">
      <div class="field col-4">
        <label for="postcode">PLZ*</label>
        <input type="text" name="postcode" id="postcode" value="<?= !empty($reservation->postcode) ? esc_attr($reservation->postcode) : '' ?>" maxlength="7" />
        <?php if (isset($errors['postcode'])) { ?><p class="validation-error"><?= $errors['postcode'] ?></p><?php } ?>
      </div>

      <div class="field col-8">
        <label for="city">Ort*</label>
        <input type="text" name="city" id="city" value="<?= !empty($reservation->city) ? esc_attr($reservation->city) : '' ?>" maxlength="100" />
        <?php if (isset($errors['city'])) { ?><p class="validation-error"><?= $errors['city'] ?></p><?php } ?>
      </div>
    </div>

    <div class="field">
      <label for="phone">Telefon</label>
      <input type="text" name="phone" id="phone" value="<?= !empty($reservation->phone) ? esc_attr($reservation->phone) : '' ?>" maxlength="50" />
      <?php if (isset($errors['phone'])) { ?><p class="validation-error"><?= $errors['phone'] ?></p><?php } ?>
    </div>

    <div class="field">
      <label for="email">E-Mail*</label>
      <input type="text" name="email" id="email" value="<?= !empty($reservation->email) ? esc_attr($reservation->email) : '' ?>" maxlength="100" />
      <?php if (isset($errors['email'])) { ?><p class="validation-error"><?= $errors['email'] ?></p><?php } ?>
      <p class="hint">Bitte geben Sie Ihre persönliche E-Mail-Adresse (nicht die allgemeine der Schule/Einrichtung) ein unter der wir Sie bei Rückfragen erreichen können.</p>
    </div>


    <div class="field">
      <label for="message">Nachricht an das Orga-Team</label>
      <textarea name="message" id="message" cols="50" rows="4"><?= !empty($reservation->message) ? esc_html($reservation->message) : '' ?></textarea>
      <?php if (isset($errors['message'])) { ?><p class="validation-error"><?= $errors['message'] ?></p><?php } ?>
    </div>

    <?php if ($fields) { ?>
      <h3>Statistische Angaben</h3>

      <?php foreach ($fields as $field) { ?>

        <div class="field">
          <label for="<?= esc_attr($field->name) ?>"><?= esc_html($field->label) ?><?= $field->required ? '*' : '' ?></label>

          <?php $answer = $answers[$field->name] ?? ''; ?>
          <?php if ($field->type === 'DROPDOWN') { ?>
            <select id="<?= esc_attr($field->name) ?>" name="extras[<?= esc_attr($field->name) ?>]">
              <option value="">-bitte auswählen-</option>
              <?php foreach ($field->presets as $preset) { ?>
                <option value="<?= esc_attr($preset) ?>"<?= $answer === $preset ? ' selected' : '' ?>><?= esc_html($preset) ?></option>
              <?php } ?>
            </select>
          <?php } elseif ($field->type === 'MULTILINE') { ?>
            <textarea id="<?= esc_attr($field->name) ?>" name="extras[<?= esc_attr($field->name) ?>]"><?= esc_textarea($answer) ?></textarea>
          <?php } else { ?>
            <input type="text" id="<?= esc_attr($field->name) ?>" name="extras[<?= esc_attr($field->name) ?>]" value="<?= esc_attr($answer) ?>">
          <?php } ?>
          <?php if (isset($errors[$field->name])) { ?><p class="validation-error"><?= esc_html($errors[$field->name]) ?></p><?php } ?>
        </div>
      <?php } ?>
    <?php } ?>
  </div>

  <div class="mt-5">
    <?php if ($form === null) { ?>
      <button type="submit" name="action" value="retryAddressForm">Zusatzangaben erneut laden</button>
    <?php } else { ?>
      <button type="submit">weiter ›</button>
    <?php } ?>
  </div>
</form>
</div>

<?php
$autocompleteAsset = 'js/schulen_autocomplete.js';
$autocompleteUrl = add_query_arg('ver', hash_file('sha256', ESPAI_BASE_PATH . '/' . $autocompleteAsset),
    trailingslashit(plugin_dir_url(ESPAI_PLUGIN)) . $autocompleteAsset);
?>
<script src="<?= esc_url($autocompleteUrl) ?>"></script>
<script>autocomplete(document.getElementById("company"), <?= wp_json_encode(trailingslashit(ESPAI_BASE_URL) . 'webservice/suggest/address', JSON_HEX_TAG) ?>);</script>
<?php get_footer(); ?>
