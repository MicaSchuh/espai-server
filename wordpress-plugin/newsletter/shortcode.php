<?php

namespace app\espai\wordpress;

/**
 * Shortcode: [civi_signup groupid="5"]
 *
 * Optionale Parameter:
 *   button="Anmelden"
 *   success="Fast geschafft! ..."
 *   error="Die Anmeldung war leider nicht erfolgreich. ..."
 *
 * Erwartet das JavaScript unter js/civi-signup.js (relativ zu dieser Datei).
 */
class CiviSignupShortcode {

  private static $counter = 0;
  private static $scriptConfigured = false;

  public static function init() {
    add_shortcode('newslettersignup', array(get_called_class(), 'do_shortcode'));
    add_action('wp_enqueue_scripts', array(get_called_class(), 'register_script'));
  }

  public static function register_script() {
    wp_register_script('civi-signup', plugins_url('newsletter.js', __FILE__), [], '1.0', true);
  }

  public static function do_shortcode($args) {

    if (is_admin()) {
      return '';
    }

    $args = shortcode_atts([
      'groupid' => '',
      'button'  => 'Anmelden',
      'success' => 'Fast geschafft! Bitte prüfen Sie Ihr E-Mail-Postfach und bestätigen Sie die Anmeldung.',
      'error'   => 'Die Anmeldung war leider nicht erfolgreich. Bitte versuchen Sie es später noch einmal.',
    ], $args, 'civi_signup');

    $groupId = (int) $args['groupid'];

    if ($groupId <= 0) {
      return current_user_can('edit_posts') ? '<p>civi_signup: Parameter „groupid“ fehlt.</p>' : '';
    }

    self::enqueue_script();

    $id = 'civi-signup-' . (++self::$counter);

    ob_start(); ?>
    <form class="civi-signup" data-success="<?= esc_attr($args['success']) ?>" data-error="<?= esc_attr($args['error']) ?>">
      <div class="civi-signup-fields">
        <div class="grid">
          <div class="col-4">
            <label for="<?= $id ?>gender">Anrede*</label>
            <select id="<?= $id ?>gender" name="geschlecht" required>
              <option value="1">Frau</option>
              <option value="2">Herr</option>
              <option value="3">keine</option>
            </select>
          </div>
          <div class="col-4">
            <label for="<?= $id ?>firstname">Vorname*</label>
            <input type="text" id="<?= $id ?>firstname" name="vorname" value="" required />
          </div>
          <div class="col-4">
            <label for="<?= $id ?>lastname">Nachname*</label>
            <input type="text" id="<?= $id ?>lastname" name="nachname" value="" required />
          </div>
        </div>

        <div class="grid">
          <div class="col-6">
            <label for="<?= $id ?>email">E-Mail*</label>
            <input type="email" id="<?= $id ?>email" name="e_mail" value="" required />
          </div>
          <div class="col-6">
            <label for="<?= $id ?>schoolType">Schulform*</label>
            <select id="<?= $id ?>schoolType" name="schulform" required>
              <option value="22">Grundschule</option>
              <option value="23">Mittelschule/Realschule</option>
              <option value="24">Gesamtschule</option>
              <option value="25">Gymnasium</option>
              <option value="26">Berufsschule</option>
              <option value="27">Förderschule</option>
              <option value="28">Sonstige</option>
              <option value="29">Kita/Vorschule</option>
              <option value="30">Hort</option>
            </select>
          </div>
        </div>

        <div class="grid">
          <div class="col-6">
            <label for="<?= $id ?>phone">Telefon (optional)</label>
            <input type="tel" id="<?= $id ?>phone" name="telefon" value="" />
          </div>
          <div class="col-6">
            <label for="<?= $id ?>city">Ort (optional)</label>
            <input type="text" id="<?= $id ?>city" name="ort" value="" />
          </div>
        </div>

        <div style="position:absolute;left:-9999px" aria-hidden="true">
          <input type="text" name="civi_website" tabindex="-1" autocomplete="off">
        </div>

        <input type="hidden" name="groupid" value="<?= esc_attr($groupId) ?>">
        <input type="hidden" name="_civi_nonce" value="<?= esc_attr(wp_create_nonce(CiviSignupEndpoint::nonceAction($groupId))) ?>">

        <div class="mt-3">
          <button type="submit"><?= esc_html($args['button']) ?></button>
        </div>
      </div>
      
      <p class="civi-signup-message" role="status" aria-live="polite" hidden></p>
    </form>
    <?php
    return ob_get_clean();
  }

  /**
   * Bindet das Script ein und übergibt einmalig URL und REST-Nonce.
   */
  private static function enqueue_script() {
    wp_enqueue_script('civi-signup');

    if (!self::$scriptConfigured) {
      $config = [
        'restUrl'   => CiviSignupEndpoint::url(),
        'restNonce' => wp_create_nonce('wp_rest'),
      ];
      wp_add_inline_script('civi-signup', 'window.civiSignup = ' . wp_json_encode($config) . ';', 'before');
      self::$scriptConfigured = true;
    }
  }
}